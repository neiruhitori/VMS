<?php

namespace Tests\Feature;

use App\Models\ApplicationSetup;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AdminCreatedUserActivation;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FirstRunSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_run_creates_super_administrator_and_initial_roles(): void
    {
        Notification::fake();

        $this->getJson('/api/setup/status')
            ->assertOk()
            ->assertJson(['setup_required' => true]);

        $response = $this->postJson('/api/setup', [
            'name' => 'Village Admin',
            'username' => 'village_admin',
            'email' => 'admin@example.test',
            'password' => 'VmsSecure!2026',
            'password_confirmation' => 'VmsSecure!2026',
        ]);

        $response->assertCreated()
            ->assertJsonPath('email', 'admin@example.test')
            ->assertJsonPath('resend_after', 180);
        $this->assertDatabaseHas('users', ['username' => 'village_admin']);
        $this->assertDatabaseHas('roles', ['slug' => 'super-administrator']);
        $this->assertDatabaseHas('permissions', ['slug' => 'users.create']);
        $this->assertNotNull(ApplicationSetup::query()->findOrFail(1)->setup_completed_at);

        $administrator = User::query()->where('username', 'village_admin')->firstOrFail();
        $this->assertTrue($administrator->hasRole('super-administrator'));
        $this->assertTrue($administrator->hasPermissionTo('roles.edit'));
        $this->assertTrue($administrator->hasPermissionTo('users.delete'));
        $this->assertSame(
            Permission::query()->count(),
            $administrator->roles()->firstOrFail()->permissions()->count(),
        );
        $this->assertFalse($administrator->is_active);
        $this->assertFalse($administrator->hasVerifiedEmail());
        $this->assertNotNull($administrator->activation_email_sent_at);
        Notification::assertSentTo($administrator, VerifyEmail::class);
    }

    public function test_first_run_rejects_an_email_already_in_use(): void
    {
        $this->completeSetup();

        $this->postJson('/api/setup', [
            'name' => 'Another Admin',
            'username' => 'another_admin',
            'email' => 'admin@example.test',
            'password' => 'VmsSecure!2026',
            'password_confirmation' => 'VmsSecure!2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_first_run_cannot_be_repeated(): void
    {
        $this->completeSetup();

        $this->postJson('/api/setup', [
            'name' => 'Another Admin',
            'username' => 'another_admin',
            'email' => 'another@example.test',
            'password' => 'VmsSecure!2026',
            'password_confirmation' => 'VmsSecure!2026',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_super_administrator_can_access_role_management_api(): void
    {
        $administrator = $this->completeSetup();

        $this->actingAs($administrator)
            ->getJson('/api/admin/roles')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'administrator');
    }

    public function test_super_administrator_can_create_a_user_with_a_role(): void
    {
        $administrator = $this->completeSetup();
        $operator = Role::query()->where('slug', 'operator')->firstOrFail();
        Notification::fake();

        $this->actingAs($administrator)
            ->postJson('/api/admin/users', [
                'name' => 'Village Operator',
                'username' => 'village_operator',
                'email' => 'operator@example.test',
                'password' => 'VmsSecure!2026',
                'password_confirmation' => 'VmsSecure!2026',
                'role_ids' => [$operator->id],
            ])
            ->assertCreated()
            ->assertJsonPath('username', 'village_operator');

        $user = User::query()->where('username', 'village_operator')->firstOrFail();
        $this->assertTrue(Hash::check('VmsSecure!2026', $user->password));
        $this->assertTrue($user->hasRole('operator'));
        $this->assertFalse($user->is_active);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNotNull($user->activation_email_sent_at);
        Notification::assertSentTo(
            $user,
            AdminCreatedUserActivation::class,
            fn (AdminCreatedUserActivation $notification) => in_array(
                'Password: VmsSecure!2026',
                $notification->toMail($user)->introLines,
                true,
            ),
        );
        $this->assertTrue($user->activation_password_choice_required);
    }

    public function test_admin_created_user_can_choose_a_new_password_during_activation(): void
    {
        Notification::fake();
        $administrator = $this->completeSetup();
        $operator = Role::query()->where('slug', 'operator')->firstOrFail();

        $this->actingAs($administrator)
            ->postJson('/api/admin/users', [
                'name' => 'Village Operator',
                'username' => 'village_operator',
                'email' => 'operator@example.test',
                'password' => 'VmsSecure!2026',
                'password_confirmation' => 'VmsSecure!2026',
                'role_ids' => [$operator->id],
            ])
            ->assertCreated();

        $user = User::query()->where('username', 'village_operator')->firstOrFail();
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->get($verificationUrl)
            ->assertOk()
            ->assertSee('Tetap gunakan password yang diberikan administrator');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->post($verificationUrl, [
            'password_choice' => 'change',
            'password' => 'VmsSecure!2027',
            'password_confirmation' => 'VmsSecure!2027',
        ])->assertOk()
            ->assertSee('Email berhasil diverifikasi');

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->activation_password_choice_required);
        $this->assertTrue(Hash::check('VmsSecure!2027', $user->password));
    }

    public function test_admin_created_user_can_keep_the_password_from_the_activation_email(): void
    {
        Notification::fake();
        $administrator = $this->completeSetup();

        $this->actingAs($administrator)
            ->postJson('/api/admin/users', [
                'name' => 'Keep Password User',
                'username' => 'keep_password_user',
                'email' => 'keep-password@example.test',
                'password' => 'VmsSecure!2026',
                'password_confirmation' => 'VmsSecure!2026',
            ])
            ->assertCreated();

        $user = User::query()->where('username', 'keep_password_user')->firstOrFail();
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->post($verificationUrl, ['password_choice' => 'keep'])
            ->assertOk()
            ->assertSee('Email berhasil diverifikasi');

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('VmsSecure!2026', $user->password));
    }

    public function test_admin_cannot_create_another_user_with_the_same_email(): void
    {
        $administrator = $this->completeSetup();
        $operator = Role::query()->where('slug', 'operator')->firstOrFail();

        $this->actingAs($administrator)
            ->postJson('/api/admin/users', [
                'name' => 'Duplicate Email User',
                'username' => 'duplicate_email_user',
                'email' => 'admin@example.test',
                'password' => 'VmsSecure!2026',
                'password_confirmation' => 'VmsSecure!2026',
                'role_ids' => [$operator->id],
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_role_permissions_are_enforced_by_the_api(): void
    {
        $this->completeSetup();
        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::query()->where('slug', 'viewer')->firstOrFail());

        $this->actingAs($viewer)
            ->getJson('/api/admin/users')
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
