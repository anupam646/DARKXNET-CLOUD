<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TwoFactorController extends Controller
{
    public function setup(Request $request): JsonResponse
    {
        $secret = $this->base32Encode(random_bytes(20));
        $request->session()->put('two_factor_pending_secret', $secret);

        $label = rawurlencode('DARKXNET CLOUD'.':'.$request->user()->email);
        $issuer = rawurlencode((string) config('app.name', 'DARKXNET CLOUD'));
        $qrUri = 'otpauth://totp/'.$label.'?secret='.$secret.'&issuer='.$issuer.'&algorithm=SHA1&digits=6&period=30';

        return new JsonResponse([
            'secret' => $secret,
            'otpauth_uri' => $qrUri,
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);
        $secret = (string) $request->session()->pull('two_factor_pending_secret', '');
        if ($secret === '' || !$this->verifyTotp($secret, $data['code'])) {
            return new JsonResponse(['message' => 'The two-factor code is invalid or expired.'], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $plainCodes = [];
        for ($i = 0; $i < 10; $i++) {
            $plainCodes[] = Str::upper(Str::random(10));
        }
        $hashedCodes = array_map(static fn (string $code): string => Hash::make($code), $plainCodes);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $hashedCodes,
            'two_factor_enabled_at' => now(),
        ])->save();
        $this->audit($request, 'auth.two_factor_enabled', $user);

        return new JsonResponse([
            'message' => 'Two-factor authentication enabled.',
            'recovery_codes' => $plainCodes,
        ]);
    }

    public function challenge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12', 'regex:/^[A-Z0-9]+$/i'],
        ]);
        $userId = (int) $request->session()->pull('two_factor_challenge_user_id', 0);
        $user = User::query()->find($userId);
        if ($user === null || $user->two_factor_secret === null
            || $user->two_factor_enabled_at === null) {
            return new JsonResponse(['message' => 'The two-factor challenge is invalid or expired.'], 422);
        }

        $valid = $this->verifyTotp((string) $user->two_factor_secret, $data['code']);
        if (!$valid) {
            $codes = is_array($user->two_factor_recovery_codes) ? $user->two_factor_recovery_codes : [];
            foreach ($codes as $index => $hashedCode) {
                if (Hash::check(Str::upper($data['code']), $hashedCode)) {
                    $valid = true;
                    unset($codes[$index]);
                    $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                    break;
                }
            }
        }
        if (!$valid) {
            return new JsonResponse(['message' => 'The two-factor code is invalid.'], 422);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $this->audit($request, 'auth.login_succeeded_with_two_factor', $user);

        return new JsonResponse(['user' => $this->userPayload($user)]);
    }

    public function disable(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'current_password:web'],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
        ]);
        /** @var User $user */
        $user = $request->user();
        if (!$this->verifyTotp((string) $user->two_factor_secret, $data['code'])) {
            return new JsonResponse(['message' => 'The two-factor code is invalid.'], 422);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_enabled_at' => null,
        ])->save();
        $this->audit($request, 'auth.two_factor_disabled', $user);

        return new JsonResponse(['message' => 'Two-factor authentication disabled.']);
    }

    private function verifyTotp(string $secret, string $code): bool
    {
        $timestamp = intdiv(time(), 30);
        for ($offset = -1; $offset <= 1; $offset++) {
            $counter = pack('N*', 0, $timestamp + $offset);
            $key = $this->base32Decode($secret);
            if ($key === null) {
                return false;
            }
            $digest = hash_hmac('sha1', $counter, $key, true);
            $offsetByte = ord($digest[strlen($digest) - 1]) & 0x0F;
            $binary = (
                ((ord($digest[$offsetByte]) & 0x7F) << 24)
                | ((ord($digest[$offsetByte + 1]) & 0xFF) << 16)
                | ((ord($digest[$offsetByte + 2]) & 0xFF) << 8)
                | (ord($digest[$offsetByte + 3]) & 0xFF)
            );
            $expected = str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
            if (hash_equals($expected, $code)) {
                return true;
            }
        }
        return false;
    }

    private function base32Encode(string $value): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($value) as $character) {
            $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
        }
        $chunks = str_split($bits, 5);
        $encoded = '';
        foreach ($chunks as $chunk) {
            $chunk = str_pad($chunk, 5, '0');
            $encoded .= $alphabet[bindec($chunk)];
        }
        return $encoded;
    }

    private function base32Decode(string $value): ?string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $value = strtoupper(preg_replace('/[^A-Z2-7]/', '', $value) ?? '');
        $bits = '';
        for ($i = 0; $i < strlen($value); $i++) {
            $position = strpos($alphabet, $value[$i]);
            if ($position === false) {
                return null;
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }
        return $decoded;
    }

    private function audit(Request $request, string $event, User $user): void
    {
        AuditLog::query()->create([
            'actor_user_id' => $user->getKey(),
            'event' => $event,
            'subject_type' => User::class,
            'subject_id' => (string) $user->getKey(),
            'ip_address' => $request->ip(),
        ]);
    }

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
