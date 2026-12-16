<?php

namespace Tests\Feature;

use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ClienteCrudTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Maria Cliente',
            'cpf_cnpj' => '529.982.247-25',
            'email' => 'maria.cliente@example.test',
            'telefone' => '38999990000',
            'data_nascimento' => '1990-05-10',
        ], $extra);
    }

    public function test_sem_autenticacao_recebe_401(): void
    {
        $this->getJson('/api/clientes')->assertUnauthorized();
    }

    public function test_usuario_sem_papel_nao_lista_clientes(): void
    {
        $this->entrarComo(null);

        $this->getJson('/api/clientes')->assertForbidden();
    }

    public function test_advogado_cria_consulta_lista_e_edita_cliente(): void
    {
        $this->entrarComo('advogado');

        $id = $this->postJson('/api/clientes', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Maria Cliente')
            ->assertJsonPath('data.cpf_cnpj', '52998224725')
            ->json('data.id');

        $this->getJson("/api/clientes/{$id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'maria.cliente@example.test');

        $this->getJson('/api/clientes?search=Maria')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id);

        $this->putJson("/api/clientes/{$id}", ['name' => 'Maria Atualizada'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Maria Atualizada');

        $this->assertDatabaseHas('clientes', ['id' => $id, 'name' => 'Maria Atualizada']);
    }

    public function test_funcionario_tambem_cria_cliente_com_cnpj(): void
    {
        $this->entrarComo('funcionario');

        $this->postJson('/api/clientes', $this->payload([
            'cpf_cnpj' => '11.222.333/0001-81',
            'data_nascimento' => null,
        ]))->assertCreated()->assertJsonPath('data.cpf_cnpj', '11222333000181');
    }

    public function test_campos_obrigatorios_sao_validados(): void
    {
        $this->entrarComo('advogado');

        $this->postJson('/api/clientes', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'cpf_cnpj', 'email']);

        $this->assertDatabaseCount('clientes', 0);
    }

    public function test_documento_e_email_duplicados_sao_recusados(): void
    {
        $this->entrarComo('advogado');
        $this->postJson('/api/clientes', $this->payload())->assertCreated();

        $this->postJson('/api/clientes', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cpf_cnpj', 'email']);

        $this->assertDatabaseCount('clientes', 1);
    }

    public function test_data_de_nascimento_futura_e_recusada(): void
    {
        $this->entrarComo('advogado');

        $this->postJson('/api/clientes', $this->payload([
            'data_nascimento' => now()->addDay()->toDateString(),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['data_nascimento']);
    }

    public function test_advogado_e_funcionario_nao_excluem_cliente(): void
    {
        $cliente = Cliente::factory()->create();

        foreach (['advogado', 'funcionario'] as $papel) {
            $this->entrarComo($papel);

            $this->deleteJson("/api/clientes/{$cliente->id}")->assertForbidden();
        }

        $this->assertNotSoftDeleted('clientes', ['id' => $cliente->id]);
    }

    public function test_admin_exclui_cliente(): void
    {
        $cliente = Cliente::factory()->create();
        $this->entrarComo('admin');

        $this->deleteJson("/api/clientes/{$cliente->id}")->assertOk();

        $this->assertSoftDeleted('clientes', ['id' => $cliente->id]);
        $this->getJson("/api/clientes/{$cliente->id}")->assertNotFound();
    }

    public function test_cliente_inexistente_retorna_404(): void
    {
        $this->entrarComo('advogado');

        $this->getJson('/api/clientes/01a00000-0000-7000-8000-000000000000')->assertNotFound();
        $this->putJson('/api/clientes/01a00000-0000-7000-8000-000000000000', ['name' => 'X'])->assertNotFound();
    }

    public function test_por_pagina_fora_do_limite_e_recusado(): void
    {
        $this->entrarComo('advogado');

        $this->getJson('/api/clientes?per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }
}
