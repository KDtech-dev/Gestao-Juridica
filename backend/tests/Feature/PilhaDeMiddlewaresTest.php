<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PilhaDeMiddlewaresTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->app->maintenanceMode()->deactivate();

        parent::tearDown();
    }

    public function test_modo_de_manutencao_bloqueia_a_api(): void
    {
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->getJson('/api/categorias')->assertOk();

        $this->app->maintenanceMode()->activate(['retry' => 60]);

        $this->getJson('/api/categorias')->assertServiceUnavailable()->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_pilha_padrao_esta_ativa(): void
    {
        foreach ([ValidatePostSize::class, TrimStrings::class, ConvertEmptyStringsToNull::class] as $classe) {
            $this->assertTrue($this->app->make(Kernel::class)->hasMiddleware($classe), $classe);
        }
    }

    public function test_senha_com_espacos_nas_pontas_e_preservada(): void
    {
        $user = User::factory()->create(['password' => Hash::make('atual123')]);

        $this->actingAs($user, 'sanctum')->putJson('/api/profile/password', [
            'current_password' => 'atual123', 'new_password' => ' nova1234 ', 'new_password_confirmation' => ' nova1234 ',
        ])->assertOk();

        $this->assertTrue(Hash::check(' nova1234 ', $user->fresh()->password));
    }
}
