<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmailActivationController extends Controller
{
    public function resend(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $result = DB::transaction(function () use ($validated): array {
            $user = User::query()
                ->where('email', $validated['email'])
                ->lockForUpdate()
                ->first();

            if (! $user || $user->hasVerifiedEmail()) {
                return ['status' => 'ignored'];
            }

            $availableAt = $user->activation_email_sent_at?->copy()
                ->addMinutes(User::ACTIVATION_EMAIL_COOLDOWN_MINUTES);
            if ($availableAt?->isFuture()) {
                return [
                    'status' => 'cooldown',
                    'retry_after' => max(1, $availableAt->timestamp - now()->timestamp),
                ];
            }

            $user->sendEmailVerificationNotification();
            $user->forceFill(['activation_email_sent_at' => now()])->save();

            return ['status' => 'sent'];
        });

        if ($result['status'] === 'cooldown') {
            return response()->json([
                'message' => 'Tautan aktivasi sudah dikirim. Silakan tunggu sebelum meminta email baru.',
                'retry_after' => $result['retry_after'],
            ], 429);
        }

        return response()->json([
            'message' => 'Jika alamat email terdaftar dan belum aktif, tautan aktivasi akan dikirim.',
            'resend_after' => User::ACTIVATION_EMAIL_COOLDOWN_MINUTES * 60,
        ]);
    }

    public function verify(string $id, string $hash)
    {
        $user = User::query()->findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if ($user->hasVerifiedEmail()) {
            return response()->view('auth.email-verified');
        }

        if ($user->activation_password_choice_required) {
            return response()->view('auth.email-activation', [
                'user' => $user,
                'verificationUrl' => request()->fullUrl(),
            ]);
        }

        $this->activate($user->id);

        return response()->view('auth.email-verified');
    }

    public function complete(Request $request, string $id, string $hash)
    {
        $user = User::query()->findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if ($user->hasVerifiedEmail()) {
            return response()->view('auth.email-verified');
        }

        abort_unless($user->activation_password_choice_required, 404);

        $validated = $request->validate([
            'password_choice' => ['required', Rule::in(['keep', 'change'])],
            'password' => ['exclude_unless:password_choice,change', 'required', 'confirmed', Password::defaults()],
        ]);

        $this->activate($user->id, $validated['password_choice'] === 'change' ? $validated['password'] : null);

        return response()->view('auth.email-verified');
    }

    private function activate(string $userId, ?string $password = null): ?User
    {
        $verified = DB::transaction(function () use ($userId, $password): ?User {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            if ($user->hasVerifiedEmail()) {
                return null;
            }

            $changes = [
                'email_verified_at' => now(),
                'is_active' => true,
                'activation_password_choice_required' => false,
            ];
            if ($password !== null) {
                $changes['password'] = Hash::make($password);
            }
            $user->forceFill($changes)->save();

            AuditLog::query()->create([
                'user_id' => $user->id,
                'action' => 'email_verified',
                'module' => 'authentication',
                'description' => 'User email address was verified.',
            ]);

            return $user;
        });

        if ($verified) {
            event(new Verified($verified));
        }

        return $verified;
    }
}
