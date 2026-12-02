<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AdminCreatedUserActivation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class UserController extends Controller
{
    public function stats()
    {
        return response()->json([
            'total' => User::query()->count(),
            'active' => User::query()->where('is_active', true)->count(),
            'pending_email_verification' => User::query()->whereNull('email_verified_at')->count(),
        ]);
    }

    public function index(Request $request)
    {
        $request->merge([
            'start' => max(0, $request->integer('start')),
            'length' => min(max($request->integer('length', 15), 1), 100),
        ]);
        $query = User::query()
            ->with(['roles:id,name,slug', 'directPermissions:id,name,slug,module'])
            ->orderBy('name');

        return DataTables::eloquent($query)
            ->filter(function ($query) use ($request): void {
                $search = trim((string) $request->input('search.value', ''));
                if ($search === '') {
                    return;
                }

                $query->where(fn ($users) => $users
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"));
            })
            ->toJson();
    }

    public function transferCandidates()
    {
        return User::query()
            ->where('is_active', true)
            ->whereNotNull('email_verified_at')
            ->orderBy('name')
            ->get(['id', 'name', 'username']);
    }

    public function store(Request $request)
    {
        $isSuperAdministrator = $request->user()->hasRole('super-administrator');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['string', 'exists:roles,id'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['string', 'exists:permissions,id'],
        ]);
        $roleIds = $validated['role_ids'] ?? ($isSuperAdministrator ? [] : [Role::query()->where('slug', 'operator')->firstOrFail()->id]);
        if (array_key_exists('role_ids', $validated)) {
            $this->ensureAllowedRoles($request, $roleIds);
        }
        $this->ensureAllowedPermissions($request, $validated);

        $user = DB::transaction(function () use ($validated, $roleIds): User {
            $user = User::query()->create([
                ...collect($validated)->except(['role_ids', 'permission_ids'])->all(),
                'is_active' => false,
            ]);
            $user->forceFill(['activation_password_choice_required' => true])->save();
            $user->roles()->sync($roleIds);
            $user->directPermissions()->sync($this->permissionIdsWithViewPermissions($validated['permission_ids'] ?? []));
            AuditLog::query()->create([
                'user_id' => auth()->id(),
                'action' => 'user_created',
                'module' => 'users',
                'description' => "User '{$user->username}' was created.",
            ]);

            return $user;
        });

        $user->notify(new AdminCreatedUserActivation($validated['password']));
        $user->forceFill(['activation_email_sent_at' => now()])->save();

        return response()->json($user->load(['roles:id,name,slug', 'directPermissions:id,name,slug,module']), 201);
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'username' => ['sometimes', 'required', 'string', 'max:100', 'alpha_dash', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['sometimes', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'nullable', 'confirmed', Password::defaults()],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['string', 'exists:roles,id'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['string', 'exists:permissions,id'],
        ]);

        if ($user->is(auth()->user()) && ($validated['is_active'] ?? true) === false) {
            return response()->json(['message' => 'You cannot deactivate your own account.'], 422);
        }
        if (array_key_exists('role_ids', $validated)) {
            $this->ensureAllowedRoles($request, $validated['role_ids']);
        }
        $this->ensureAllowedPermissions($request, $validated);

        $emailChanged = isset($validated['email']) && $validated['email'] !== $user->email;

        DB::transaction(function () use ($validated, $user, $emailChanged): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if (array_key_exists('role_ids', $validated)) {
                $superAdministratorRole = Role::query()
                    ->where('slug', 'super-administrator')
                    ->lockForUpdate()
                    ->first();
                $keepsSuperAdministratorRole = $superAdministratorRole
                    && in_array($superAdministratorRole->id, $validated['role_ids'], true);
                $anotherSuperAdministratorExists = User::query()
                    ->where('id', '!=', $user->id)
                    ->whereHas('roles', fn ($query) => $query->where('slug', 'super-administrator'))
                    ->exists();

                if ($user->hasRole('super-administrator') && ! $keepsSuperAdministratorRole && ! $anotherSuperAdministratorExists) {
                    throw ValidationException::withMessages([
                        'role_ids' => ['Pindahkan role Super Administrator kepada pengguna lain sebelum menghapusnya dari akun ini.'],
                    ]);
                }
            }

            $changes = collect($validated)->except(['role_ids', 'permission_ids'])->filter(fn ($value) => $value !== null)->all();
            if ($emailChanged) {
                $changes['email_verified_at'] = null;
                $changes['activation_email_sent_at'] = null;
                $changes['is_active'] = false;
            }
            $user->forceFill($changes)->save();
            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                $user->tokens()->delete();
            }
            if (array_key_exists('role_ids', $validated)) {
                $user->roles()->sync($validated['role_ids']);
            }
            if (array_key_exists('permission_ids', $validated)) {
                $user->directPermissions()->sync($this->permissionIdsWithViewPermissions($validated['permission_ids']));
            }
            AuditLog::query()->create([
                'user_id' => auth()->id(),
                'action' => 'user_updated',
                'module' => 'users',
                'description' => "User '{$user->username}' was updated.",
            ]);
        });

        if ($emailChanged) {
            $updatedUser = $user->fresh();
            event(new Registered($updatedUser));
            $updatedUser->forceFill(['activation_email_sent_at' => now()])->save();
        }

        return response()->json($user->fresh()->load(['roles:id,name,slug', 'directPermissions:id,name,slug,module']));
    }

    public function destroy(Request $request, User $user)
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'transfer_to_user_id' => ['nullable', 'string', 'exists:users,id'],
        ]);
        $actor = $request->user();
        $recipientId = $validated['transfer_to_user_id'] ?? null;

        if (! Hash::check($validated['password'], $actor->password)) {
            throw ValidationException::withMessages([
                'password' => ['Password saat ini tidak sesuai.'],
            ]);
        }

        DB::transaction(function () use ($actor, $user, $recipientId): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($account->is($actor)) {
                throw ValidationException::withMessages([
                    'user' => ['Gunakan menu profil untuk menghapus akun Anda sendiri.'],
                ]);
            }

            if ($account->hasRole('super-administrator')) {
                abort_unless($actor->hasRole('super-administrator'), 403);

                if (! $recipientId || $recipientId === $account->id) {
                    throw ValidationException::withMessages([
                        'transfer_to_user_id' => ['Pilih pengguna lain yang aktif dan terverifikasi untuk menerima role Super Administrator.'],
                    ]);
                }

                $recipient = User::query()->lockForUpdate()->find($recipientId);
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
                    'user_id' => $actor->id,
                    'action' => 'super_admin_role_transferred',
                    'module' => 'users',
                    'description' => "Super Administrator role transferred from '{$account->username}' to '{$recipient->username}'.",
                ]);
            } elseif ($recipientId) {
                throw ValidationException::withMessages([
                    'transfer_to_user_id' => ['Transfer role hanya diperlukan untuk akun Super Administrator.'],
                ]);
            }

            AuditLog::query()->create([
                'user_id' => $actor->id,
                'action' => 'user_deleted',
                'module' => 'users',
                'description' => "User '{$account->username}' was deleted by '{$actor->username}'.",
            ]);

            $account->tokens()->delete();
            DB::table('sessions')->where('user_id', $account->id)->delete();
            $account->roles()->detach();
            $account->directPermissions()->detach();
            $account->delete();
        });

        return response()->json(['message' => 'Akun pengguna berhasil dihapus.']);
    }

    private function ensureAllowedRoles(Request $request, array $roleIds): void
    {
        if ($request->user()->hasRole('super-administrator')) {
            return;
        }

        if (Role::query()->whereIn('id', $roleIds)->where('slug', 'super-administrator')->exists()) {
            abort(403, 'Only a Super Administrator can assign that role.');
        }

        $actorPermissions = $request->user()->roles()
            ->with('permissions:id,slug')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->merge($request->user()->directPermissions()->pluck('slug'))
            ->unique();
        $assignedPermissions = Role::query()
            ->whereIn('id', $roleIds)
            ->with('permissions:id,slug')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique();

        if ($assignedPermissions->diff($actorPermissions)->isNotEmpty()) {
            abort(403, 'You cannot assign roles with permissions you do not have.');
        }
    }

    private function ensureAllowedPermissions(Request $request, array $validated): void
    {
        if (array_key_exists('permission_ids', $validated) && ! $request->user()->hasRole('super-administrator')) {
            abort(403, 'Only a Super Administrator can assign user permissions.');
        }

        if (array_key_exists('permission_ids', $validated) && Permission::query()
            ->whereIn('id', $validated['permission_ids'])
            ->whereNotIn('module', Menu::query()->where('is_system', false)->select('slug'))
            ->exists()) {
            throw ValidationException::withMessages([
                'permission_ids' => ['Permission hanya dapat diatur untuk menu dinamis.'],
            ]);
        }
    }

    private function permissionIdsWithViewPermissions(array $permissionIds): array
    {
        $selectedPermissions = Permission::query()
            ->whereIn('id', $permissionIds)
            ->get(['id', 'slug', 'module']);
        $managedModules = $selectedPermissions
            ->filter(fn (Permission $permission) => str_ends_with($permission->slug, '.manage'))
            ->pluck('module');
        $viewPermissionIds = Permission::query()
            ->whereIn('module', $managedModules)
            ->get(['id', 'slug', 'module'])
            ->filter(fn (Permission $permission) => $permission->slug === "{$permission->module}.view")
            ->pluck('id');

        return $selectedPermissions->pluck('id')
            ->merge($viewPermissionIds)
            ->unique()
            ->values()
            ->all();
    }
}
