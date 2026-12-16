<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ProfileColors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class UserCrudTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Pessoa Funcionária',
            'email' => 'pessoa.funcionaria@example.test',
            'cpf' => '111.444.777-35',
            'role' => 'funcionario',
            'cor_perfil' => ProfileColors::OPTIONS[2],
        ], $extra);
    }

    public function test_sem_autenticacao_recebe_401(): void
    {
        $this->getJson('/api/users')->assertUnauthorized();
    }

    public function test_so_admin_acessa_a_gestao_de_usuarios(): void
    {
        $alvo = $this->usuarioComPapel('funcionario');

        foreach (['advogado', 'funcionario', null] as $papel) {
            $this->entrarComo($papel);

            $this->getJson('/api/users')->assertForbidden();
            $this->getJson("/api/users/{$alvo->id}")->assertForbidden();
            $this->postJson('/api/users', $this->payload())->assertForbidden();
            $this->putJson("/api/users/{$alvo->id}", ['name' => 'X'])->assertForbidden();
            $this->deleteJson("/api/users/{$alvo->id}")->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'pessoa.funcionaria@example.test']);
        $this->assertDatabaseHas('users', ['id' => $alvo->id]);
    }

    public function test_admin_cria_consulta_lista_e_edita_usuario(): void
    {
        Notification::fake();
        $this->entrarComo('admin', ['cor_perfil' => ProfileColors::OPTIONS[0]]);

        $id = $this->postJson('/api/users', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.email', 'pessoa.funcionaria@example.test')
            ->json('data.id');

        $this->getJson("/api/users/{$id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Pessoa Funcionária');

        $ids = collect($this->getJson('/api/users')->assertOk()->json('data'))->pluck('id');
        $this->assertContains($id, $ids->all());

        $this->putJson("/api/users/{$id}", ['name' => 'Nome Corrigido'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nome Corrigido');

        $this->assertTrue(User::findOrFail($id)->hasRole('funcionario'));
    }

    public function test_email_e_cpf_duplicados_sao_recusados(): void
    {
        Notification::fake();
        $this->entrarComo('admin', ['cor_perfil' => ProfileColors::OPTIONS[0]]);
        $existente = $this->usuarioComPapel('funcionario', ['cpf' => '11144477735']);

        $this->postJson('/api/users', $this->payload(['email' => $existente->email]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'cpf']);
    }

    public function test_papel_invalido_e_recusado(): void
    {
        $this->entrarComo('admin', ['cor_perfil' => ProfileColors::OPTIONS[0]]);

        $this->postJson('/api/users', $this->payload(['role' => 'estagiario']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    public function test_admin_exclui_outro_usuario(): void
    {
        $this->entrarComo('admin');
        $alvo = $this->usuarioComPapel('advogado');

        $this->deleteJson("/api/users/{$alvo->id}")->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $alvo->id]);
    }

    public function test_admin_pode_excluir_outro_admin_quando_ha_mais_de_um(): void
    {
        $this->entrarComo('admin');
        $outroAdmin = $this->usuarioComPapel('admin');

        $this->deleteJson("/api/users/{$outroAdmin->id}")->assertOk();
    }

    public function test_usuario_inexistente_retorna_404(): void
    {
        $this->entrarComo('admin');

        $this->getJson('/api/users/01a00000-0000-7000-8000-000000000000')->assertNotFound();
        $this->deleteJson('/api/users/01a00000-0000-7000-8000-000000000000')->assertNotFound();
    }
}
