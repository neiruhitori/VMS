<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MenuController extends Controller
{
    private const ACTIONS = [
        'view' => 'View',
        'create' => 'Create',
        'edit' => 'Edit',
        'delete' => 'Delete',
    ];

    public function index()
    {
        $menus = Menu::query()
            ->with(['permissions:id,name,slug,module'])
            ->withCount([
                'permissions as non_super_admin_role_grants_count' => fn ($query) => $query
                    ->whereHas('roles', fn ($roles) => $roles->where('slug', '!=', 'super-administrator')),
                'permissions as non_super_admin_user_grants_count' => fn ($query) => $query
                    ->whereHas('users', fn ($users) => $users->whereDoesntHave('roles', fn ($roles) => $roles->where('slug', 'super-administrator'))),
            ])
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get(['id', 'name', 'slug', 'is_system', 'is_active', 'sort_order']);

        return $menus->map(function (Menu $menu): Menu {
            $menu->setAttribute(
                'has_non_super_admin_assignments',
                $menu->non_super_admin_role_grants_count > 0 || $menu->non_super_admin_user_grants_count > 0,
            );
            unset($menu->non_super_admin_role_grants_count, $menu->non_super_admin_user_grants_count);

            return $menu;
        });
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:menus,name'],
        ]);
        $slug = Str::slug($validated['name']);

        if (
            $slug === ''
            || Menu::query()->where('slug', $slug)->exists()
            || Permission::query()->where('module', $slug)->exists()
            || Permission::query()->where('slug', $slug)->exists()
        ) {
            throw ValidationException::withMessages([
                'name' => ['Nama menu tersebut sudah digunakan atau tidak dapat dijadikan alamat menu.'],
            ]);
        }

        $actorId = $request->user()->id;
        $menu = DB::transaction(function () use ($validated, $slug, $actorId): Menu {
            $menu = Menu::query()->create([
                'name' => $validated['name'],
                'slug' => $slug,
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 100,
            ]);

            foreach (self::ACTIONS as $action => $label) {
                Permission::query()->create([
                    'name' => "{$label} {$validated['name']}",
                    'slug' => "{$slug}.{$action}",
                    'module' => $slug,
                    'description' => "{$label} access for the {$validated['name']} menu.",
                ]);
            }

            $superAdministratorRole = Role::query()->where('slug', 'super-administrator')->first();
            if ($superAdministratorRole) {
                $superAdministratorRole->permissions()->syncWithoutDetaching($menu->permissions()->pluck('id'));
            }

            AuditLog::query()->create([
                'user_id' => $actorId,
                'action' => 'menu_created',
                'module' => 'menus',
                'description' => "Menu '{$menu->slug}' was created.",
            ]);

            return $menu;
        });

        $menu->setAttribute('has_non_super_admin_assignments', false);

        return response()->json($menu->load('permissions:id,name,slug,module'), 201);
    }

    public function update(Request $request, Menu $menu)
    {
        abort_if($menu->is_system, 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('menus', 'name')->ignore($menu->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (! array_key_exists('name', $validated) && ! array_key_exists('is_active', $validated)) {
            throw ValidationException::withMessages([
                'menu' => ['Tidak ada perubahan menu yang dikirim.'],
            ]);
        }

        $permissions = $menu->permissions()->get();
        $newSlug = isset($validated['name']) ? Str::slug($validated['name']) : $menu->slug;
        if ($newSlug === ''
            || Menu::query()->where('slug', $newSlug)->where('id', '!=', $menu->id)->exists()
            || Permission::query()
                ->where(function ($query) use ($newSlug): void {
                    $query->where('module', $newSlug)->orWhere('slug', $newSlug);
                })
                ->whereNotIn('id', $permissions->pluck('id'))
                ->exists()) {
            throw ValidationException::withMessages([
                'name' => ['Nama menu tersebut sudah digunakan atau tidak dapat dijadikan alamat menu.'],
            ]);
        }

        DB::transaction(function () use ($validated, $menu, $request, $permissions, $newSlug): void {
            if (isset($validated['name'])) {
                foreach ($permissions as $permission) {
                    $action = Str::afterLast($permission->slug, '.');
                    $label = Str::ucfirst($action);
                    $permission->forceFill([
                        'name' => "{$label} {$validated['name']}",
                        'slug' => "{$newSlug}.{$action}",
                        'module' => $newSlug,
                        'description' => "{$label} access for the {$validated['name']} menu.",
                    ])->save();
                }
            }

            $changes = [];
            if (isset($validated['name'])) {
                $changes['name'] = $validated['name'];
                $changes['slug'] = $newSlug;
            }
            if (array_key_exists('is_active', $validated)) {
                $changes['is_active'] = $validated['is_active'];
            }
            $menu->forceFill($changes)->save();
            AuditLog::query()->create([
                'user_id' => $request->user()->id,
                'action' => isset($validated['name']) ? 'menu_updated' : 'menu_status_updated',
                'module' => 'menus',
                'description' => isset($validated['name'])
                    ? "Menu '{$menu->slug}' was updated."
                    : "Menu '{$menu->slug}' was ".($menu->is_active ? 'activated' : 'deactivated').'.',
            ]);
        });

        $menu = $menu->fresh()->load('permissions:id,name,slug,module');
        $menu->setAttribute('has_non_super_admin_assignments', $this->hasNonSuperAdministratorAssignments($menu));

        return response()->json($menu);
    }

    public function destroy(Request $request, Menu $menu)
    {
        abort_if($menu->is_system, 404);

        DB::transaction(function () use ($request, $menu): void {
            $menu = Menu::query()->lockForUpdate()->findOrFail($menu->id);
            if ($this->hasNonSuperAdministratorAssignments($menu)) {
                throw ValidationException::withMessages([
                    'menu' => ['Menu tidak dapat dihapus karena izinnya sudah diberikan kepada pengguna atau role lain.'],
                ]);
            }

            $permissionIds = $menu->permissions()->pluck('id');
            AuditLog::query()->create([
                'user_id' => $request->user()->id,
                'action' => 'menu_deleted',
                'module' => 'menus',
                'description' => "Menu '{$menu->slug}' was deleted.",
            ]);

            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permission_user')->whereIn('permission_id', $permissionIds)->delete();
            Permission::query()->whereIn('id', $permissionIds)->delete();
            $menu->delete();
        });

        return response()->json(['message' => 'Menu berhasil dihapus.']);
    }

    private function hasNonSuperAdministratorAssignments(Menu $menu): bool
    {
        return $menu->permissions()
            ->where(function ($permissions): void {
                $permissions
                    ->whereHas('roles', fn ($roles) => $roles->where('slug', '!=', 'super-administrator'))
                    ->orWhereHas('users', fn ($users) => $users->whereDoesntHave('roles', fn ($roles) => $roles->where('slug', 'super-administrator')));
            })
            ->exists();
    }
}
