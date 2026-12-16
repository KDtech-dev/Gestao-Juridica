<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokenExpiracaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();
    }

    private function token(User $user): string
    {
        return $user->createToken('api-token')->plainTextToken;
    }

    public function test_tokens_expire_after_seven_days_by_default(): void
    {
        $this->assertSame(10080, config('sanctum.expiration'));

        $user = User::factory()->create();
        $token = $this->token($user);

        $this->withToken($token)->getJson('/api/profile')->assertOk();

        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_refresh_rejects_an_expired_token(): void
    {
        $user = User::factory()->create();
        $token = $this->token($user);

        $this->travel(8)->days();

        $this->withToken($token)->postJson('/api/auth/refresh')->assertUnauthorized();
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_refresh_swaps_a_valid_token(): void
    {
        $user = User::factory()->create();
        $token = $this->token($user);

        $this->withToken($token)->postJson('/api/auth/refresh')
            ->assertOk()
            ->assertJsonStructure(['data' => ['token']]);

        $this->assertSame(1, $user->tokens()->count());
    }
}
