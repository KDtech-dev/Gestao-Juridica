<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SessaoPorCookieTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '11144477735';

    private function usuario(): User
    {
        return User::factory()->create(['cpf' => self::CPF, 'password' => Hash::make('senha-correta1')]);
    }

    private function entrar(array $extra = []): TestResponse
    {
        return $this->postJson('/api/auth/login', ['identifier' => self::CPF, 'password' => 'senha-correta1'] + $extra);
    }

    private function comSessao(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withCredentials()->withUnencryptedCookie('gj_sessao', $token);
    }

    public function test_login_por_cookie_nao_expoe_o_token_no_corpo(): void
    {
        $this->usuario();
        $resposta = $this->entrar(['sessao' => 'cookie', 'lembrar' => true])->assertOk();

        $this->assertNull($resposta->json('data.token'));
        $cookie = $resposta->getCookie('gj_sessao', false);
        $this->assertStringNotContainsString($cookie->getValue(), $resposta->getContent());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertGreaterThan(now()->addDays(6)->getTimestamp(), $cookie->getExpiresTime());

        $this->comSessao($cookie->getValue())->getJson('/api/profile')->assertOk();
    }

    public function test_cookie_e_seguro_em_https(): void
    {
        $this->usuario();
        $cookie = $this->postJson('https://localhost/api/auth/login', ['identifier' => self::CPF, 'password' => 'senha-correta1', 'sessao' => 'cookie'])
            ->getCookie('gj_sessao', false);

        $this->assertTrue($cookie->isSecure());
    }

    public function test_sem_lembrar_a_sessao_dura_doze_horas(): void
    {
        $this->usuario();
        $cookie = $this->entrar(['sessao' => 'cookie', 'lembrar' => false])->getCookie('gj_sessao', false);
        $this->assertSame(0, $cookie->getExpiresTime());

        $this->travel(11)->hours();
        $this->comSessao($cookie->getValue())->getJson('/api/profile')->assertOk();
        $this->travel(2)->hours();
        $this->comSessao($cookie->getValue())->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_sair_encerra_a_sessao_no_servidor_e_registra(): void
    {
        $user = $this->usuario();
        $token = $this->entrar(['sessao' => 'cookie'])->getCookie('gj_sessao', false)->getValue();

        $resposta = $this->comSessao($token)->postJson('/api/auth/logout', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertSame('', (string) $resposta->getCookie('gj_sessao', false)->getValue());
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('activity_logs', ['event' => 'signed_out', 'actor_id' => $user->id]);
        $this->comSessao($token)->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_gravacao_por_cookie_exige_o_cabecalho_proprio(): void
    {
        $user = $this->usuario();
        $token = $this->entrar(['sessao' => 'cookie'])->getCookie('gj_sessao', false)->getValue();

        $this->comSessao($token)->postJson('/api/auth/logout')->assertForbidden()->assertJsonPath('message', 'auth.csrf');
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_renovar_por_cookie_troca_o_cookie_e_mantem_a_validade(): void
    {
        $user = $this->usuario();
        $token = $this->entrar(['sessao' => 'cookie'])->getCookie('gj_sessao', false)->getValue();
        $validade = $user->tokens()->first()->expires_at;

        $resposta = $this->comSessao($token)->postJson('/api/auth/refresh', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertNull($resposta->json('data.token'));
        $this->assertNotSame($token, $resposta->getCookie('gj_sessao', false)->getValue());
        $this->assertTrue($validade->equalTo($user->tokens()->first()->expires_at));
    }

    public function test_api_por_bearer_continua_igual(): void
    {
        $this->usuario();
        $token = $this->entrar()->assertOk()->json('data.token');

        $this->assertNotEmpty($token);
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
    }
}
