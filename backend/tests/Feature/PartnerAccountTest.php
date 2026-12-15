<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PartnerAccountTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'applicant@example.com';

    private const PASSWORD = 'first-password-123';

    public function test_verified_local_account_can_apply_and_requires_admin_approval_for_portal_access(): void
    {
        Notification::fake();
        $product = Product::create([
            'name' => 'SprintHR',
            'slug' => 'sprinthr',
            'status' => 'active',
            'default_commission_type' => 'fixed',
            'default_commission_rate' => 1500,
        ]);

        $this->postJson('/api/partner/application', [])->assertUnauthorized();
        $this->postJson('/api/partner/register', [
            'name' => 'Applicant',
            'email' => strtoupper(self::EMAIL),
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'role' => 'admin',
        ])->assertAccepted();

        $applicant = User::query()->where('email', self::EMAIL)->sole();
        $this->assertTrue($applicant->isPartner());
        Notification::assertSentTo($applicant, VerifyEmail::class);

        $this->loginAsPartner()->assertJsonPath('portal_access', false);
        $this->getJson('/api/partner/account')->assertJsonPath('verified', false);
        $this->postJson('/api/partner/application', ['company_name' => 'Affiliate Company'])->assertForbidden();

        $notification = Notification::sent($applicant, VerifyEmail::class)->sole();
        $url = $notification->toMail($applicant)->actionUrl;
        $verificationPath = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
        $this->postJson('/api/logout')->assertOk();
        $this->get($verificationPath)->assertRedirect(config('app.frontend_url').'/partner/login?verify=signin');
        $this->assertFalse($applicant->fresh()->hasVerifiedEmail());
        $this->loginAsPartner()->assertOk();
        $this->get($verificationPath)->assertRedirect(config('app.frontend_url').'/partner/login?verified=1');

        $this->getJson('/api/partner/account')->assertJsonPath('verified', true);
        $this->postJson('/api/partner/application', [
            'company_name' => 'Affiliate Company',
            'email' => 'another@example.com',
        ])->assertCreated();

        $application = Application::query()->sole();
        $this->assertSame(self::EMAIL, $application->email);
        $this->assertSame($applicant->id, $application->user_id);
        $this->postJson('/api/partner/application', [])->assertUnprocessable();
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/partner/dashboard')->assertNotFound();
        $this->postJson("/api/applications/{$application->id}/approve")->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->postJson("/api/applications/{$application->id}/approve")->assertOk();
        $this->postJson("/api/applications/{$application->id}/approve")->assertUnprocessable();

        $partner = Partner::query()->sole();
        $this->assertSame($applicant->id, $partner->user_id);
        $this->assertSame('fixed', $partner->commission_type);
        $this->assertEquals(1500, $partner->commission_rate);
        $this->assertDatabaseHas('partner_product_eligibilities', [
            'partner_id' => $partner->id,
            'product_id' => $product->id,
            'is_active' => true,
        ]);

        $this->postJson('/api/logout')->assertOk();
        $this->loginAsPartner()->assertJsonPath('portal_access', true);
        $this->getJson('/api/me')->assertJsonPath('id', $applicant->id);
        $this->getJson('/api/partner/dashboard')->assertOk();
        $this->actingAs($admin)->postJson("/api/partners/{$partner->id}/suspend")->assertOk();
        $this->actingAs($applicant->fresh())->getJson('/api/partner/dashboard')->assertUnauthorized();
        $this->loginAsPartner()->assertJsonPath('portal_access', false);
    }

    public function test_email_verification_link_expires_and_can_be_resent(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['role' => 'partner']);

        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ], absolute: false);

        $this->get($expired)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user)->postJson('/api/partner/resend-verification')->assertOk();
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_partner_password_reset_requires_a_valid_one_time_token_and_excludes_admins(): void
    {
        Notification::fake();
        $partner = User::factory()->create(['role' => 'partner', 'email' => self::EMAIL, 'password' => self::PASSWORD]);
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([$admin->email, $partner->email] as $email) {
            $this->postJson('/api/partner/forgot-password', ['email' => $email])->assertOk();
        }

        Notification::assertNotSentTo($admin, ResetPassword::class);
        $token = Notification::sent($partner, ResetPassword::class)->sole()->token;
        $data = [
            'email' => $partner->email,
            'token' => $token,
            'password' => 'changed-password-123',
            'password_confirmation' => 'changed-password-123',
        ];

        $adminToken = Password::createToken($admin);
        $this->postJson('/api/partner/reset-password', array_replace($data, ['email' => $admin->email, 'token' => $adminToken]))
            ->assertUnprocessable();
        $this->postJson('/api/partner/reset-password', array_replace($data, ['token' => 'invalid']))->assertUnprocessable();
        $this->postJson('/api/partner/reset-password', $data)->assertOk();
        $this->postJson('/api/partner/reset-password', $data)->assertUnprocessable();

        $this->loginAsPartner()->assertUnprocessable();
        $this->postJson('/api/partner/login', ['email' => self::EMAIL, 'password' => $data['password']])->assertOk();
    }

    public function test_admin_cannot_approve_an_application_without_a_verified_applicant(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $applicant = User::factory()->unverified()->create(['role' => 'partner']);
        $product = Product::create([
            'name' => 'SprintHR',
            'slug' => 'sprinthr',
            'status' => 'active',
            'default_commission_type' => 'fixed',
            'default_commission_rate' => 1500,
        ]);
        $application = Application::create([
            'name' => $applicant->name,
            'email' => $applicant->email,
            'user_id' => $applicant->id,
            'target_product_id' => $product->id,
            'status' => 'submitted',
        ]);

        $this->actingAs($admin)->postJson("/api/applications/{$application->id}/approve")->assertUnprocessable();
        $this->assertDatabaseCount('partners', 0);
    }

    private function loginAsPartner()
    {
        return $this->postJson('/api/partner/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
    }
}
