<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();
    }

    public function test_login_with_valid_credentials_returns_token(): void
    {
        $user = User::factory()->create([
            'email' => 'advogado@example.com',
            'password' => Hash::make('senha-correta1'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'identifier' => 'advogado@example.com',
            'password' => 'senha-correta1',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'advogado@example.com',
            'password' => Hash::make('senha-correta1'),
        ]);

        $this->postJson('/api/auth/login', [
            'identifier' => 'advogado@example.com',
            'password' => 'senha-errada1',
        ])->assertUnprocessable();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_login_is_throttled_after_too_many_attempts(): void
    {
        User::factory()->create([
            'email' => 'advogado@example.com',
            'password' => Hash::make('senha-correta1'),
        ]);

        $payload = [
            'identifier' => 'advogado@example.com',
            'password' => 'senha-errada1',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/auth/login', $payload)->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', $payload)->assertTooManyRequests();

        $this->postJson('/api/auth/login', [
            'identifier' => 'advogado@example.com',
            'password' => 'senha-correta1',
        ])->assertTooManyRequests();
    }

    public function test_forgot_password_responds_the_same_for_existing_and_unknown_email(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'advogado@example.com']);

        $existing = $this->postJson('/api/auth/forgot-password', [
            'email' => 'advogado@example.com',
        ]);

        $unknown = $this->postJson('/api/auth/forgot-password', [
            'email' => 'ninguem@example.com',
        ]);

        $existing->assertOk();
        $unknown->assertOk();
        $this->assertSame($existing->json(), $unknown->json());

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_forgot_password_responds_the_same_when_link_was_just_sent(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'advogado@example.com']);

        $first = $this->postJson('/api/auth/forgot-password', ['email' => 'advogado@example.com']);
        $second = $this->postJson('/api/auth/forgot-password', ['email' => 'advogado@example.com']);

        $first->assertOk();
        $second->assertOk();
        $this->assertSame($first->json(), $second->json());
    }

    public function test_reset_password_with_valid_token_changes_password(): void
    {
        $user = User::factory()->create([
            'email' => 'advogado@example.com',
            'password' => Hash::make('senha-antiga1'),
        ]);
        $user->createToken('dispositivo-antigo');
        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => 'advogado@example.com',
            'password' => 'senha-nova123',
            'password_confirmation' => 'senha-nova123',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'auth.resetPassword.success');

        $user->refresh();
        $this->assertTrue(Hash::check('senha-nova123', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_reset_password_with_invalid_token_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'advogado@example.com',
            'password' => Hash::make('senha-antiga1'),
        ]);

        $this->postJson('/api/auth/reset-password', [
            'token' => 'token-invalido',
            'email' => 'advogado@example.com',
            'password' => 'senha-nova123',
            'password_confirmation' => 'senha-nova123',
        ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'auth.resetPassword.invalidToken');

        $this->assertTrue(Hash::check('senha-antiga1', $user->refresh()->password));
    }

    public function test_reset_password_responds_the_same_for_unknown_email_and_wrong_token(): void
    {
        User::factory()->create(['email' => 'advogado@example.com']);

        $payload = [
            'token' => 'token-invalido',
            'password' => 'senha-nova123',
            'password_confirmation' => 'senha-nova123',
        ];

        $existing = $this->postJson('/api/auth/reset-password', $payload + ['email' => 'advogado@example.com']);
        $unknown = $this->postJson('/api/auth/reset-password', $payload + ['email' => 'ninguem@example.com']);

        $existing->assertStatus(400)->assertJsonPath('message', 'auth.resetPassword.invalidToken');
        $unknown->assertStatus($existing->status());
        $this->assertSame($existing->json(), $unknown->json());
    }
}
