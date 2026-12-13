<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\ActivationStatusToken;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);
        $emailChanged = $validated['email'] !== $user->email;

        $updatedUser = DB::transaction(function () use ($validated, $user, $emailChanged): User {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $changes = ['name' => $validated['name'], 'email' => $validated['email']];

            if ($emailChanged) {
                $changes['email_verified_at'] = null;
                $changes['activation_email_sent_at'] = null;
                $changes['is_active'] = false;
            }

            $user->forceFill($changes)->save();
            AuditLog::query()->create([
                'user_id' => $user->id,
                'action' => 'profile_updated',
                'module' => 'profile',
                'description' => 'User updated their profile information.',
            ]);

            return $user;
        });

        if ($emailChanged) {
            $updatedUser->forceFill(['remember_token' => Str::random(60)])->save();
            $updatedUser->tokens()->delete();
            DB::table('sessions')->where('user_id', $updatedUser->id)->delete();
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            event(new Registered($updatedUser));
            $updatedUser->forceFill(['activation_email_sent_at' => now()])->save();

            return response()->json([
                'status' => 'activation_required',
                'email' => $updatedUser->email,
                'user_id' => $updatedUser->id,
                'activation_status_token' => ActivationStatusToken::for($updatedUser),
                'message' => 'Email profil berubah. Aktifkan alamat email baru sebelum login kembali.',
                'resend_after' => User::ACTIVATION_EMAIL_COOLDOWN_MINUTES * 60,
            ], 202);
        }

        return response()->json([
            'user' => $updatedUser->fresh()->load('roles:id,name,slug'),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password saat ini tidak sesuai.'],
            ]);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();
        $user->tokens()->delete();

        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => 'profile_password_updated',
            'module' => 'profile',
            'description' => 'User changed their password.',
        ]);

        return response()->json(['message' => 'Password berhasil diperbarui.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'transfer_to_user_id' => ['nullable', 'string', 'exists:users,id'],
        ]);
        $user = $request->user();
        $recipientId = $validated['transfer_to_user_id'] ?? null;

        DB::transaction(function () use ($user, $recipientId, $validated): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! Hash::check($validated['password'], $account->password)) {
                throw ValidationException::withMessages([
                    'password' => ['Password tidak sesuai.'],
                ]);
            }

            if (! $account->hasRole('super-administrator') && $recipientId) {
                throw ValidationException::withMessages([
                    'transfer_to_user_id' => ['Transfer role hanya diperlukan untuk akun Super Administrator.'],
                ]);
            }

            if ($account->hasRole('super-administrator')) {
                if (! $recipientId || $recipientId === $account->id) {
                    throw ValidationException::withMessages([
                        'transfer_to_user_id' => ['Pilih pengguna lain untuk menerima role Super Administrator sebelum menghapus akun ini.'],
                    ]);
                }

                $recipient = User::query()
                    ->lockForUpdate()
                    ->find($recipientId);

                if (! $recipient || ! $recipient->is_active || ! $recipient->hasVerifiedEmail()) {
                    throw ValidationException::withMessages([
                        'transfer_to_user_id' => ['Penerima harus pengguna lain dengan akun aktif dan email terverifikasi.'],
                    ]);
                }

                $superAdministratorRole = Role::query()
                    ->where('slug', 'super-administrator')
                    ->firstOrFail();
                $recipient->roles()->syncWithoutDetaching([$superAdministratorRole->id]);
                $account->roles()->detach($superAdministratorRole->id);

                AuditLog::query()->create([
                    'user_id' => $account->id,
                    'action' => 'super_admin_role_transferred',
                    'module' => 'profile',
                    'description' => "Super Administrator role transferred to '{$recipient->username}'.",
                ]);
            }

            AuditLog::query()->create([
                'user_id' => $account->id,
                'action' => 'profile_deleted',
                'module' => 'profile',
                'description' => 'User deleted their own account.',
            ]);

            $account->tokens()->delete();
            DB::table('sessions')->where('user_id', $account->id)->delete();
            $account->roles()->detach();
            $account->delete();
        });

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Akun berhasil dihapus.']);
    }
}
