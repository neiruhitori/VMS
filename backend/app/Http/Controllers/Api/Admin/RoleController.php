<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index()
    {
        return Role::query()
            ->withCount(['users', 'permissions'])
            ->with('permissions:id,name,slug,module')
            ->orderBy('name')
            ->paginate(20);
    }

    public function permissions()
    {
        return Permission::query()
            ->whereIn('module', Menu::query()->select('slug'))
            ->orderBy('module')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'module', 'description']);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:roles,slug'],
            'description' => ['nullable', 'string', 'max:1000'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['string', 'exists:permissions,id'],
        ]);
        $this->ensureAllowedPermissionAssignments($request, $validated);

        $role = DB::transaction(function () use ($validated): Role {
            $role = Role::query()->create($validated);
            $role->permissions()->sync($validated['permission_ids'] ?? []);
            AuditLog::query()->create([
                'user_id' => auth()->id(),
                'action' => 'role_created',
                'module' => 'roles',
                'description' => "Role '{$role->slug}' was created.",
            ]);

            return $role;
        });

        return response()->json($role->load('permissions'), 201);
    }

    public function update(Request $request, Role $role)
    {
        if ($role->slug === 'super-administrator' && ! $request->user()->hasRole('super-administrator')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'slug' => ['sometimes', 'required', 'string', 'max:100', 'alpha_dash', Rule::unique('roles', 'slug')->ignore($role->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['string', 'exists:permissions,id'],
        ]);
        $this->ensureAllowedPermissionAssignments($request, $validated);

        DB::transaction(function () use ($validated, $role): void {
            $role->update(collect($validated)->except('permission_ids')->all());
            if (array_key_exists('permission_ids', $validated)) {
                $role->permissions()->sync($validated['permission_ids']);
            }
            AuditLog::query()->create([
                'user_id' => auth()->id(),
                'action' => 'role_updated',
                'module' => 'roles',
                'description' => "Role '{$role->slug}' was updated.",
            ]);
        });

        return response()->json($role->fresh()->load('permissions'));
    }

    private function ensureAllowedPermissionAssignments(Request $request, array $validated): void
    {
        if (array_key_exists('permission_ids', $validated) && ! $request->user()->hasRole('super-administrator')) {
            abort(403, 'Only a Super Administrator can assign role permissions.');
        }
    }
}
