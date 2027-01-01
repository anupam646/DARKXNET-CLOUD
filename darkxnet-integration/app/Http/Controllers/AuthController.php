<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function csrfToken(Request $request): JsonResponse
    {
        return new JsonResponse(['csrf_token' => $request->session()->token()]);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        $data['email'] = Str::lower($data['email']);

        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();
        $user = DB::transaction(function () use ($data, $customerRole): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $user->roles()->attach($customerRole);

            return $user;
        });

        event(new Registered($user));
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $this->recordAudit($request, 'auth.registered', $user, (string) $user->getKey());

        return new JsonResponse(['user' => $this->userPayload($user)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = Str::lower($credentials['email']);

        if (!Auth::guard('web')->attempt($credentials)) {
            $this->recordAudit($request, 'auth.login_failed', null, null, ['reason' => 'invalid_credentials']);

            return new JsonResponse(['message' => 'The supplied credentials are invalid.'], 422);
        }

        /** @var User $authenticatedUser */
        $authenticatedUser = $request->user();
        if ($authenticatedUser->two_factor_enabled_at !== null
            && $authenticatedUser->two_factor_secret !== null) {
            Auth::guard('web')->logout();
            $request->session()->put('two_factor_challenge_user_id', $authenticatedUser->getKey());
            $request->session()->regenerate();

            return new JsonResponse([
                'two_factor_required' => true,
                'message' => 'Two-factor authentication is required.',
            ], 202);
        }

        $request->session()->regenerate();
        $this->recordAudit($request, 'auth.login_succeeded', $request->user(), (string) $request->user()->getKey());

        return new JsonResponse(['user' => $this->userPayload($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $this->recordAudit($request, 'auth.logout', $user, $user === null ? null : (string) $user->getKey());

        return new JsonResponse(['message' => 'Signed out.']);
    }

    public function currentUser(Request $request): JsonResponse
    {
        return new JsonResponse(['user' => $this->userPayload($request->user())]);
    }

    public function verifyEmail(EmailVerificationRequest $request): JsonResponse
    {
        if (!$request->user()->hasVerifiedEmail()) {
            $request->fulfill();
            $this->recordAudit(
                $request,
                'auth.email_verified',
                $request->user(),
                (string) $request->user()->getKey()
            );
        }

        return new JsonResponse(['message' => 'Email address verified.']);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return new JsonResponse(['message' => 'If verification is needed, a new link has been sent.']);
    }

    public function sendPasswordResetLink(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $status = Password::sendResetLink(['email' => Str::lower($data['email'])]);

        if ($status === Password::RESET_LINK_SENT || $status === Password::INVALID_USER) {
            return new JsonResponse([
                'message' => 'If the address is registered, password reset instructions have been sent.',
            ], 202);
        }
        if ($status === Password::RESET_THROTTLED) {
            return new JsonResponse(['message' => 'Please wait before requesting another reset link.'], 429);
        }

        return new JsonResponse(['message' => 'Unable to send password reset instructions.'], 500);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        $data['email'] = Str::lower($data['email']);

        $status = Password::reset($data, function (User $user, string $password) use ($request): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();
            $this->revokeDatabaseSessions($user);
            $this->recordAudit(
                $request,
                'auth.password_reset',
                $user,
                (string) $user->getKey()
            );
            event(new PasswordReset($user));
        });

        if ($status === Password::PASSWORD_RESET) {
            return new JsonResponse(['message' => 'Password reset successfully.']);
        }
        if ($status === Password::RESET_THROTTLED) {
            return new JsonResponse(['message' => 'Please wait before trying another reset.'], 429);
        }

        return new JsonResponse(['message' => 'The reset link is invalid or expired.'], 422);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $previousEmail = $user->email;
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->getKey()),
            ],
        ]);

        if (isset($data['email'])) {
            $data['email'] = Str::lower($data['email']);
            if ($data['email'] !== $user->email) {
                $data['email_verified_at'] = null;
            }
        }
        $user->forceFill($data)->save();

        if (array_key_exists('email', $data) && $data['email'] !== $previousEmail) {
            $user->sendEmailVerificationNotification();
        }
        if ($data !== []) {
            $this->recordAudit(
                $request,
                'auth.profile_updated',
                $user,
                (string) $user->getKey(),
                ['changed_fields' => array_values(array_intersect(array_keys($data), ['name', 'email']))]
            );
        }

        return new JsonResponse(['user' => $this->userPayload($user->fresh())]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        /** @var User $user */
        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
        ])->save();
        $this->revokeDatabaseSessions($user, $request->session()->getId());
        $request->session()->regenerate();
        $this->recordAudit($request, 'auth.password_changed', $user, (string) $user->getKey());

        return new JsonResponse(['message' => 'Password updated.']);
    }

    private function revokeDatabaseSessions(User $user, ?string $exceptId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $sessions = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier());
        if ($exceptId !== null) {
            $sessions->where('id', '!=', $exceptId);
        }
        $sessions->delete();
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function recordAudit(
        Request $request,
        string $event,
        ?User $actor,
        ?string $subjectId,
        array $metadata = []
    ): void {
        AuditLog::query()->create([
            'actor_user_id' => $actor?->getKey(),
            'event' => $event,
            'subject_type' => $subjectId === null ? null : User::class,
            'subject_id' => $subjectId,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $request->ip(),
        ]);
    }

    /**
     * @return array{id: int|string, name: string, email: string, email_verified: bool}
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'two_factor_enabled' => $user->two_factor_enabled_at !== null,
        ];
    }
}
