<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class EscaladaDePermissoesTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private const PROPRIAS = 'validation.permissions.self';

    private const ALEM = 'validation.permissions.beyondOwn';

    private function gerente(): User
    {
        $gerente = $this->usuarioComPapel('funcionario');
        $gerente->givePermissionTo('permissoes.gerenciar');
        $this->actingAs($gerente, 'sanctum');

        return $gerente;
    }

    public function test_gerente_nao_altera_as_proprias_permissoes(): void
    {
        $url = "/api/access-control/users/{$this->gerente()->id}/permissions";

        $this->postJson($url, ['permission' => 'casos.excluir'])->assertUnprocessable()->assertJsonValidationErrors(['permission' => self::PROPRIAS]);
        $this->putJson($url, ['permissions' => ['permissoes.gerenciar', 'clientes.excluir']])->assertUnprocessable()->assertJsonValidationErrors(['permissions' => self::PROPRIAS]);
    }

    public function test_gerente_nao_altera_o_proprio_papel(): void
    {
        $gerente = $this->gerente();

        $this->postJson('/api/access-control/roles/funcionario/permissions', ['permission' => 'casos.excluir'])->assertUnprocessable()->assertJsonValidationErrors(['permission' => self::PROPRIAS]);
        $this->putJson('/api/access-control/roles/funcionario/permissions', ['permissions' => ['usuarios.criar']])->assertUnprocessable();
        $this->assertFalse($gerente->fresh()->can('casos.excluir'));
    }

    public function test_gerente_nao_concede_a_outros_o_que_nao_tem(): void
    {
        $this->gerente();
        $colega = $this->usuarioComPapel('advogado');

        $this->postJson("/api/access-control/users/{$colega->id}/permissions", ['permission' => 'clientes.excluir'])->assertUnprocessable()->assertJsonValidationErrors(['permission' => self::ALEM]);
        $this->postJson('/api/access-control/roles/advogado/permissions', ['permission' => 'usuarios.criar'])->assertUnprocessable()->assertJsonValidationErrors(['permission' => self::ALEM]);
    }

    public function test_gerente_concede_o_que_tem(): void
    {
        $this->gerente();
        $colega = $this->usuarioComPapel(null);

        $this->postJson("/api/access-control/users/{$colega->id}/permissions", ['permission' => 'clientes.visualizar'])->assertOk();
        $this->assertTrue($colega->fresh()->hasDirectPermission('clientes.visualizar'));
    }

    public function test_admin_continua_concedendo_tudo(): void
    {
        $this->entrarComo('admin');
        $colega = $this->usuarioComPapel('funcionario');

        $this->postJson("/api/access-control/users/{$colega->id}/permissions", ['permission' => 'permissoes.gerenciar'])->assertOk();
    }
}
