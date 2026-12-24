<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\Caso;
use App\Models\Compromisso;
use App\Models\User;
use App\Policies\CompromissoPolicy;
use App\Services\ResponseService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContratoDeRespostaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Sanctum::actingAs(User::factory()->comPapel(RoleEnum::ADMIN)->create());
    }

    public function test_listagens_respondem_com_o_mesmo_envelope(): void
    {
        foreach (['casos', 'clientes', 'users', 'compromissos', 'publicacoes', 'comunicacoes-djen', 'notificacoes', 'activity-logs', 'profile', 'djen-sync-runs/resumo', 'casos/responsaveis'] as $rota) {
            $corpo = $this->getJson("/api/{$rota}")->assertOk()->json();

            foreach (['success', 'message', 'data', 'meta'] as $chave) {
                $this->assertArrayHasKey($chave, $corpo, $rota);
            }
            $this->assertTrue($corpo['success'], $rota);
        }
    }

    public function test_erros_respondem_com_o_mesmo_envelope(): void
    {
        $semNumero = Caso::factory()->create(['numero_processo' => null]);
        $inexistente = '01a00000-0000-7000-8000-000000000000';

        $respostas = [
            [$this->postJson("/api/casos/{$semNumero->id}/sincronizar-djen"), 422],
            [$this->getJson("/api/casos/{$inexistente}"), 404],
            [$this->postJson('/api/casos', []), 422],
        ];

        foreach ($respostas as [$resposta, $status]) {
            $corpo = $resposta->assertStatus($status)->json();
            $this->assertFalse($corpo['success']);
            $this->assertSame($status, $corpo['code']);
            $this->assertIsString($corpo['message']);
            $this->assertNull($corpo['data']);
            $this->assertNull($corpo['meta']);
        }
    }

    public function test_controllers_nao_usam_outro_montador_de_resposta(): void
    {
        $this->assertFalse(class_exists('App\\Builders\\ResponseBuilder'));
        $this->assertSame(
            ['success' => true, 'message' => null, 'data' => [], 'meta' => null],
            ResponseService::success([])->getData(true),
        );
    }

    public function test_politica_de_compromisso_continua_ativa(): void
    {
        $this->assertInstanceOf(CompromissoPolicy::class, Gate::getPolicyFor(Compromisso::class));
    }

    public function test_canal_do_usuario_aceita_so_o_proprio_dono(): void
    {
        $dono = User::factory()->create(['id' => '7a000000-0000-4000-8000-000000000001']);
        $outro = User::factory()->create(['id' => '7b000000-0000-4000-8000-000000000002']);
        $canal = Broadcast::driver()->getChannels()->get('App.Models.User.{id}');

        $this->assertTrue($canal($dono, $dono->id));
        $this->assertFalse($canal($outro, $dono->id));
    }
}
