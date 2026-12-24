<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LimiteDeRequisicoesTest extends TestCase
{
    use RefreshDatabase;

    public function test_toda_rota_da_api_tem_limite(): void
    {
        $semLimite = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($rota) => str_starts_with($rota->uri(), 'api/') && $rota->getName() !== 'api.docs')
            ->reject(fn ($rota) => collect(app('router')->gatherRouteMiddleware($rota))->contains(
                fn ($middleware) => is_string($middleware) && str_contains($middleware, 'ThrottleRequests')
            ))
            ->map(fn ($rota) => $rota->uri())
            ->values()
            ->all();

        $this->assertSame([], $semLimite);
    }

    public function test_visitante_recebe_429_depois_do_limite(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);

        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/categorias')->assertOk();
        }

        $this->getJson('/api/categorias')->assertTooManyRequests()->assertJsonPath('message', 'auth.throttled');
    }

    public function test_tentativas_da_senha_atual_sao_limitadas(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $corpo = ['current_password' => 'errada', 'new_password' => 'senha-nova1', 'new_password_confirmation' => 'senha-nova1'];

        for ($i = 0; $i < 5; $i++) {
            $this->putJson('/api/profile/password', $corpo)->assertUnprocessable();
        }

        $this->putJson('/api/profile/password', $corpo)->assertTooManyRequests();
    }
}
