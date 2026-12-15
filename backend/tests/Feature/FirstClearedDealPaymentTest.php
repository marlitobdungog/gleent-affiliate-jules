<?php

namespace Tests\Feature;

use App\Models\Commission;
use App\Models\Deal;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirstClearedDealPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_first_cleared_payment_queues_one_commission(): void
    {
        [$admin, $partnerUser, $deal] = $this->fixture();
        Setting::create(['key' => 'minimum_payout_amount', 'value' => '1000']);
        $paymentUrl = "/api/deals/{$deal->id}/confirm-first-payment";

        $this->actingAs($admin)->patchJson("/api/deals/{$deal->id}", ['status' => 'won'])
            ->assertOk()->assertJsonPath('first_payment_confirmed_at', null);

        $estimate = $deal->commission()->sole();
        $this->assertSame('awaiting_payment', $estimate->status);
        $this->assertSame('5000.00', $estimate->commission_amount);
        $this->assertNull($estimate->approved_at);
        $this->assertDatabaseCount('payouts', 0);

        $this->postJson("/api/commissions/{$estimate->id}/approve")->assertUnprocessable();
        $this->postJson("/api/commissions/{$estimate->id}/mark-for-payout")->assertUnprocessable();
        $this->patchJson("/api/commissions/{$estimate->id}", ['status' => 'pending_approval'])->assertUnprocessable();
        $this->patchJson("/api/commissions/{$estimate->id}", ['status' => 'paid'])->assertUnprocessable();
        $this->postJson($paymentUrl, ['amount' => '10000.00', 'funds_received' => false])->assertUnprocessable();
        $this->assertNull($deal->fresh()->first_payment_confirmed_at);
        $this->assertSame('awaiting_payment', $estimate->fresh()->status);

        $this->actingAs($partnerUser)->getJson('/api/partner/commissions')->assertOk()
            ->assertJsonPath('summary.total_earned', 0)
            ->assertJsonPath('summary.pending_amount', 0)
            ->assertJsonPath('items.0.earned_at', null);
        $this->getJson('/api/partner/dashboard')->assertOk()->assertJsonPath('kpi.pending_payout', 0);
        $this->postJson($paymentUrl, ['amount' => '10000.00', 'funds_received' => true])->assertForbidden();

        $this->actingAs($admin)->postJson($paymentUrl, ['amount' => '10000.00', 'funds_received' => true])
            ->assertOk()
            ->assertJsonPath('first_payment_amount', '10000.00')
            ->assertJsonPath('first_payment_confirmed_by', $admin->id)
            ->assertJsonPath('commission.id', $estimate->id)
            ->assertJsonPath('commission.commission_amount', '1000.00')
            ->assertJsonPath('commission.status', 'for_payout')
            ->assertJsonPath('commission.paid_at', null);

        $confirmedAt = $deal->fresh()->first_payment_confirmed_at;
        $this->assertNotNull($confirmedAt);
        $this->travel(1)->day();

        foreach (['10000.00', '40000.00', '100000.00'] as $amount) {
            $this->postJson($paymentUrl, ['amount' => $amount, 'funds_received' => true])
                ->assertOk()
                ->assertJsonPath('first_payment_amount', '10000.00')
                ->assertJsonPath('commission.commission_amount', '1000.00');
        }
        $this->patchJson("/api/deals/{$deal->id}", ['status' => 'won', 'deal_value' => '60000.00'])->assertOk();
        $this->patchJson("/api/deals/{$deal->id}", ['status' => 'open'])->assertUnprocessable();
        $this->deleteJson("/api/deals/{$deal->id}")->assertUnprocessable();
        $this->patchJson("/api/commissions/{$estimate->id}", ['commission_amount' => '5000.00'])->assertUnprocessable();

        $this->assertTrue($deal->fresh()->first_payment_confirmed_at->equalTo($confirmedAt));
        $this->assertDatabaseCount('commissions', 1);
        $this->assertDatabaseCount('payouts', 0);
        $this->actingAs($partnerUser)->getJson('/api/partner/commissions')
            ->assertOk()
            ->assertJsonPath('summary.total_earned', 1000)
            ->assertJsonPath('items.0.status_raw', 'for_payout')
            ->assertJsonPath('items.0.amount', 1000);
        $this->getJson('/api/partner/dashboard')->assertOk()->assertJsonPath('kpi.pending_payout', 1000);
        $this->getJson('/api/partner/payouts')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_first_payment_cannot_exceed_the_deal_value(): void
    {
        [$admin, , $deal] = $this->fixture();
        $paymentUrl = "/api/deals/{$deal->id}/confirm-first-payment";

        $this->actingAs($admin)->patchJson("/api/deals/{$deal->id}", ['status' => 'won'])->assertOk();
        $estimate = $deal->commission()->sole();
        $this->assertSame('5000.00', $estimate->commission_amount);

        foreach (['100000.00', '50000.01'] as $amount) {
            $this->postJson($paymentUrl, ['amount' => $amount, 'funds_received' => true])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('amount')
                ->assertJsonPath('message', 'The first payment cannot exceed the current deal value.');

            $this->assertSame($estimate->getAttributes(), $deal->commission()->sole()->getAttributes());
            $this->assertDatabaseHas('deals', [
                'id' => $deal->id,
                'first_payment_amount' => null,
                'first_payment_confirmed_at' => null,
                'first_payment_confirmed_by' => null,
            ]);
            $this->assertDatabaseCount('commissions', 1);
            $this->assertDatabaseMissing('commissions', ['deal_id' => $deal->id, 'status' => 'for_payout']);
            $this->assertDatabaseCount('payouts', 0);
        }

        $this->postJson($paymentUrl, ['amount' => '50000.00', 'funds_received' => true])
            ->assertOk()
            ->assertJsonPath('first_payment_amount', '50000.00')
            ->assertJsonPath('commission.id', $estimate->id)
            ->assertJsonPath('commission.commission_amount', '5000.00')
            ->assertJsonPath('commission.status', 'for_payout');
    }

    public function test_payment_requires_a_won_deal_and_rounds_the_snapshot_to_cents(): void
    {
        [$admin, , $deal] = $this->fixture();
        Setting::create(['key' => 'minimum_payout_amount', 'value' => '1000']);
        $paymentUrl = "/api/deals/{$deal->id}/confirm-first-payment";

        $this->actingAs($admin)->postJson($paymentUrl, ['amount' => '10000.00', 'funds_received' => true])->assertUnprocessable();
        $this->assertDatabaseCount('commissions', 0);
        $this->patchJson("/api/deals/{$deal->id}", ['status' => 'won'])->assertOk();
        $deal->partner()->update(['commission_rate' => '30.00']);
        $this->postJson($paymentUrl, ['amount' => '100.001', 'funds_received' => true])->assertUnprocessable();
        $this->postJson($paymentUrl, ['amount' => '100.05', 'funds_received' => true])
            ->assertOk()
            ->assertJsonPath('commission.commission_rate', '10.00')
            ->assertJsonPath('commission.commission_amount', '10.01')
            ->assertJsonPath('commission.status', 'approved');

        $commission = Commission::query()->sole();
        $this->postJson("/api/commissions/{$commission->id}/mark-for-payout")->assertUnprocessable();
        $this->assertDatabaseCount('payouts', 0);
    }

    private function fixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $partnerUser = User::factory()->create(['role' => 'partner']);
        $partner = Partner::create([
            'user_id' => $partnerUser->id,
            'name' => 'QA Partner',
            'email' => $partnerUser->email,
            'partner_code' => 'QA-FIRST-PAYMENT',
            'partner_link' => 'https://example.test/ref/qa-first-payment',
            'status' => 'active',
            'commission_type' => 'percentage',
            'commission_rate' => '10.00',
        ]);
        $product = Product::create([
            'name' => 'QA Product', 'slug' => 'qa-product', 'status' => 'active',
            'default_commission_type' => 'percentage', 'default_commission_rate' => '10.00',
        ]);
        $referral = Referral::create([
            'partner_id' => $partner->id, 'product_id' => $product->id,
            'lead_name' => 'QA Lead', 'lead_email' => 'lead@example.test', 'status' => 'new',
        ]);
        $deal = Deal::create([
            'referral_id' => $referral->id, 'partner_id' => $partner->id, 'product_id' => $product->id,
            'deal_name' => 'QA First Payment', 'client_name' => 'QA Company', 'deal_value' => '50000.00', 'status' => 'open',
        ]);

        return [$admin, $partnerUser, $deal];
    }
}
