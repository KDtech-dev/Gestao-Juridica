<?php

namespace Tests\Feature;

use App\Jobs\SyncDjenRunJob;
use App\Models\ActivityLog;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\Compromisso;
use App\Models\DjenSyncRun;
use App\Models\Publicacao;
use App\Models\User;
use App\Models\UserEmailToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class UserDesativacaoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function desativado(string $papel = 'advogado', array $atributos = []): User
    {
        return $this->usuarioComPapel($papel, ['desativado_em' => now()->subDay(), ...$atributos]);
    }

    private function tokenDeEmail(User $user, string $tipo, string $token, ?string $email = null): void
    {
        $user->emailTokens()->create([
            'tipo' => $tipo,
            'email' => $email ?? $user->email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);
    }

    public function test_admin_desativa_usuario_revoga_tokens_e_registra_historico(): void
    {
        $admin = $this->entrarComo('admin');
        $alvo = $this->usuarioComPapel('advogado');
        $alvo->createToken('celular');

        $this->postJson("/api/users/{$alvo->id}/desativar")
            ->assertOk()
            ->assertJsonPath('data.id', $alvo->id)
            ->assertJsonPath('message', 'internal.users.deactivation.toast.deactivated');

        $this->assertNotNull($alvo->fresh()->desativado_em);
        $this->assertSame(0, $alvo->tokens()->count());
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'user_deactivated',
            'module' => 'users',
            'actor_id' => $admin->id,
            'subject_id' => $alvo->id,
        ]);
        $this->assertDatabaseHas('users', ['id' => $alvo->id, 'name' => $alvo->name]);
    }

    public function test_login_de_usuario_desativado_e_recusado_sem_revelar_a_senha(): void
    {
        $this->desativado('funcionario', ['email' => 'ana@example.com', 'password' => Hash::make('senha-forte1')]);

        $this->postJson('/api/auth/login', ['identifier' => 'ana@example.com', 'password' => 'senha-forte1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.inactive');

        $this->postJson('/api/auth/login', ['identifier' => 'ana@example.com', 'password' => 'senha-errada1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.invalidCredentials');
    }

    public function test_desativado_com_email_nao_confirmado_recebe_a_mensagem_de_inativo(): void
    {
        $this->desativado('funcionario', [
            'email' => 'bia@example.com',
            'password' => Hash::make('senha-forte1'),
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/auth/login', ['identifier' => 'bia@example.com', 'password' => 'senha-forte1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'auth.login.inactive');
    }

    public function test_admin_nao_desativa_a_propria_conta(): void
    {
        $admin = $this->entrarComo('admin');

        $this->postJson("/api/users/{$admin->id}/desativar")
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'self_deactivation')
            ->assertJsonPath('message', 'internal.users.deactivation.errors.self');

        $this->assertNull($admin->fresh()->desativado_em);
    }

    public function test_somente_admin_desativa_reativa_e_consulta_responsabilidades(): void
    {
        $alvo = $this->usuarioComPapel('funcionario');
        $desativado = $this->desativado('funcionario');

        foreach (['advogado', 'funcionario'] as $papel) {
            $this->entrarComo($papel);

            $this->postJson("/api/users/{$alvo->id}/desativar")->assertForbidden();
            $this->postJson("/api/users/{$desativado->id}/reativar")->assertForbidden();
            $this->getJson("/api/users/{$alvo->id}/responsabilidades")->assertForbidden();
        }

        $this->assertNull($alvo->fresh()->desativado_em);
        $this->assertNotNull($desativado->fresh()->desativado_em);
    }

    public function test_reativar_libera_o_login_e_registra_historico(): void
    {
        $admin = $this->entrarComo('admin');
        $alvo = $this->desativado('funcionario', ['email' => 'caio@example.com', 'password' => Hash::make('senha-forte1')]);

        $this->postJson("/api/users/{$alvo->id}/reativar")
            ->assertOk()
            ->assertJsonPath('data.desativado_em', null)
            ->assertJsonPath('message', 'internal.users.deactivation.toast.reactivated');

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'user_reactivated',
            'module' => 'users',
            'actor_id' => $admin->id,
            'subject_id' => $alvo->id,
        ]);

        $this->postJson('/api/auth/login', ['identifier' => 'caio@example.com', 'password' => 'senha-forte1'])
            ->assertOk();
    }

    public function test_desativar_invalida_convite_confirmacao_troca_de_email_e_redefinicao(): void
    {
        $this->entrarComo('admin');
        $convidado = $this->usuarioComPapel('funcionario', ['email_verified_at' => null]);
        $this->tokenDeEmail($convidado, UserEmailToken::CONVITE, 'token-convite');
        $aConfirmar = $this->usuarioComPapel('funcionario', ['email_verified_at' => null]);
        $this->tokenDeEmail($aConfirmar, UserEmailToken::CONFIRMACAO, 'token-confirmacao');
        $trocando = $this->usuarioComPapel('advogado', ['email_pendente' => 'novo@example.com']);
        $this->tokenDeEmail($trocando, UserEmailToken::TROCA_EMAIL, 'token-troca', 'novo@example.com');
        $redefinindo = $this->usuarioComPapel('advogado');
        $tokenRedefinicao = Password::createToken($redefinindo);

        foreach ([$convidado, $aConfirmar, $trocando, $redefinindo] as $user) {
            $this->postJson("/api/users/{$user->id}/desativar")->assertOk();
            $this->postJson("/api/users/{$user->id}/reativar")->assertOk();
        }

        $this->postJson('/api/auth/definir-senha', [
            'token' => 'token-convite',
            'password' => 'senha-nova1',
            'password_confirmation' => 'senha-nova1',
        ])->assertUnprocessable()->assertJsonPath('errors.token.0', 'auth.invite.invalidToken');

        $this->postJson('/api/auth/confirmar-email', ['token' => 'token-confirmacao'])
            ->assertUnprocessable()->assertJsonPath('errors.token.0', 'auth.invite.invalidToken');

        $this->postJson('/api/auth/confirmar-email', ['token' => 'token-troca'])
            ->assertUnprocessable()->assertJsonPath('errors.token.0', 'auth.invite.invalidToken');

        $this->postJson('/api/auth/reset-password', [
            'email' => $redefinindo->email,
            'token' => $tokenRedefinicao,
            'password' => 'senha-nova1',
            'password_confirmation' => 'senha-nova1',
        ])->assertStatus(400)->assertJsonPath('message', 'auth.resetPassword.invalidToken');

        $this->assertNull($convidado->fresh()->email_verified_at);
        $this->assertTrue($aConfirmar->fresh()->aguardaConfirmacaoDeEmail());
        $this->assertSame('novo@example.com', $trocando->fresh()->email_pendente);
        $this->assertFalse(Hash::check('senha-nova1', $redefinindo->fresh()->password));
    }

    public function test_link_emitido_antes_nao_funciona_enquanto_a_pessoa_estiver_desativada(): void
    {
        $convidado = $this->desativado('funcionario', ['email_verified_at' => null]);
        $this->tokenDeEmail($convidado, UserEmailToken::CONVITE, 'token-convite');
        $redefinindo = $this->desativado('advogado');
        $tokenRedefinicao = Password::createToken($redefinindo);

        $this->postJson('/api/auth/definir-senha', [
            'token' => 'token-convite',
            'password' => 'senha-nova1',
            'password_confirmation' => 'senha-nova1',
        ])->assertUnprocessable()->assertJsonPath('errors.token.0', 'auth.invite.invalidToken');

        $this->postJson('/api/auth/reset-password', [
            'email' => $redefinindo->email,
            'token' => $tokenRedefinicao,
            'password' => 'senha-nova1',
            'password_confirmation' => 'senha-nova1',
        ])->assertStatus(400)->assertJsonPath('message', 'auth.resetPassword.invalidToken');

        $this->assertNull($convidado->fresh()->email_verified_at);
        $this->assertFalse(Hash::check('senha-nova1', $redefinindo->fresh()->password));
    }

    public function test_esqueci_a_senha_responde_igual_e_nao_envia_email_para_desativado(): void
    {
        Notification::fake();
        $this->desativado('advogado', ['email' => 'davi@example.com']);

        $desativado = $this->postJson('/api/auth/forgot-password', ['email' => 'davi@example.com'])->assertOk();
        $inexistente = $this->postJson('/api/auth/forgot-password', ['email' => 'ninguem@example.com'])->assertOk();

        $this->assertSame($inexistente->json(), $desativado->json());
        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_reenviar_convite_e_redefinir_senha_sao_recusados_para_desativado(): void
    {
        Notification::fake();
        $this->entrarComo('admin', ['password' => Hash::make('senha-admin1')]);
        $alvo = $this->desativado('funcionario', ['email_verified_at' => null]);

        $this->postJson("/api/users/{$alvo->id}/reenviar-convite")
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'internal.users.deactivation.errors.inactive');

        $this->putJson("/api/users/{$alvo->id}/reset-password", [
            'admin_password' => 'senha-admin1',
            'new_password' => 'senha-nova1',
            'new_password_confirmation' => 'senha-nova1',
        ])->assertUnprocessable()->assertJsonPath('message', 'internal.users.deactivation.errors.inactive');

        Notification::assertNothingSent();
        $this->assertFalse(Hash::check('senha-nova1', $alvo->fresh()->password));
    }

    public function test_trocar_o_email_de_desativado_nao_envia_mensagem(): void
    {
        Notification::fake();
        $this->entrarComo('admin');
        $alvo = $this->desativado('funcionario', ['email_verified_at' => null]);

        $this->putJson("/api/users/{$alvo->id}", ['email' => 'outro@example.com'])->assertOk();

        $this->assertSame('outro@example.com', $alvo->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_lista_de_usuarios_oculta_desativados_por_padrao(): void
    {
        $this->entrarComo('admin');
        $ativo = $this->usuarioComPapel('funcionario');
        $desativado = $this->desativado('funcionario');

        $padrao = collect($this->getJson('/api/users')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($padrao->contains($ativo->id));
        $this->assertFalse($padrao->contains($desativado->id));

        $todos = collect($this->getJson('/api/users?desativados=1')->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($todos->has($ativo->id));
        $this->assertTrue($todos->has($desativado->id));
        $this->assertNull($todos[$ativo->id]['desativado_em']);
        $this->assertNotNull($todos[$desativado->id]['desativado_em']);
    }

    public function test_responsaveis_de_compromisso_lista_so_ativos_e_inclui_o_atual_quando_pedido(): void
    {
        $this->entrarComo('admin');
        $ativo = $this->usuarioComPapel('funcionario');
        $desativado = $this->desativado('funcionario');

        $padrao = collect($this->getJson('/api/compromissos/responsaveis')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($padrao->contains($ativo->id));
        $this->assertFalse($padrao->contains($desativado->id));

        $comAtual = collect($this->getJson("/api/compromissos/responsaveis?incluir={$desativado->id}")->assertOk()->json('data'))
            ->keyBy('id');
        $this->assertTrue($comAtual[$desativado->id]['desativado']);
        $this->assertSame(['id', 'name'], array_keys($comAtual[$ativo->id]));
    }

    public function test_compromisso_nao_aceita_responsavel_desativado_mas_mantem_o_atual(): void
    {
        $this->entrarComo('admin');
        $desativado = $this->desativado('funcionario');
        $outroDesativado = $this->desativado('funcionario');
        $payload = [
            'titulo' => 'Audiência',
            'data' => now()->addDays(3)->toDateString(),
            'hora' => '14:30',
            'tipo' => 'AUDIENCIA',
        ];

        $this->postJson('/api/compromissos', [...$payload, 'user_id' => $desativado->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'validation.user_id.inactive');

        $compromisso = Compromisso::factory()->create([
            'user_id' => $desativado->id,
            'data' => now()->addDays(3)->toDateString(),
        ]);

        $this->putJson("/api/compromissos/{$compromisso->id}", ['titulo' => 'Novo título', 'user_id' => $desativado->id])
            ->assertOk();
        $this->assertSame('Novo título', $compromisso->fresh()->titulo);

        $this->putJson("/api/compromissos/{$compromisso->id}", ['user_id' => $outroDesativado->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'validation.user_id.inactive');
        $this->assertSame($desativado->id, $compromisso->fresh()->user_id);
    }

    public function test_caso_nao_aceita_advogado_desativado_mas_mantem_o_atual(): void
    {
        $this->entrarComo('admin');
        $desativado = $this->desativado('advogado');
        $outroDesativado = $this->desativado('advogado');

        $this->postJson('/api/casos', [
            'titulo' => 'Caso novo',
            'data_abertura' => '2026-12-01',
            'advogado_id' => $desativado->id,
        ])->assertUnprocessable()->assertJsonPath('errors.advogado_id.0', 'validation.advogado_id.inactive');

        $caso = Caso::factory()->aberto()->create(['advogado_id' => $desativado->id]);

        $this->putJson("/api/casos/{$caso->id}", ['titulo' => 'Título novo', 'advogado_id' => $desativado->id])
            ->assertOk();
        $this->assertSame('Título novo', $caso->fresh()->titulo);

        $this->putJson("/api/casos/{$caso->id}", ['advogado_id' => $outroDesativado->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.advogado_id.0', 'validation.advogado_id.inactive');
        $this->assertSame($desativado->id, $caso->fresh()->advogado_id);
    }

    public function test_djen_nao_sincroniza_advogado_desativado(): void
    {
        Queue::fake();
        config(['services.djen.sync_enabled' => true]);
        $ativo = Advogado::create(['user_id' => $this->usuarioComPapel('advogado')->id, 'oab_numero' => '111111', 'oab_uf' => 'MG']);
        $inativo = Advogado::create(['user_id' => $this->desativado()->id, 'oab_numero' => '222222', 'oab_uf' => 'MG']);

        $this->artisan('djen:sincronizar')->assertSuccessful();

        $alvos = DjenSyncRun::query()->where('target_type', 'advogado')->pluck('target_id')->all();
        $this->assertSame([(string) $ativo->id], $alvos);
        Queue::assertPushed(SyncDjenRunJob::class, 1);

        $this->entrarComo('admin');
        $this->postJson("/api/advogados/{$inativo->id}/sincronizar-djen")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'internal.djen.errors.lawyerInactive');
        $this->assertSame(1, DjenSyncRun::query()->count());
    }

    public function test_site_publico_nao_lista_advogado_desativado(): void
    {
        $ativo = Advogado::create(['user_id' => $this->usuarioComPapel('advogado')->id, 'oab_numero' => '111111', 'oab_uf' => 'MG']);
        Advogado::create(['user_id' => $this->desativado()->id, 'oab_numero' => '222222', 'oab_uf' => 'MG']);

        $uuids = array_column($this->getJson('/api/advogados')->assertOk()->json('data'), 'uuid');

        $this->assertSame([$ativo->user_id], $uuids);
    }

    public static function dadosVinculados(): array
    {
        return [
            'compromisso' => ['compromisso'],
            'publicacao' => ['publicacao'],
            'caso' => ['caso'],
            'historico como autor' => ['historico'],
            'sincronizacao do djen' => ['djen'],
        ];
    }

    #[DataProvider('dadosVinculados')]
    public function test_exclusao_e_bloqueada_quando_ha_dados_vinculados(string $vinculo): void
    {
        $this->entrarComo('admin');
        $alvo = $this->usuarioComPapel('advogado');

        match ($vinculo) {
            'compromisso' => Compromisso::factory()->create(['user_id' => $alvo->id]),
            'publicacao' => Publicacao::factory()->create(['user_id' => $alvo->id]),
            'caso' => Caso::factory()->create(['advogado_id' => $alvo->id]),
            'historico' => ActivityLog::create([
                'actor_id' => $alvo->id,
                'actor_name' => $alvo->name,
                'module' => 'auth',
                'event' => 'signed_in',
                'subject_type' => User::class,
                'subject_id' => $alvo->id,
            ]),
            'djen' => DjenSyncRun::create([
                'target_type' => 'caso',
                'target_id' => (string) Caso::factory()->create()->id,
                'initiated_by' => $alvo->id,
                'status' => DjenSyncRun::STATUS_COMPLETED,
                'from_date' => now()->subDays(7)->toDateString(),
            ]),
        };

        $this->deleteJson("/api/users/{$alvo->id}")
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'user_has_data')
            ->assertJsonPath('message', 'internal.users.errors.hasData');

        $this->assertDatabaseHas('users', ['id' => $alvo->id]);
    }

    public function test_exclusao_continua_permitida_para_convite_nunca_aceito(): void
    {
        $this->entrarComo('admin');
        $alvo = $this->usuarioComPapel('funcionario', ['email_verified_at' => null]);
        $this->tokenDeEmail($alvo, UserEmailToken::CONVITE, 'token-convite');

        $this->deleteJson("/api/users/{$alvo->id}")->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $alvo->id]);
    }

    public function test_nomes_de_desativados_continuam_visiveis_com_a_marcacao(): void
    {
        $this->entrarComo('admin');
        $desativado = $this->desativado('advogado', ['name' => 'Eva Desativada']);
        $compromisso = Compromisso::factory()->create(['user_id' => $desativado->id]);
        Caso::factory()->aberto()->create(['advogado_id' => $desativado->id]);

        $this->getJson("/api/compromissos/{$compromisso->id}")
            ->assertOk()
            ->assertJsonPath('data.criador.nome', 'Eva Desativada')
            ->assertJsonPath('data.criador.desativado', true);

        $this->getJson("/api/casos?advogado_id={$desativado->id}")
            ->assertOk()
            ->assertJsonPath('data.0.advogado.name', 'Eva Desativada')
            ->assertJsonPath('data.0.advogado.desativado', true);
    }

    public function test_responsabilidades_contam_compromissos_futuros_e_casos_abertos(): void
    {
        $this->entrarComo('admin');
        $alvo = $this->usuarioComPapel('advogado');
        $outro = $this->usuarioComPapel('advogado');
        $hoje = now()->toDateString();
        $futuro = now()->addDays(5)->toDateString();

        Compromisso::factory()->create(['user_id' => $alvo->id, 'data' => $hoje, 'status' => 'PENDENTE']);
        Compromisso::factory()->create(['user_id' => $alvo->id, 'data' => $futuro, 'status' => 'PENDENTE']);
        Compromisso::factory()->create(['user_id' => $alvo->id, 'data' => now()->subDay()->toDateString(), 'status' => 'PENDENTE']);
        Compromisso::factory()->create(['user_id' => $alvo->id, 'data' => $futuro, 'status' => 'CONCLUIDO']);
        Compromisso::factory()->create(['user_id' => $alvo->id, 'data' => $futuro, 'status' => 'CANCELADO']);
        Compromisso::factory()->create(['user_id' => $outro->id, 'data' => $futuro, 'status' => 'PENDENTE']);

        foreach (['aberto', 'em_andamento', 'encerrado', 'arquivado'] as $status) {
            Caso::factory()->create(['advogado_id' => $alvo->id, 'status' => $status, 'data_encerramento' => null]);
        }
        Caso::factory()->create(['advogado_id' => $outro->id, 'status' => 'aberto', 'data_encerramento' => null]);

        $this->getJson("/api/users/{$alvo->id}/responsabilidades")
            ->assertOk()
            ->assertJsonPath('data.compromissos_futuros', 2)
            ->assertJsonPath('data.casos_abertos', 2);

        $compromissos = $this->getJson("/api/compromissos?responsavel_id={$alvo->id}&periodo=upcoming&status=PENDENTE")
            ->assertOk()
            ->json('data');
        $this->assertCount(2, $compromissos);

        $casos = $this->getJson("/api/casos?advogado_id={$alvo->id}&abertos=1")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['aberto', 'em_andamento'], array_column($casos, 'status'));
    }
}
