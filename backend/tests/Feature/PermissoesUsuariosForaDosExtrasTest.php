<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ProfileColors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class PermissoesUsuariosForaDosExtrasTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private const MENSAGEM = 'validation.permissions.notExtra';

    public function test_catalogo_marca_usuarios_como_fora_dos_extras(): void
    {
        $this->entrarComo('admin');

        $catalogo = collect($this->getJson('/api/access-control/permissions')->assertOk()->json('data'))
            ->mapWithKeys(fn (array $item) => [$item['name'] => $item['extra_allowed']]);

        foreach (['usuarios.visualizar', 'usuarios.criar', 'usuarios.editar', 'usuarios.excluir'] as $nome) {
            $this->assertFalse($catalogo[$nome], $nome);
        }
        $this->assertTrue($catalogo['clientes.excluir']);
        $this->assertTrue($catalogo['permissoes.gerenciar']);
    }

    public function test_post_de_usuarios_como_extra_e_recusado(): void
    {
        $this->entrarComo('admin');
        $funcionario = $this->usuarioComPapel('funcionario');

        $this->postJson("/api/access-control/users/{$funcionario->id}/permissions", ['permission' => 'usuarios.visualizar'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permission' => self::MENSAGEM]);

        $this->assertFalse($funcionario->fresh()->hasDirectPermission('usuarios.visualizar'));
    }

    public function test_sync_com_usuarios_como_extra_e_recusado_sem_alterar_nada(): void
    {
        $this->entrarComo('admin');
        $advogado = $this->usuarioComPapel('advogado');
        $advogado->givePermissionTo('clientes.excluir');

        $this->putJson("/api/access-control/users/{$advogado->id}/permissions", ['permissions' => ['casos.excluir', 'usuarios.criar']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions' => self::MENSAGEM]);

        $this->assertSame(['clientes.excluir'], $advogado->fresh()->getDirectPermissions()->pluck('name')->all());
    }

    public function test_criar_usuario_com_usuarios_como_extra_e_recusado(): void
    {
        Notification::fake();
        $this->entrarComo('admin');

        $this->postJson('/api/users', [
            'name' => 'Pessoa Funcionária',
            'email' => 'pessoa.funcionaria@example.test',
            'cpf' => '111.444.777-35',
            'role' => 'funcionario',
            'cor_perfil' => ProfileColors::OPTIONS[2],
            'permissions' => ['usuarios.editar'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions' => self::MENSAGEM]);

        $this->assertFalse(User::query()->where('email', 'pessoa.funcionaria@example.test')->exists());
    }

    public function test_editar_usuario_com_usuarios_como_extra_e_recusado(): void
    {
        $this->entrarComo('admin');
        $funcionario = $this->usuarioComPapel('funcionario');

        $this->putJson("/api/users/{$funcionario->id}", ['permissions' => ['usuarios.excluir']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions' => self::MENSAGEM]);

        $this->assertSame([], $funcionario->fresh()->getDirectPermissions()->pluck('name')->all());
    }

    public function test_admin_que_ja_tem_usuarios_pelo_papel_nao_recebe_erro(): void
    {
        $this->entrarComo('admin');
        $outroAdmin = $this->usuarioComPapel('admin');

        $this->putJson("/api/access-control/users/{$outroAdmin->id}/permissions", ['permissions' => ['usuarios.visualizar']])
            ->assertOk()
            ->assertJsonPath('data.permissions', []);
    }
}
