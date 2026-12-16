<?php

namespace Tests\Feature;

use App\Enums\PermissionEnum;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AdminPermissoesTravadasTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private const MENSAGEM = 'validation.permissions.adminLocked';

    private function papelAdmin(): Role
    {
        return Role::query()->where('guard_name', 'api')->where('name', 'admin')->firstOrFail();
    }

    private function permissoesDoAdmin(): array
    {
        return $this->papelAdmin()->fresh()->permissions->pluck('name')->sort()->values()->all();
    }

    private function todas(): array
    {
        return array_map(static fn (PermissionEnum $permissao): string => $permissao->value, PermissionEnum::cases());
    }

    private function todasMenos(string $removida): array
    {
        return array_values(array_filter($this->todas(), static fn (string $nome): bool => $nome !== $removida));
    }

    public function test_sync_sem_gerenciar_permissoes_e_recusado_sem_alterar_nada(): void
    {
        $this->entrarComo('admin');
        $antes = $this->permissoesDoAdmin();

        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => $this->todasMenos('permissoes.gerenciar')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions' => self::MENSAGEM]);

        $this->assertSame($antes, $this->permissoesDoAdmin());
    }

    public function test_sync_sem_qualquer_outra_permissao_tambem_e_recusado(): void
    {
        $this->entrarComo('admin');
        $antes = $this->permissoesDoAdmin();

        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => $this->todasMenos('clientes.excluir')])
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

        $this->assertCount(count(PermissionEnum::cases()), $this->permissoesDoAdmin());
    }

    public function test_sync_com_todas_as_permissoes_e_aceito(): void
    {
        $this->entrarComo('admin');

        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => $this->todas()])
            ->assertOk();

        $this->assertCount(count(PermissionEnum::cases()), $this->permissoesDoAdmin());
    }

    public function test_remover_qualquer_permissao_do_admin_e_recusado(): void
    {
        $this->entrarComo('admin');
        $antes = $this->permissoesDoAdmin();

        foreach (['permissoes.gerenciar', 'clientes.excluir', 'usuarios.visualizar'] as $permissao) {
            $this->deleteJson("/api/access-control/roles/admin/permissions/{$permissao}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['permission' => self::MENSAGEM]);
        }

        $this->assertSame($antes, $this->permissoesDoAdmin());
    }

    public function test_quem_gerencia_sem_ser_admin_tambem_nao_remove_do_admin(): void
    {
        $advogado = $this->usuarioComPapel('advogado');
        $advogado->givePermissionTo(PermissionEnum::PermissoesGerenciar->value);
        $this->actingAs($advogado, 'sanctum');

        $this->deleteJson('/api/access-control/roles/admin/permissions/clientes.visualizar')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permission' => self::MENSAGEM]);

        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions']);

        $this->assertCount(count(PermissionEnum::cases()), $this->permissoesDoAdmin());
    }

    public function test_admin_continua_gerenciando_depois_da_tentativa(): void
    {
        $this->entrarComo('admin');

        $this->deleteJson('/api/access-control/roles/admin/permissions/permissoes.gerenciar')->assertUnprocessable();
        $this->putJson('/api/access-control/roles/admin/permissions', ['permissions' => ['clientes.visualizar']])->assertUnprocessable();

        $this->getJson('/api/access-control/permissions')->assertOk();
    }

    public function test_outros_papeis_seguem_editaveis(): void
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
