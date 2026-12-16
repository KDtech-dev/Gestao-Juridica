<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\Cliente;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CasoFiltroClienteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
        $usuario = User::factory()->create();
        $usuario->syncRoles(['funcionario']);
        $this->actingAs($usuario, 'sanctum');
    }

    public function test_cases_can_be_filtered_by_client(): void
    {
        $cliente = Cliente::factory()->create();
        $outro = Cliente::factory()->create();
        $doCliente = Caso::factory()->count(2)->create();
        $deOutro = Caso::factory()->create();
        foreach ($doCliente as $caso) {
            $caso->clientes()->attach($cliente->id);
        }
        $deOutro->clientes()->attach($outro->id);

        $response = $this->getJson("/api/casos?cliente_id={$cliente->id}&per_page=100")->assertOk();

        $this->assertEqualsCanonicalizing($doCliente->pluck('id')->all(), array_column($response->json('data'), 'id'));
        $this->assertSame(2, $response->json('meta.total'));
    }

    public function test_per_page_above_limit_is_rejected_and_invalid_client_id_too(): void
    {
        $this->getJson('/api/casos?per_page=999')->assertUnprocessable();
        $this->getJson('/api/casos?cliente_id=abc')->assertUnprocessable();
    }
}
