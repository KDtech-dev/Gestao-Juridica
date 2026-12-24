<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\Cliente;
use App\Rules\Cnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class RestaurarExcluidosTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private const CLIENTE = ['name' => 'Cliente', 'cpf_cnpj' => '12.abc.345/01de-35', 'email' => 'cliente@example.test'];

    private const PROCESSO = '07108025520188020001';

    public function test_cnpj_com_letras_e_aceito_normalizado_e_encontrado(): void
    {
        $this->assertTrue(Cnpj::isValid('12.ABC.345/01DE-35'));
        $this->assertTrue(Cnpj::isValid('11.222.333/0001-81'));
        foreach (['12.ABC.345/01DE-36', '12.ABC.345/01DE-3A', '00000000000000', '12ABC34501DE3'] as $invalido) {
            $this->assertFalse(Cnpj::isValid($invalido), $invalido);
        }

        $this->entrarComo('admin');
        $this->postJson('/api/clientes', self::CLIENTE)->assertCreated()->assertJsonPath('data.cpf_cnpj', '12ABC34501DE35');
        $this->assertCount(1, $this->getJson('/api/clientes?search=12.abc.345')->assertOk()->json('data'));
        $this->postJson('/api/clientes', ['email' => 'outro@example.test'] + self::CLIENTE)
            ->assertUnprocessable()->assertJsonValidationErrors(['cpf_cnpj' => 'validation.cpf_cnpj.unique']);
    }

    public function test_cliente_excluido_e_avisado_listado_e_restaurado(): void
    {
        $this->entrarComo('admin');
        $id = $this->postJson('/api/clientes', self::CLIENTE)->json('data.id');
        $this->deleteJson("/api/clientes/{$id}")->assertOk();

        $this->postJson('/api/clientes', self::CLIENTE)->assertUnprocessable()->assertJsonValidationErrors([
            'cpf_cnpj' => 'validation.cpf_cnpj.trashed', 'email' => 'validation.email.trashed',
        ]);
        $this->assertSame([], $this->getJson('/api/clientes')->json('data'));
        $this->assertSame($id, $this->getJson('/api/clientes?excluidos=1')->assertOk()->json('data.0.id'));

        $this->postJson("/api/clientes/{$id}/restaurar")->assertOk();
        $this->assertSame($id, $this->getJson('/api/clientes')->json('data.0.id'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'restored']);
    }

    public function test_caso_excluido_e_avisado_listado_e_restaurado(): void
    {
        $this->entrarComo('admin');
        $caso = Caso::factory()->create(['numero_processo' => self::PROCESSO]);
        $this->deleteJson("/api/casos/{$caso->id}")->assertOk();

        $this->postJson('/api/casos', ['titulo' => 'Novo', 'data_abertura' => '2026-01-01', 'numero_processo' => self::PROCESSO])
            ->assertUnprocessable()->assertJsonValidationErrors(['numero_processo' => 'validation.numero_processo.trashed']);
        $this->assertSame($caso->id, $this->getJson('/api/casos?excluidos=1')->assertOk()->json('data.0.id'));

        $this->postJson("/api/casos/{$caso->id}/restaurar")->assertOk();
        $this->assertFalse($caso->fresh()->trashed());
    }

    public function test_quem_nao_pode_excluir_nao_ve_nem_restaura_excluidos(): void
    {
        $cliente = Cliente::factory()->create();
        $caso = Caso::factory()->create();
        $cliente->delete();
        $caso->delete();
        $this->entrarComo('funcionario');

        $this->getJson('/api/clientes?excluidos=1')->assertForbidden();
        $this->getJson('/api/casos?excluidos=1')->assertForbidden();
        $this->postJson("/api/clientes/{$cliente->id}/restaurar")->assertForbidden();
        $this->postJson("/api/casos/{$caso->id}/restaurar")->assertForbidden();
    }

    public function test_advogado_sem_perfil_edita_o_nome_sem_informar_oab(): void
    {
        $this->entrarComo('advogado');

        $this->putJson('/api/profile', ['name' => 'Nome novo'])->assertOk();
    }
}
