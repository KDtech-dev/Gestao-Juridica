<?php

namespace Tests\Feature;

use App\Models\UserEmailToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class UserSenhaEdicaoGeralTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_edicao_geral_recusa_senha_e_nao_derruba_sessoes(): void
    {
        $this->entrarComo('admin');
        $alvo = $this->usuarioComPapel('funcionario', ['password' => Hash::make('senha-antiga1')]);
        $alvo->createToken('celular');

        $this->putJson("/api/users/{$alvo->id}", [
            'name' => 'Nome Novo',
            'password' => 'senha-nova1',
            'password_confirmation' => 'senha-nova1',
        ])->assertUnprocessable()->assertJsonPath('errors.password.0', 'validation.password.prohibited');

        $alvo->refresh();
        $this->assertTrue(Hash::check('senha-antiga1', $alvo->password));
        $this->assertNotSame('Nome Novo', $alvo->name);
        $this->assertSame(1, $alvo->tokens()->count());
    }

    public function test_sessoes_so_caem_no_fluxo_dedicado_de_senha(): void
    {
        Notification::fake();
        $this->entrarComo('admin', ['password' => Hash::make('senha-admin1')]);
        $alvo = $this->usuarioComPapel('funcionario', ['password' => Hash::make('senha-antiga1')]);
        $alvo->createToken('celular');

        $this->putJson("/api/users/{$alvo->id}", ['name' => 'Nome Novo'])->assertOk();
        $this->assertSame(1, $alvo->tokens()->count());

        $this->putJson("/api/users/{$alvo->id}/reset-password", [
            'admin_password' => 'senha-admin1',
            'new_password' => 'senha-nova1',
            'new_password_confirmation' => 'senha-nova1',
        ])->assertOk();

        $this->assertTrue(Hash::check('senha-nova1', $alvo->fresh()->password));
        $this->assertSame(0, $alvo->tokens()->count());
    }

    public function test_aceitar_convite_grava_a_senha_e_derruba_sessoes_antigas(): void
    {
        $convidado = $this->usuarioComPapel('funcionario', ['email_verified_at' => null]);
        $convidado->createToken('sessao-antiga');
        $convidado->emailTokens()->create([
            'tipo' => UserEmailToken::CONVITE,
            'email' => $convidado->email,
            'token_hash' => hash('sha256', 'token-convite'),
            'expires_at' => now()->addDay(),
        ]);

        $this->postJson('/api/auth/definir-senha', [
            'token' => 'token-convite',
            'password' => 'senha-nova1',
            'password_confirmation' => 'senha-nova1',
        ])->assertOk();

        $this->assertTrue(Hash::check('senha-nova1', $convidado->fresh()->password));
        $this->assertSame(0, $convidado->tokens()->count());
    }
}
