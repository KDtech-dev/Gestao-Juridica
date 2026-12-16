<?php

namespace Tests\Feature;

use App\Enums\PermissionEnum;
use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ControleDeAcessoTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    public static function matrizDePapeis(): array
    {
        return [
            'admin vê o log de atividades' => ['admin', '/api/activity-logs', 200],
            'advogado não vê o log de atividades' => ['advogado', '/api/activity-logs', 403],
            'funcionário não vê o log de atividades' => ['funcionario', '/api/activity-logs', 403],
            'admin vê a configuração do WhatsApp' => ['admin', '/api/admin/whatsapp/settings', 200],
            'advogado não vê a configuração do WhatsApp' => ['advogado', '/api/admin/whatsapp/settings', 403],
            'funcionário não vê a configuração do WhatsApp' => ['funcionario', '/api/admin/whatsapp/settings', 403],
            'admin vê o catálogo de permissões' => ['admin', '/api/access-control/permissions', 200],
            'advogado não vê o catálogo de permissões' => ['advogado', '/api/access-control/permissions', 403],
            'funcionário não vê o catálogo de permissões' => ['funcionario', '/api/access-control/permissions', 403],
            'admin vê as comunicações DJEN' => ['admin', '/api/comunicacoes-djen', 200],
            'advogado vê as comunicações DJEN' => ['advogado', '/api/comunicacoes-djen', 200],
            'funcionário vê as comunicações DJEN' => ['funcionario', '/api/comunicacoes-djen', 200],
            'sem papel não vê as comunicações DJEN' => [null, '/api/comunicacoes-djen', 403],
            'funcionário vê os responsáveis de compromisso' => ['funcionario', '/api/compromissos/responsaveis', 200],
            'sem papel não vê os responsáveis de compromisso' => [null, '/api/compromissos/responsaveis', 403],
        ];
    }

    #[DataProvider('matrizDePapeis')]
    public function test_acesso_por_papel(?string $papel, string $uri, int $esperado): void
    {
        $this->entrarComo($papel);

        $this->getJson($uri)->assertStatus($esperado);
    }

    public function test_catalogo_traz_todas_as_permissoes_do_sistema(): void
    {
        $this->entrarComo('admin');

        $this->getJson('/api/access-control/permissions')
            ->assertOk()
            ->assertJsonCount(count(PermissionEnum::cases()), 'data');
    }

    public function test_permissao_extra_libera_e_a_revogacao_bloqueia_a_acao(): void
    {
        $admin = $this->usuarioComPapel('admin');
        $funcionario = $this->usuarioComPapel('funcionario');
        $cliente = Cliente::factory()->create();

        $this->actingAs($funcionario, 'sanctum')
            ->deleteJson("/api/clientes/{$cliente->id}")
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/access-control/users/{$funcionario->id}/permissions", ['permission' => 'clientes.excluir'])
            ->assertOk()
            ->assertJsonPath('data.permissions.0.name', 'clientes.excluir');

        $this->actingAs($funcionario->fresh(), 'sanctum')
            ->deleteJson("/api/clientes/{$cliente->id}")
            ->assertOk();

        $outro = Cliente::factory()->create();
        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/access-control/users/{$funcionario->id}/permissions/clientes.excluir")
            ->assertOk()
            ->assertJsonCount(0, 'data.permissions');

        $this->actingAs($funcionario->fresh(), 'sanctum')
            ->deleteJson("/api/clientes/{$outro->id}")
            ->assertForbidden();
    }

    public function test_revogar_permissao_do_papel_bloqueia_quem_tem_o_papel(): void
    {
        $admin = $this->usuarioComPapel('admin');
        $funcionario = $this->usuarioComPapel('funcionario');

        $this->actingAs($funcionario, 'sanctum')->getJson('/api/clientes')->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/access-control/roles/funcionario/permissions/clientes.visualizar')
            ->assertOk();

        $this->actingAs($funcionario->fresh(), 'sanctum')->getJson('/api/clientes')->assertForbidden();
    }

    public function test_quem_recebe_gerenciar_permissoes_acessa_o_controle_sem_ser_admin(): void
    {
        $advogado = $this->usuarioComPapel('advogado');
        $advogado->givePermissionTo('permissoes.gerenciar');

        $this->actingAs($advogado, 'sanctum')
            ->getJson('/api/access-control/permissions')
            ->assertOk();

        $this->actingAs($advogado, 'sanctum')->getJson('/api/users')->assertForbidden();
    }

    public function test_quem_nao_gerencia_permissoes_nao_concede_extras(): void
    {
        $advogado = $this->entrarComo('advogado');

        $this->postJson("/api/access-control/users/{$advogado->id}/permissions", ['permission' => 'clientes.excluir'])
            ->assertForbidden();

        $this->assertFalse($advogado->fresh()->hasPermissionTo('clientes.excluir'));
    }

    public function test_permissao_desconhecida_e_recusada(): void
    {
        $this->entrarComo('admin');
        $alvo = $this->usuarioComPapel('funcionario');

        $this->postJson("/api/access-control/users/{$alvo->id}/permissions", ['permission' => 'tudo.liberado'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permission']);

        $this->putJson("/api/access-control/users/{$alvo->id}/permissions", ['permissions' => ['tudo.liberado']])
            ->assertUnprocessable();

        $this->deleteJson("/api/access-control/users/{$alvo->id}/permissions/tudo.liberado")
            ->assertNotFound();
    }

    public function test_usuario_inexistente_no_controle_de_acesso_retorna_404(): void
    {
        $this->entrarComo('admin');

        $this->getJson('/api/access-control/users/01a00000-0000-7000-8000-000000000000/permissions')
            ->assertNotFound();
    }
}
