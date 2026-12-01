<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_their_profile_and_email_change_requires_activation(): void
    {
        Notification::fake();
        $administrator = $this->completeSetup();

        $this->actingAs($administrator)
            ->putJson('/api/profile', [
                'name' => 'Updated Administrator',
                'email' => 'updated@example.test',
            ])
            ->assertStatus(202)
            ->assertJsonPath('status', 'activation_required')
            ->assertJsonPath('email', 'updated@example.test')
            ->assertJsonPath('resend_after', 180);

        $administrator->refresh();
        $this->assertSame('Updated Administrator', $administrator->name);
        $this->assertNull($administrator->email_verified_at);
        $this->assertFalse($administrator->is_active);
        $this->getJson('/api/user')->assertForbidden();
        Notification::assertSentTo($administrator, VerifyEmail::class);
    }

    public function test_user_can_change_password_after_entering_the_current_password(): void
    {
        $administrator = $this->completeSetup();

        $this->actingAs($administrator)
            ->putJson('/api/profile/password', [
                'current_password' => 'wrong-password',
                'password' => 'VmsSecure!2027',
                'password_confirmation' => 'VmsSecure!2027',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->actingAs($administrator)
            ->putJson('/api/profile/password', [
                'current_password' => 'VmsSecure!2026',
                'password' => 'VmsSecure!2027',
                'password_confirmation' => 'VmsSecure!2027',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('VmsSecure!2027', $administrator->fresh()->password));
    }

    public function test_super_administrator_must_transfer_the_role_before_deleting_their_account(): void
    {
        $administrator = $this->completeSetup();
        $recipient = User::factory()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $recipient->roles()->attach(Role::query()->where('slug', 'operator')->firstOrFail());

        $this->actingAs($administrator)
            ->deleteJson('/api/profile', ['password' => 'VmsSecure!2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transfer_to_user_id');

        $this->assertFalse($administrator->fresh()->trashed());

        $this->actingAs($administrator)
            ->deleteJson('/api/profile', [
                'password' => 'VmsSecure!2026',
                'transfer_to_user_id' => $recipient->id,
            ])
            ->assertOk();

        $this->assertSoftDeleted('users', ['id' => $administrator->id]);
        $this->assertTrue($recipient->fresh()->hasRole('super-administrator'));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $administrator->id,
            'action' => 'super_admin_role_transferred',
        ]);
    }

    public function test_super_administrator_cannot_transfer_the_role_to_an_unverified_user(): void
    {
        $administrator = $this->completeSetup();
        $recipient = User::factory()->create(['is_active' => false]);

        $this->actingAs($administrator)
            ->deleteJson('/api/profile', [
                'password' => 'VmsSecure!2026',
                'transfer_to_user_id' => $recipient->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transfer_to_user_id');

        $this->assertFalse($administrator->fresh()->trashed());
        $this->assertFalse($recipient->fresh()->hasRole('super-administrator'));
    }

    public function test_management_cannot_remove_the_last_super_administrator_role(): void
    {
        $administrator = $this->completeSetup();
        $operator = Role::query()->where('slug', 'operator')->firstOrFail();

        $this->actingAs($administrator)
            ->putJson("/api/admin/users/{$administrator->id}", [
                'role_ids' => [$operator->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role_ids');

        $this->assertTrue($administrator->fresh()->hasRole('super-administrator'));
    }

    public function test_user_table_uses_yajra_server_side_search_and_pagination(): void
    {
        $administrator = $this->completeSetup();
        $operator = User::factory()->create(['username' => 'village_operator']);
        $operator->roles()->attach(Role::query()->where('slug', 'operator')->firstOrFail());
        $operator->directPermissions()->attach(
            Permission::query()->where('slug', 'users.view')->firstOrFail(),
        );

        $this->actingAs($administrator)
            ->getJson('/api/admin/users?draw=4&start=0&length=1&search%5Bvalue%5D=village_operator')
            ->assertOk()
            ->assertJsonPath('draw', 4)
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.username', 'village_operator')
            ->assertJsonPath('data.0.direct_permissions.0.slug', 'users.view');

        $this->assertTrue($operator->fresh()->hasPermissionTo('users.view'));
    }

    public function test_crud_permissions_are_enforced_and_only_super_administrator_can_assign_permissions(): void
    {
        $superAdministrator = $this->completeSetup();
        $operatorRole = Role::query()->where('slug', 'operator')->firstOrFail();
        $editUsersPermission = Permission::query()->where('slug', 'users.edit')->firstOrFail();

        $this->actingAs($superAdministrator)
            ->postJson('/api/admin/users', [
                'name' => 'Permissioned User',
                'username' => 'permissioned_user',
                'email' => 'permissioned@example.test',
                'password' => 'VmsSecure!2026',
                'password_confirmation' => 'VmsSecure!2026',
                'role_ids' => [$operatorRole->id],
                'permission_ids' => [$editUsersPermission->id],
            ])
            ->assertCreated()
            ->assertJsonFragment(['slug' => 'users.edit']);

        $createdUser = User::query()->where('username', 'permissioned_user')->firstOrFail();
        $this->assertTrue($createdUser->hasPermissionTo('users.edit'));
        $this->assertFalse($createdUser->hasPermissionTo('users.view'));

        $createdUser->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();
        $this->actingAs($createdUser)
            ->getJson('/api/admin/users')
            ->assertOk();

        $this->actingAs($createdUser)
            ->putJson("/api/admin/users/{$superAdministrator->id}", ['name' => 'Updated by editor'])
            ->assertOk()
            ->assertJsonPath('name', 'Updated by editor');

        $creator = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
        $creator->roles()->attach($operatorRole);
        $creator->directPermissions()->attach(Permission::query()->where('slug', 'users.create')->firstOrFail());

        $this->actingAs($creator)
            ->getJson('/api/admin/users')
            ->assertForbidden();

        $this->actingAs($creator)
            ->postJson('/api/admin/users', [
                'name' => 'Created by user',
                'username' => 'created_by_user',
                'email' => 'created-by-user@example.test',
                'password' => 'VmsSecure!2026',
                'password_confirmation' => 'VmsSecure!2026',
            ])
            ->assertCreated();

        $this->actingAs($creator)
            ->postJson('/api/admin/users', [
                'name' => 'Blocked permissions',
                'username' => 'blocked_permissions',
                'email' => 'blocked-permissions@example.test',
                'password' => 'VmsSecure!2026',
                'password_confirmation' => 'VmsSecure!2026',
                'permission_ids' => [$editUsersPermission->id],
            ])
            ->assertForbidden();

        $viewer = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
        $viewer->roles()->attach(Role::query()->where('slug', 'viewer')->firstOrFail());
        $this->actingAs($viewer)
            ->putJson("/api/admin/users/{$superAdministrator->id}", ['name' => 'Blocked edit'])
            ->assertForbidden();
    }

    public function test_super_administrator_can_delete_users_and_transfer_the_highest_role(): void
    {
        $actor = $this->completeSetup();
        $target = User::factory()->create(['username' => 'former_admin']);
        $target->roles()->attach(Role::query()->where('slug', 'super-administrator')->firstOrFail());
        $recipient = User::factory()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $recipient->roles()->attach(Role::query()->where('slug', 'operator')->firstOrFail());

        $this->actingAs($actor)
            ->deleteJson("/api/admin/users/{$target->id}", [
                'password' => 'VmsSecure!2026',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transfer_to_user_id');

        $this->actingAs($actor)
            ->deleteJson("/api/admin/users/{$target->id}", [
                'password' => 'VmsSecure!2026',
                'transfer_to_user_id' => $recipient->id,
            ])
            ->assertOk();

        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertTrue($recipient->fresh()->hasRole('super-administrator'));
    }

    public function test_user_with_delete_permission_cannot_delete_a_super_administrator(): void
    {
        $superAdministrator = $this->completeSetup();
        $deleter = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
        $deleter->roles()->attach(Role::query()->where('slug', 'operator')->firstOrFail());
        $deleter->directPermissions()->attach(Permission::query()->where('slug', 'users.delete')->firstOrFail());
        $recipient = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
        $recipient->roles()->attach(Role::query()->where('slug', 'operator')->firstOrFail());

        $this->actingAs($deleter)
            ->deleteJson("/api/admin/users/{$superAdministrator->id}", [
                'password' => 'password',
                'transfer_to_user_id' => $recipient->id,
            ])
            ->assertForbidden();

        $this->assertFalse($superAdministrator->fresh()->trashed());
        $this->assertFalse($recipient->fresh()->hasRole('super-administrator'));
    }

    public function test_user_can_delete_their_account_with_password_confirmation(): void
    {
        $this->completeSetup();
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->deleteJson('/api/profile', ['password' => 'password'])
            ->assertOk();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_dashboard_user_statistics_are_limited_to_users_with_view_permission(): void
    {
        $administrator = $this->completeSetup();

        $this->actingAs($administrator)
            ->getJson('/api/admin/users/stats')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('active', 1)
            ->assertJsonPath('pending_email_verification', 0);

        $viewer = User::factory()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $viewer->roles()->attach(Role::query()->where('slug', 'viewer')->firstOrFail());

        $this->actingAs($viewer)
            ->getJson('/api/admin/users/stats')
            ->assertForbidden();
    }

    private function completeSetup(): User
    {
        $this->postJson('/api/setup', [
            'name' => 'Village Admin',
            'username' => 'village_admin',
            'email' => 'admin@example.test',
            'password' => 'VmsSecure!2026',
            'password_confirmation' => 'VmsSecure!2026',
        ])->assertCreated();

        $user = User::query()->where('username', 'village_admin')->firstOrFail();
        $user->forceFill([
            'email_verified_at' => now(),
            'is_active' => true,
        ])->save();

        return $user;
    }
}
