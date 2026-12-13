<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EmailLoginCode;
use App\Notifications\LoginOtpCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EmailOtpController extends Controller
{
    private const CODE_LIFETIME_MINUTES = 3;

    private const MAX_ATTEMPTS = 5;

    public function verify(Request $request)
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'string', 'exists:email_login_codes,id'],
            'code' => ['required', 'regex:/^\d{6}$/'],
        ]);
        $challengeId = $validated['challenge_id'];

        $result = DB::transaction(function () use ($challengeId, $validated): array {
            $challenge = EmailLoginCode::query()
                ->with('user')
                ->lockForUpdate()
                ->find($challengeId);

            if (! $challenge || $challenge->consumed_at || $challenge->expires_at->isPast()) {
                return ['status' => 'expired'];
            }

            if ($challenge->attempts >= self::MAX_ATTEMPTS) {
                return ['status' => 'locked'];
            }

            if (! Hash::check($validated['code'], $challenge->code_hash)) {
                $attempts = $challenge->attempts + 1;
                $challenge->forceFill([
                    'attempts' => $attempts,
                    'consumed_at' => $attempts >= self::MAX_ATTEMPTS ? now() : null,
                ])->save();

                return ['status' => $attempts >= self::MAX_ATTEMPTS ? 'locked' : 'invalid'];
            }

            if (! $challenge->user->is_active || ! $challenge->user->hasVerifiedEmail()) {
                $challenge->forceFill(['consumed_at' => now()])->save();

                return ['status' => 'account_unavailable'];
            }

            $challenge->forceFill(['consumed_at' => now()])->save();

            return ['status' => 'verified', 'user' => $challenge->user];
        });

        if ($result['status'] !== 'verified') {
            $message = match ($result['status']) {
                'expired' => 'Kode OTP kedaluwarsa. Kirim ulang kode atau login kembali.',
                'locked' => 'Batas percobaan OTP tercapai. Silakan login kembali.',
                'account_unavailable' => 'Akun tidak aktif atau belum diverifikasi.',
                default => 'Kode OTP tidak benar.',
            };

            throw ValidationException::withMessages(['code' => [$message]]);
        }

        $user = $result['user'];
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => 'login',
            'module' => 'authentication',
            'description' => 'User signed in after email OTP verification.',
        ]);

        return response()->json([
            'user' => $user->load('roles:id,name,slug'),
        ]);
    }

    public function resend(Request $request)
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'string', 'exists:email_login_codes,id'],
        ]);
        $challengeId = $validated['challenge_id'];

        $result = DB::transaction(function () use ($challengeId): array {
            $challenge = EmailLoginCode::query()
                ->with('user')
                ->lockForUpdate()
                ->find($challengeId);

            if (! $challenge || $challenge->consumed_at) {
                return ['status' => 'expired'];
            }
            if ($challenge->resend_available_at?->isFuture()) {
                return [
                    'status' => 'cooldown',
                    'retry_after' => max(1, $challenge->resend_available_at->timestamp - now()->timestamp),
                ];
            }

            $code = (string) random_int(100000, 999999);
            $challenge->forceFill([
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
                'resend_available_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
                'attempts' => 0,
                'send_count' => $challenge->send_count + 1,
            ])->save();

            return ['status' => 'sent', 'user' => $challenge->user, 'code' => $code];
        });

        if ($result['status'] !== 'sent') {
            if ($result['status'] === 'cooldown') {
                return response()->json([
                    'message' => 'Tunggu sebelum meminta kode OTP baru.',
                    'retry_after' => $result['retry_after'],
                ], 429);
            }

            throw ValidationException::withMessages([
                'code' => ['Tantangan OTP sudah tidak berlaku. Silakan login kembali.'],
            ]);
        }

        $result['user']->notify(new LoginOtpCode($result['code'], self::CODE_LIFETIME_MINUTES));
        $expiresAt = now()->addMinutes(self::CODE_LIFETIME_MINUTES);
        EmailLoginCode::query()->whereKey($challengeId)->update([
            'expires_at' => $expiresAt,
            'resend_available_at' => $expiresAt,
        ]);

        return response()->json([
            'message' => 'Kode OTP baru telah dikirim.',
            'expires_in' => self::CODE_LIFETIME_MINUTES * 60,
            'resend_after' => self::CODE_LIFETIME_MINUTES * 60,
        ], 202);
    }
}
