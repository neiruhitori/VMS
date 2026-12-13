<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Models\EmailLoginCode;
use App\Notifications\LoginOtpCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthenticatedSessionController extends Controller
{
    private const OTP_LIFETIME_MINUTES = 3;

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): JsonResponse
    {
        $user = $request->authenticate();
        $code = (string) random_int(100000, 999999);
        $challenge = EmailLoginCode::query()->create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::OTP_LIFETIME_MINUTES),
            'resend_available_at' => now()->addMinutes(self::OTP_LIFETIME_MINUTES),
        ]);

        $user->notify(new LoginOtpCode($code, self::OTP_LIFETIME_MINUTES));
        $expiresAt = now()->addMinutes(self::OTP_LIFETIME_MINUTES);
        $challenge->forceFill([
            'expires_at' => $expiresAt,
            'resend_available_at' => $expiresAt,
        ])->save();

        return response()->json([
            'status' => 'otp_required',
            'challenge_id' => $challenge->id,
            'expires_in' => self::OTP_LIFETIME_MINUTES * 60,
            'resend_after' => self::OTP_LIFETIME_MINUTES * 60,
        ], 202);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): Response
    {
        AuditLog::query()->create([
            'user_id' => $request->user()?->id,
            'action' => 'logout',
            'module' => 'authentication',
            'description' => 'User signed out.',
        ]);

        $request->user()?->tokens()->delete();
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
