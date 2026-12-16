<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AuthMensagensTraduziveisTest extends TestCase
{
    use CriaUsuariosComPapel;
    use RefreshDatabase;

    public function test_senha_errada_devolve_chave_de_credenciais_invalidas(): void
    {
        $this->usuarioComPapel('advogado', ['email' => 'ana@example.com', 'password' => bcrypt('Senha@123')]);

        $this->postJson('/api/auth/login', ['identifier' => 'ana@example.com', 'password' => 'errada123'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'auth.login.invalidCredentials')
            ->assertJsonPath('errors.login.0', 'auth.login.invalidCredentials');
    }

    public function test_email_inexistente_devolve_a_mesma_chave(): void
    {
        $this->postJson('/api/auth/login', ['identifier' => 'ninguem@example.com', 'password' => 'qualquer123'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.invalidCredentials');
    }

    public function test_logout_e_refresh_devolvem_chaves(): void
    {
        $user = $this->usuarioComPapel('advogado');
        $token = $user->createToken('api-token')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/refresh', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('message', 'auth.refresh.success');

        $outro = $user->createToken('api-token')->plainTextToken;
        $this->withToken($outro)->postJson('/api/auth/logout', ['token' => $outro])
            ->assertOk()
            ->assertJsonPath('message', 'auth.logout.success');
    }

    public function test_rota_protegida_sem_token_devolve_chave_de_nao_autenticado(): void
    {
        $this->getJson('/api/profile')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'auth.unauthenticated');
    }

    public function test_excesso_de_tentativas_de_login_devolve_chave(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['identifier' => 'ninguem@example.com', 'password' => 'qualquer123'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', ['identifier' => 'ninguem@example.com', 'password' => 'qualquer123'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'auth.throttled');
    }

    public function test_excesso_no_esqueci_a_senha_devolve_chave(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/forgot-password', ['email' => 'ninguem@example.com'])->assertOk();
        }

        $this->postJson('/api/auth/forgot-password', ['email' => 'ninguem@example.com'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'auth.throttled');
    }
}
