<?php

namespace Tests\Feature;

use App\Enums\PermissionEnum;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AdminGerenciarPermissoesTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private const MENSAGEM = 'validation.permissions.adminManageRequired';

    private function papelAdmin(): Role
    {
        return Role::query()->where('guard_name', 'api')->where('name', 'admin')->firstOrFail();
    }

    private function permissoesDoAdmin(): array
    {
        return $this->papelAdmin()->fresh()->permissions->pluck('name')->sort()->values()->all();
    }

    private function todasMenosGerenciar(): array
    {
        return array_values(array_filter(
            array_map(static fn (PermissionEnum $permissao): string => $permissao->value, PermissionEnum::cases()),
            static fn (string $nome): bool => $nome !== PermissionEnum::PermissoesGerenciar->value,
        ));
    }

    public function test_sync_sem_gerenciar_permissoes_no_admin_e_recusado_sem_alterar_nada(): void
    {
        $this->entrarComo('admin');
        $antes = $this->permissoesDoAdmin();

        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => $this->todasMenosGerenciar()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions' => self::MENSAGEM]);

        $this->assertSame($antes, $this->permissoesDoAdmin());
    }

    public function test_sync_pelo_id_do_papel_tambem_e_recusado(): void
    {
        $this->entrarComo('admin');
        $admin = $this->papelAdmin();

        $this->putJson("/api/access-control/roles/{$admin->id}/permissions", ['permissions' => ['clientes.visualizar']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions' => self::MENSAGEM]);

        $this->assertContains(PermissionEnum::PermissoesGerenciar->value, $this->permissoesDoAdmin());
    }

    public function test_remover_gerenciar_permissoes_do_admin_e_recusado(): void
    {
        $this->entrarComo('admin');
        $antes = $this->permissoesDoAdmin();

        $this->deleteJson('/api/access-control/roles/admin/permissions/permissoes.gerenciar')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permission' => self::MENSAGEM]);

        $this->assertSame($antes, $this->permissoesDoAdmin());
    }

    public function test_quem_gerencia_sem_ser_admin_tambem_nao_remove_do_admin(): void
    {
        $advogado = $this->usuarioComPapel('advogado');
        $advogado->givePermissionTo(PermissionEnum::PermissoesGerenciar->value);
        $this->actingAs($advogado, 'sanctum');

        $this->deleteJson('/api/access-control/roles/admin/permissions/permissoes.gerenciar')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permission' => self::MENSAGEM]);

        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions']);

        $this->assertContains(PermissionEnum::PermissoesGerenciar->value, $this->permissoesDoAdmin());
    }

    public function test_admin_continua_gerenciando_depois_da_tentativa(): void
    {
        $this->entrarComo('admin');

        $this->deleteJson('/api/access-control/roles/admin/permissions/permissoes.gerenciar')->assertUnprocessable();
        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => ['clientes.visualizar']])->assertUnprocessable();

        $this->getJson('/api/access-control/permissions')->assertOk();
    }

    public function test_demais_permissoes_do_admin_seguem_editaveis(): void
    {
        $this->entrarComo('admin');

        $this->deleteJson('/api/access-control/roles/admin/permissions/clientes.excluir')
            ->assertOk();
        $this->assertNotContains('clientes.excluir', $this->permissoesDoAdmin());

        $this->putJson('/api/access-control/roles/admin/permissions', [
            'permissions' => [PermissionEnum::PermissoesGerenciar->value, 'clientes.visualizar'],
        ])->assertOk();

        $this->assertSame(['clientes.visualizar', 'permissoes.gerenciar'], $this->permissoesDoAdmin());
    }

    public function test_outros_papeis_podem_perder_gerenciar_permissoes(): void
    {
        $this->entrarComo('admin');

        $this->postJson('/api/access-control/roles/funcionario/permissions', ['permission' => 'permissoes.gerenciar'])
            ->assertOk();

        $this->deleteJson('/api/access-control/roles/funcionario/permissions/permissoes.gerenciar')
            ->assertOk();

        $this->putJson('/api/access-control/roles/advogado/permissions', ['permissions' => ['clientes.visualizar']])
            ->assertOk();
    }
}
