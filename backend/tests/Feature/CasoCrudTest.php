<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\Categoria;
use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class CasoCrudTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function caso(array $atributos = []): Caso
    {
        return Caso::factory()->create(array_merge([
            'numero_processo' => null,
            'data_abertura' => '2026-01-10',
            'data_encerramento' => null,
            'advogado_id' => null,
            'status' => 'aberto',
        ], $atributos));
    }

    public function test_sem_autenticacao_recebe_401(): void
    {
        $this->getJson('/api/casos')->assertUnauthorized();
    }

    public function test_usuario_sem_papel_nao_acessa_casos(): void
    {
        $caso = $this->caso();
        $this->entrarComo(null);

        $this->getJson('/api/casos')->assertForbidden();
        $this->getJson("/api/casos/{$caso->id}")->assertForbidden();
        $this->postJson('/api/casos', ['titulo' => 'X', 'data_abertura' => '2026-01-01'])->assertForbidden();
    }

    public function test_funcionario_cria_caso_com_clientes_e_categorias(): void
    {
        $advogado = $this->usuarioComPapel('advogado');
        $this->entrarComo('funcionario');
        $autor = Cliente::factory()->create();
        $reu = Cliente::factory()->create();
        $categoria = Categoria::factory()->create();

        $response = $this->postJson('/api/casos', [
            'titulo' => 'Ação de cobrança',
            'numero_processo' => '0001234-56.2026.8.13.0001',
            'data_abertura' => '2026-02-01',
            'advogado_id' => $advogado->id,
            'categorias' => [$categoria->id],
            'clientes' => [
                ['id' => $autor->id, 'papel' => 'autor'],
                ['id' => $reu->id, 'papel' => 'réu'],
            ],
        ])->assertCreated()
            ->assertJsonPath('titulo', 'Ação de cobrança')
            ->assertJsonPath('numero_processo', '00012345620268130001')
            ->assertJsonPath('advogado.id', $advogado->id)
            ->assertJsonPath('categorias.0.id', $categoria->id)
            ->assertJsonCount(2, 'clientes');

        $this->assertDatabaseHas('caso_cliente', [
            'caso_id' => $response->json('id'),
            'cliente_id' => $reu->id,
            'papel' => 'réu',
        ]);
    }

    public function test_lista_filtra_por_busca_e_status(): void
    {
        $this->entrarComo('advogado');
        $this->caso(['titulo' => 'Divórcio consensual', 'status' => 'aberto']);
        $this->caso(['titulo' => 'Inventário', 'status' => 'encerrado']);

        $this->getJson('/api/casos?search=Divórcio')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.titulo', 'Divórcio consensual');

        $this->getJson('/api/casos?status=encerrado')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.titulo', 'Inventário');
    }

    public function test_campos_obrigatorios_e_datas_sao_validados(): void
    {
        $this->entrarComo('advogado');

        $this->postJson('/api/casos', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['titulo', 'data_abertura']);

        $this->postJson('/api/casos', [
            'titulo' => 'Datas invertidas',
            'data_abertura' => '2026-03-10',
            'data_encerramento' => '2026-03-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['data_encerramento']);

        $this->postJson('/api/casos', [
            'titulo' => 'Status inválido',
            'data_abertura' => '2026-03-10',
            'status' => 'perdido',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->assertDatabaseCount('casos', 0);
    }

    public function test_numero_de_processo_duplicado_e_recusado(): void
    {
        $this->entrarComo('advogado');
        $this->caso(['numero_processo' => '00012345620268130001']);

        $this->postJson('/api/casos', [
            'titulo' => 'Duplicado',
            'numero_processo' => '0001234-56.2026.8.13.0001',
            'data_abertura' => '2026-02-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_processo']);
    }

    public function test_cliente_inexistente_no_caso_e_recusado(): void
    {
        $this->entrarComo('advogado');

        $this->postJson('/api/casos', [
            'titulo' => 'Cliente fantasma',
            'data_abertura' => '2026-02-01',
            'clientes' => [['id' => '01a00000-0000-7000-8000-000000000000']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['clientes.0.id']);
    }

    public function test_advogado_edita_caso(): void
    {
        $caso = $this->caso();
        $this->entrarComo('advogado');

        $this->putJson("/api/casos/{$caso->id}", [
            'titulo' => 'Título revisto',
            'status' => 'em_andamento',
        ])->assertOk()
            ->assertJsonPath('titulo', 'Título revisto')
            ->assertJsonPath('status', 'em_andamento');
    }

    public function test_substitui_e_desvincula_clientes_do_caso(): void
    {
        $caso = $this->caso();
        $antigo = Cliente::factory()->create();
        $novo = Cliente::factory()->create();
        $caso->clientes()->attach($antigo->id, ['papel' => 'autor']);
        $this->entrarComo('funcionario');

        $this->putJson("/api/casos/{$caso->id}/clientes", [
            'clientes' => [['id' => $novo->id, 'papel' => 'testemunha']],
        ])->assertOk()
            ->assertJsonCount(1, 'clientes')
            ->assertJsonPath('clientes.0.id', $novo->id)
            ->assertJsonPath('clientes.0.papel', 'testemunha');

        $this->deleteJson("/api/casos/{$caso->id}/clientes/{$novo->id}")->assertOk();

        $this->assertDatabaseMissing('caso_cliente', ['caso_id' => $caso->id]);
    }

    public function test_advogado_e_funcionario_nao_excluem_caso(): void
    {
        $caso = $this->caso();

        foreach (['advogado', 'funcionario'] as $papel) {
            $this->entrarComo($papel);
            $this->deleteJson("/api/casos/{$caso->id}")->assertForbidden();
        }

        $this->assertNotSoftDeleted('casos', ['id' => $caso->id]);
    }

    public function test_admin_exclui_caso(): void
    {
        $caso = $this->caso();
        $this->entrarComo('admin');

        $this->deleteJson("/api/casos/{$caso->id}")->assertOk();

        $this->assertSoftDeleted('casos', ['id' => $caso->id]);
        $this->getJson("/api/casos/{$caso->id}")->assertNotFound();
    }

    public function test_caso_inexistente_retorna_404(): void
    {
        $this->entrarComo('advogado');

        $this->getJson('/api/casos/01a00000-0000-7000-8000-000000000000')->assertNotFound();
        $this->putJson('/api/casos/01a00000-0000-7000-8000-000000000000', ['titulo' => 'X'])->assertNotFound();
    }
}
