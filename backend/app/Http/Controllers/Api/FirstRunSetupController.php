<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApplicationSetup;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ActivationStatusToken;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class FirstRunSetupController extends Controller
{
    private const PERMISSIONS = [
        ['name' => 'View dashboard', 'slug' => 'dashboard.view', 'module' => 'dashboard'],
        ['name' => 'View users', 'slug' => 'users.view', 'module' => 'users'],
        ['name' => 'Create users', 'slug' => 'users.create', 'module' => 'users'],
        ['name' => 'Edit users', 'slug' => 'users.edit', 'module' => 'users'],
        ['name' => 'Delete users', 'slug' => 'users.delete', 'module' => 'users'],
        ['name' => 'View menus', 'slug' => 'menus.view', 'module' => 'menus'],
        ['name' => 'Create menus', 'slug' => 'menus.create', 'module' => 'menus'],
        ['name' => 'Edit menus', 'slug' => 'menus.edit', 'module' => 'menus'],
        ['name' => 'Delete menus', 'slug' => 'menus.delete', 'module' => 'menus'],
        ['name' => 'View roles', 'slug' => 'roles.view', 'module' => 'roles'],
        ['name' => 'Create roles', 'slug' => 'roles.create', 'module' => 'roles'],
        ['name' => 'Edit roles', 'slug' => 'roles.edit', 'module' => 'roles'],
        ['name' => 'View permissions', 'slug' => 'permissions.view', 'module' => 'permissions'],
        ['name' => 'View audit logs', 'slug' => 'audit-logs.view', 'module' => 'audit-logs'],
    ];

    public function status(): JsonResponse
    {
        $setupCompleted = ApplicationSetup::query()->findOrFail(1)->setup_completed_at !== null
            || User::query()->exists();

        return response()->json([
            'setup_required' => ! $setupCompleted,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $setup = ApplicationSetup::query()->lockForUpdate()->findOrFail(1);

            if ($setup->setup_completed_at !== null || User::query()->exists()) {
                throw ValidationException::withMessages([
                    'setup' => ['First run setup has already been completed.'],
                ]);
            }

            $permissions = collect(self::PERMISSIONS)->mapWithKeys(function (array $permission): array {
                $model = Permission::query()->firstOrCreate(
                    ['slug' => $permission['slug']],
                    ['name' => $permission['name'], 'module' => $permission['module']],
                );

                return [$model->slug => $model];
            });

            $roleDescriptions = [
                'super-administrator' => ['Super Administrator', 'Full access to all application features.'],
                'administrator' => ['Administrator', 'Manage users, roles, and application administration.'],
                'operator' => ['Operator', 'Access operational features assigned by an administrator.'],
                'viewer' => ['Viewer', 'Read-only access to assigned features.'],
            ];

            $roles = collect($roleDescriptions)->mapWithKeys(function (array $details, string $slug) use ($permissions): array {
                $role = Role::query()->firstOrCreate(
                    ['slug' => $slug],
                    ['name' => $details[0], 'description' => $details[1]],
                );

                $assigned = match ($slug) {
                    'super-administrator' => $permissions->keys()->all(),
                    'administrator' => ['dashboard.view', 'users.view', 'users.edit', 'menus.view', 'roles.view', 'roles.create', 'roles.edit', 'permissions.view', 'audit-logs.view'],
                    'operator' => ['dashboard.view'],
                    default => ['dashboard.view'],
                };
                $role->permissions()->sync($permissions->only($assigned)->pluck('id'));

                return [$slug => $role];
            });

            $administrator = User::query()->create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'is_active' => false,
            ]);
            $administrator->roles()->attach($roles['super-administrator']);

            $setup->forceFill(['setup_completed_at' => now()])->save();
            AuditLog::query()->create([
                'user_id' => $administrator->id,
                'action' => 'first_run_completed',
                'module' => 'system',
                'description' => 'Initial Super Administrator account created.',
            ]);

            return $administrator;
        });

        event(new Registered($user));
        $user->forceFill(['activation_email_sent_at' => now()])->save();

        return response()->json([
            'message' => 'Akun dibuat. Periksa email untuk mengaktifkan akun sebelum login.',
            'user_id' => $user->id,
            'activation_status_token' => ActivationStatusToken::for($user),
            'email' => $user->email,
            'resend_after' => 180,
        ], 201);
    }
}
