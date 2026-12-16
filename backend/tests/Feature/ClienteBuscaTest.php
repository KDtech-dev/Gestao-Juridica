<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\User;
use App\Support\ProfileColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClienteBuscaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }

        parent::setUp();

        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create(['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $admin->syncRoles(['admin']);
        $this->actingAs($admin, 'sanctum');
    }

    public function test_search_finds_clients_beyond_the_first_page(): void
    {
        $alvo = Cliente::factory()->create([
            'name' => 'Zuleica Procurada',
            'cpf_cnpj' => '52998224725',
            'created_at' => now()->subYear(),
        ]);
        Cliente::factory()->count(25)->create();

        $primeiros = collect($this->getJson('/api/clientes?per_page=20')->assertOk()->json('data'))->pluck('id');
        $this->assertNotContains($alvo->id, $primeiros);

        $this->getJson('/api/clientes?per_page=20&search=zuleica')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $alvo->id);

        $this->getJson('/api/clientes?per_page=20&search='.urlencode('529.982.247-25'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $alvo->id);
    }
}
