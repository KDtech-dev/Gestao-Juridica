<?php

namespace Tests\Feature;

use App\Support\ProfileColors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class UserAutoprotecaoTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    public function test_admin_nao_exclui_a_propria_conta(): void
    {
        $admin = $this->entrarComo('admin');
        $this->usuarioComPapel('admin');

        $this->deleteJson("/api/users/{$admin->id}")
            ->assertForbidden()
            ->assertJsonPath('error_code', 'self_deletion');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_nao_troca_o_proprio_papel(): void
    {
        $admin = $this->entrarComo('admin', ['cor_perfil' => ProfileColors::OPTIONS[0]]);

        $this->putJson("/api/users/{$admin->id}", ['role' => 'funcionario'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'self_role_change');

        $this->assertTrue($admin->fresh()->hasRole('admin'));
    }
}
