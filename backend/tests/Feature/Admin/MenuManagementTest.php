<?php

namespace Tests\Feature\Admin;

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_administrator_can_create_a_dynamic_menu_with_action_permissions(): void
    {
        $administrator = $this->createSuperAdministrator();

        $this->actingAs($administrator)
            ->postJson('/api/admin/menus', ['name' => 'Data Kependudukan'])
            ->assertCreated()
            ->assertJsonPath('name', 'Data Kependudukan')
            ->assertJsonPath('slug', 'data-kependudukan')
            ->assertJsonPath('is_active', true)
            ->assertJsonCount(4, 'permissions');

        $this->assertDatabaseHas('menus', [
            'name' => 'Data Kependudukan',
            'slug' => 'data-kependudukan',
            'is_system' => false,
        ]);
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $this->assertDatabaseHas('permissions', [
                'slug' => "data-kependudukan.{$action}",
                'module' => 'data-kependudukan',
            ]);
        }
        $this->assertSame(
            4,
            Permission::query()
                ->where('module', 'data-kependudukan')
                ->whereHas('roles', fn ($query) => $query->where('slug', 'super-administrator'))
                ->count(),
        );
    }

    public function test_menu_cannot_reuse_an_internal_permission_module_slug(): void
    {
        $administrator = $this->createSuperAdministrator();

        $this->actingAs($administrator)
            ->postJson('/api/admin/menus', ['name' => 'Roles'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_super_administrator_can_rename_a_dynamic_menu_and_its_permissions(): void
    {
        $administrator = $this->createSuperAdministrator();
        $menu = Menu::query()->create([
            'name' => 'Data Kependudukan',
            'slug' => 'data-kependudukan',
            'is_system' => false,
            'sort_order' => 100,
        ]);
        $permission = $menu->permissions()->create([
            'name' => 'View Data Kependudukan',
            'slug' => "{$menu->slug}.view",
            'module' => $menu->slug,
        ]);
        $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
        $user->directPermissions()->attach($permission);

        $this->actingAs($administrator)
            ->putJson("/api/admin/menus/{$menu->id}", ['name' => 'Data Penduduk'])
            ->assertOk()
            ->assertJsonPath('name', 'Data Penduduk')
            ->assertJsonPath('slug', 'data-penduduk');

        $this->assertDatabaseHas('permissions', [
            'id' => $permission->id,
            'slug' => 'data-penduduk.view',
            'module' => 'data-penduduk',
        ]);
        $this->assertTrue($user->fresh()->hasPermissionTo('data-penduduk.view'));
        $this->assertFalse($user->fresh()->hasPermissionTo('data-kependudukan.view'));
    }

    public function test_super_administrator_can_delete_an_unassigned_menu_and_its_permissions(): void
    {
        $administrator = $this->createSuperAdministrator();

        $this->actingAs($administrator)
            ->postJson('/api/admin/menus', ['name' => 'Menu Kosong'])
            ->assertCreated();

        $menu = Menu::query()->where('slug', 'menu-kosong')->firstOrFail();
        $permissionIds = $menu->permissions()->pluck('id');

        $this->actingAs($administrator)
            ->deleteJson("/api/admin/menus/{$menu->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Menu berhasil dihapus.');

        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);
        $this->assertSame(0, Permission::query()->whereIn('id', $permissionIds)->count());
        $this->assertSame(0, DB::table('permission_role')->whereIn('permission_id', $permissionIds)->count());
        $this->assertSame(0, DB::table('permission_user')->whereIn('permission_id', $permissionIds)->count());
    }

    public function test_menu_with_non_super_administrator_permission_assignments_cannot_be_deleted(): void
    {
        $administrator = $this->createSuperAdministrator();
        $this->actingAs($administrator)
            ->postJson('/api/admin/menus', ['name' => 'Data Anggaran'])
            ->assertCreated();

        $menu = Menu::query()->where('slug', 'data-anggaran')->firstOrFail();
        $permissions = $menu->permissions()->get();
        $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
        $user->directPermissions()->attach($permissions->first());
        Role::query()->where('slug', 'operator')->firstOrFail()->permissions()->attach($permissions->last());

        $menusResponse = $this->actingAs($administrator)
            ->getJson('/api/admin/menus')
            ->assertOk();
        $menuEntry = collect($menusResponse->json())->firstWhere('id', $menu->id);
        $this->assertTrue($menuEntry['has_non_super_admin_assignments']);

        $this->actingAs($administrator)
            ->deleteJson("/api/admin/menus/{$menu->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('menu');

        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
    }

    public function test_dynamic_sidebar_menu_is_visible_only_to_users_with_its_permission(): void
    {
        $administrator = $this->createSuperAdministrator();
        $menu = Menu::query()->create([
            'name' => 'Data Kependudukan',
            'slug' => 'data-kependudukan',
            'is_system' => false,
            'sort_order' => 100,
        ]);
        $permission = Permission::query()->create([
            'name' => 'View Data Kependudukan',
            'slug' => "{$menu->slug}.view",
            'module' => $menu->slug,
        ]);
        $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
        $user->directPermissions()->attach($permission);
        $user->directPermissions()->attach(
            Permission::query()->whereIn('slug', ['users.view', 'menus.view'])->get(),
        );

        $this->actingAs($administrator)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonFragment(['slug' => $menu->slug]);

        $this->actingAs($user)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'dashboard'])
            ->assertJsonFragment(['slug' => $menu->slug])
            ->assertJsonMissing(['slug' => 'users'])
            ->assertJsonMissing(['slug' => 'menus']);

        $this->actingAs($user)
            ->getJson('/api/admin/menus')
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson('/api/admin/users')
            ->assertForbidden();
    }

    public function test_inactive_dynamic_menu_is_hidden_from_sidebar_and_can_be_reactivated(): void
    {
        $administrator = $this->createSuperAdministrator();
        $menu = Menu::query()->create([
            'name' => 'Data Kependudukan',
            'slug' => 'data-kependudukan',
            'is_system' => false,
            'sort_order' => 100,
        ]);
        $menu->permissions()->create([
            'name' => 'View Data Kependudukan',
            'slug' => "{$menu->slug}.view",
            'module' => $menu->slug,
        ]);

        $this->actingAs($administrator)
            ->putJson("/api/admin/menus/{$menu->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->actingAs($administrator)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonMissing(['slug' => $menu->slug]);

        $this->actingAs($administrator)
            ->putJson("/api/admin/menus/{$menu->id}", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('is_active', true);

        $this->actingAs($administrator)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonFragment(['slug' => $menu->slug]);
    }

    private function createSuperAdministrator(): User
    {
        $this->postJson('/api/setup', [
            'name' => 'Village Admin',
            'username' => 'village_admin',
            'email' => 'admin@example.test',
            'password' => 'VmsSecure!2026',
            'password_confirmation' => 'VmsSecure!2026',
        ])->assertCreated();

        $administrator = User::query()->where('username', 'village_admin')->firstOrFail();
        $administrator->forceFill([
            'email_verified_at' => now(),
            'is_active' => true,
        ])->save();

        return $administrator;
    }
}
