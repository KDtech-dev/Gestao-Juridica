<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class PermissaoExtraDoPapelTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    public function test_post_de_permissao_que_o_papel_ja_concede_nao_vira_extra(): void
    {
        $this->entrarComo('admin');
        $funcionario = $this->usuarioComPapel('funcionario');

        $this->postJson("/api/access-control/users/{$funcionario->id}/permissions", ['permission' => 'clientes.visualizar'])
            ->assertOk()
            ->assertJsonPath('data.permissions', []);

        $this->assertSame([], $funcionario->fresh()->getDirectPermissions()->pluck('name')->all());
        $this->assertTrue($funcionario->fresh()->hasPermissionTo('clientes.visualizar'));
    }

    public function test_post_de_permissao_fora_do_papel_vira_extra(): void
    {
        $this->entrarComo('admin');
        $funcionario = $this->usuarioComPapel('funcionario');

        $this->postJson("/api/access-control/users/{$funcionario->id}/permissions", ['permission' => 'clientes.excluir'])
            ->assertOk()
            ->assertJsonPath('data.permissions.0.name', 'clientes.excluir');

        $this->assertSame(['clientes.excluir'], $funcionario->fresh()->getDirectPermissions()->pluck('name')->all());
    }

    public function test_sync_continua_filtrando_as_permissoes_do_papel(): void
    {
        $this->entrarComo('admin');
        $advogado = $this->usuarioComPapel('advogado');

        $this->putJson("/api/access-control/users/{$advogado->id}/permissions", ['permissions' => ['casos.visualizar', 'casos.excluir']])
            ->assertOk();

        $this->assertSame(['casos.excluir'], $advogado->fresh()->getDirectPermissions()->pluck('name')->all());
    }
}
