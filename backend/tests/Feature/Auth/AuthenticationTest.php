<?php

namespace Tests\Feature\Auth;

use App\Models\EmailLoginCode;
use App\Models\User;
use App\Notifications\LoginOtpCode;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $response = $this->withHeader('Origin', 'http://127.0.0.1:5173')->postJson('/api/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $response->assertAccepted()
            ->assertJson([
                'status' => 'otp_required',
                'expires_in' => 180,
                'resend_after' => 180,
            ])
            ->assertJsonStructure(['challenge_id']);
        $this->assertGuest();
        Notification::assertSentTo($user, LoginOtpCode::class);
        $this->assertDatabaseHas('email_login_codes', [
            'user_id' => $user->id,
            'attempts' => 0,
            'send_count' => 1,
        ]);
    }

    public function test_user_is_authenticated_only_after_valid_email_otp(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $loginResponse = $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login', [
                'username' => $user->username,
                'password' => 'password',
            ])->assertAccepted();
        $challengeId = $loginResponse->json('challenge_id');

        $notification = Notification::sent($user, LoginOtpCode::class)->first();
        $this->assertNotNull($notification);
        $this->assertGuest();
        $this->flushSession();

        $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login/verify-otp', [
                'challenge_id' => $challengeId,
                'code' => $notification->code,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(EmailLoginCode::query()->where('user_id', $user->id)->firstOrFail()->consumed_at);
    }

    public function test_invalid_otp_does_not_consume_challenge_and_attempts_are_limited(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $loginResponse = $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login', [
                'username' => $user->username,
                'password' => 'password',
            ])->assertAccepted();
        $challengeId = $loginResponse->json('challenge_id');

        $challenge = EmailLoginCode::query()->where('user_id', $user->id)->firstOrFail();
        $notification = Notification::sent($user, LoginOtpCode::class)->first();
        $wrongCode = str_pad((string) (((int) $notification->code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
        $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login/verify-otp', [
                'challenge_id' => $challengeId,
                'code' => $wrongCode,
            ])
            ->assertUnprocessable();
        $this->assertSame(1, $challenge->fresh()->attempts);

        $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login/verify-otp', [
                'challenge_id' => $challengeId,
                'code' => $notification->code,
            ])
            ->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_fifth_invalid_otp_attempt_locks_the_challenge(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $loginResponse = $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login', [
                'username' => $user->username,
                'password' => 'password',
            ])->assertAccepted();
        $challengeId = $loginResponse->json('challenge_id');

        $challenge = EmailLoginCode::query()->where('user_id', $user->id)->firstOrFail();
        $notification = Notification::sent($user, LoginOtpCode::class)->first();
        $wrongCode = str_pad((string) (((int) $notification->code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withHeader('Origin', 'http://127.0.0.1:5173')
                ->postJson('/api/login/verify-otp', [
                    'challenge_id' => $challengeId,
                    'code' => $wrongCode,
                ])
                ->assertUnprocessable();
        }

        $lockedChallenge = $challenge->fresh();
        $this->assertSame(5, $lockedChallenge->attempts);
        $this->assertNotNull($lockedChallenge->consumed_at);
        $this->assertGuest();
    }

    public function test_otp_cannot_be_used_after_expiration(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $loginResponse = $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login', [
                'username' => $user->username,
                'password' => 'password',
            ])->assertAccepted();
        $challengeId = $loginResponse->json('challenge_id');

        $notification = Notification::sent($user, LoginOtpCode::class)->first();
        $this->travel(4)->minutes();

        $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login/verify-otp', [
                'challenge_id' => $challengeId,
                'code' => $notification->code,
            ])
            ->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_otp_can_be_resent_without_a_send_limit_after_each_cooldown(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $loginResponse = $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login', [
                'username' => $user->username,
                'password' => 'password',
            ])->assertAccepted();
        $challengeId = $loginResponse->json('challenge_id');

        $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/login/resend-otp', ['challenge_id' => $challengeId])
            ->assertTooManyRequests()
            ->assertJsonPath('retry_after', 180);

        for ($send = 0; $send < 4; $send++) {
            $this->travel(3)->minutes();
            $this->withHeader('Origin', 'http://127.0.0.1:5173')
                ->postJson('/api/login/resend-otp', ['challenge_id' => $challengeId])
                ->assertAccepted();
        }

        $this->assertSame(5, EmailLoginCode::query()->where('user_id', $user->id)->firstOrFail()->send_count);
        $this->assertCount(5, Notification::sent($user, LoginOtpCode::class));
    }

    public function test_unverified_users_cannot_start_login_and_can_resend_activation(): void
    {
        $user = User::factory()->unverified()->create(['is_active' => false]);
        Notification::fake();

        $this->postJson('/api/login', [
            'username' => $user->username,
            'password' => 'password',
        ])->assertStatus(409)
            ->assertJson([
                'status' => 'activation_required',
                'email' => $user->email,
                'resend_after' => 0,
            ]);
        $this->assertGuest();
        Notification::assertNothingSent();

        $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->postJson('/api/activation/resend', ['email' => $user->email])
            ->assertOk()
            ->assertJsonStructure(['message']);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_activation_resend_has_a_three_minute_cooldown(): void
    {
        $user = User::factory()->unverified()->create([
            'is_active' => false,
            'activation_email_sent_at' => now(),
        ]);
        Notification::fake();

        $this->postJson('/api/activation/resend', ['email' => $user->email])
            ->assertTooManyRequests()
            ->assertJsonPath('retry_after', 180);
        Notification::assertNothingSent();

        $this->travel(3)->minutes();
        $this->postJson('/api/activation/resend', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('resend_after', 180);
        $this->travel(3)->minutes();
        $this->postJson('/api/activation/resend', ['email' => $user->email])
            ->assertOk();
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->withHeader('Origin', 'http://127.0.0.1:5173')->postJson('/api/login', [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_inactive_users_cannot_authenticate(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->withHeader('Origin', 'http://127.0.0.1:5173')->postJson('/api/login', [
            'username' => $user->username,
            'password' => 'password',
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeader('Origin', 'http://127.0.0.1:5173')
            ->actingAs($user)
            ->postJson('/api/logout');

        $response->assertNoContent();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'logout',
        ]);
    }
}
