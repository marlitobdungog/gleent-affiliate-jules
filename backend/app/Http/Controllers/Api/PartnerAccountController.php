<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterPartnerApplicationRequest;
use App\Models\Application;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\PartnerAccessService;
use Closure;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PartnerAccountController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => $this->newPasswordRules(),
        ]);

        $user = User::query()->createOrFirst(['email' => Str::lower($data['email'])], [
            'name' => $data['name'],
            'password' => $data['password'],
            'role' => 'partner',
        ]);

        if ($user->wasRecentlyCreated) {
            $user->sendEmailVerificationNotification();
            if (! $request->user()) {
                Auth::login($user);
                $request->session()->regenerate();
            }
        }

        return response()->json(['message' => 'If the address is new, we’ll send a verification link. Already have an account? Sign in to continue.'], 202);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        if (! Auth::attempt(['role' => 'partner', 'email' => Str::lower($data['email']), 'password' => $data['password']])) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $request->session()->regenerate();

        return response()->json([
            'user' => $request->user(),
            'portal_access' => $request->user()->canAccessPartnerPortal(),
        ]);
    }

    public function account(Request $request): JsonResponse
    {
        $user = $this->partnerUser($request);

        return response()->json([
            'name' => $user->name,
            'email' => $user->email,
            'verified' => $user->hasVerifiedEmail(),
            'portal_access' => $user->canAccessPartnerPortal(),
            'partner_status' => $user->partner?->status,
            'application_status' => Application::where('user_id', $user->id)->value('status'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $loginUrl = rtrim(config('app.frontend_url'), '/').'/partner/login';
        $user = $request->user();
        if (! $user?->isPartner() || $user->id !== $id) {
            return redirect()->to($loginUrl.'?verify=signin');
        }
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->to($loginUrl.'?verified=1');
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $this->partnerUser($request);
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'Check your inbox for a verification link.']);
    }

    public function submitApplication(RegisterPartnerApplicationRequest $request, ApplicationService $applications): JsonResponse
    {
        $user = $this->partnerUser($request);
        abort_unless($user->hasVerifiedEmail(), 403, 'Verify your email before applying.');

        $applications->submit($user, $request->validated());

        return response()->json(['message' => 'Application submitted.'], 201);
    }

    public function requestPasswordReset(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        Password::sendResetLink(['email' => Str::lower($data['email']), 'role' => 'partner']);

        return response()->json(['message' => 'If a partner account exists for this address, we’ll send a reset link.']);
    }

    public function resetPassword(Request $request, PartnerAccessService $access): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => $this->newPasswordRules(),
        ]);
        $credentials = array_replace($data, ['email' => Str::lower($data['email']), 'role' => 'partner']);

        $status = DB::transaction(function () use ($credentials, $access) {
            $user = User::query()->where('role', 'partner')->where('email', $credentials['email'])->lockForUpdate()->first();
            if (! $user) {
                return Password::INVALID_TOKEN;
            }

            return Password::reset($credentials, function (User $user, string $password) use ($access) {
                $user->password = $password;
                $access->revokeSessions($user);
                event(new PasswordReset($user));
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => ['The password reset link is invalid or has expired.']]);
        }

        $signedInUser = $request->user();
        if ($signedInUser?->isPartner() && $signedInUser->email === $credentials['email']) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Password changed. Sign in with your new password.']);
    }

    private function partnerUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user?->isPartner(), 403, 'Access denied.');

        return $user;
    }

    private function newPasswordRules(): array
    {
        return ['bail', 'required', 'string', 'confirmed', PasswordRule::min(12),
            function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72) {
                    $fail('The password must be 72 bytes or shorter.');
                }
            },
        ];
    }
}
