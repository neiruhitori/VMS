<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['View dashboard', 'dashboard.view', 'dashboard'],
        ['View users', 'users.view', 'users'],
        ['Create users', 'users.create', 'users'],
        ['Edit users', 'users.edit', 'users'],
        ['Delete users', 'users.delete', 'users'],
        ['View roles', 'roles.view', 'roles'],
        ['Create roles', 'roles.create', 'roles'],
        ['Edit roles', 'roles.edit', 'roles'],
        ['View permissions', 'permissions.view', 'permissions'],
        ['View audit logs', 'audit-logs.view', 'audit-logs'],
    ];

    private const LEGACY_PERMISSIONS = [
        'users.manage' => ['users.view', 'users.edit'],
        'roles.manage' => ['roles.view', 'roles.create', 'roles.edit'],
    ];

    private const NEW_PERMISSION_SLUGS = [
        'users.create',
        'users.edit',
        'users.delete',
        'roles.create',
        'roles.edit',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('activation_password_choice_required')->default(false);
        });

        foreach (self::PERMISSIONS as [$name, $slug, $module]) {
            Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'module' => $module],
            );
        }

        foreach (self::LEGACY_PERMISSIONS as $legacySlug => $newSlugs) {
            $legacyPermission = Permission::query()->where('slug', $legacySlug)->first();
            if (! $legacyPermission) {
                continue;
            }

            $newPermissionIds = Permission::query()->whereIn('slug', $newSlugs)->pluck('id');
            $timestamp = now();

            foreach (DB::table('permission_role')->where('permission_id', $legacyPermission->id)->pluck('role_id') as $roleId) {
                foreach ($newPermissionIds as $permissionId) {
                    DB::table('permission_role')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
                }
            }

            foreach (DB::table('permission_user')->where('permission_id', $legacyPermission->id)->pluck('user_id') as $userId) {
                foreach ($newPermissionIds as $permissionId) {
                    DB::table('permission_user')->insertOrIgnore([
                        'user_id' => $userId,
                        'permission_id' => $permissionId,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $permissionIds = Permission::query()
            ->whereIn('slug', self::NEW_PERMISSION_SLUGS)
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permission_user')->whereIn('permission_id', $permissionIds)->delete();
        Permission::query()->whereIn('id', $permissionIds)->delete();

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('activation_password_choice_required');
        });
    }
};
