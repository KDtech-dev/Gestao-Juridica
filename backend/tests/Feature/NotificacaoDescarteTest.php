<?php

namespace Tests\Feature;

use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\Funcionario;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\ConfiguracaoSistemaService;
use App\Services\NotificacaoService;
use App\Services\UserService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class NotificacaoDescarteTest extends TestCase
{
    use CriaUsuariosComPapel {
        setUp as prepararPapeis;
    }
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        $this->prepararPapeis();
        Queue::fake();
        Carbon::setTestNow('2026-12-17 06:00:00');
        config(['services.baileys.token' => 'token-de-teste']);
        app(ConfiguracaoSistemaService::class)->atualizarHorarioLembreteWhatsapp('07:00');
        $this->user = $this->entrarComo('funcionario');
        Funcionario::create(['user_id' => $this->user->id, 'celular' => '38999998888']);
    }

    private function compromisso(string $hora = '23:00'): Compromisso
    {
        return Compromisso::factory()->create([
            'user_id' => $this->user->id,
            'data' => '2026-12-17',
            'hora' => $hora,
            'status' => 'PENDENTE',
        ]);
    }

    private function sincronizar(): void
    {
        app(NotificacaoService::class)->sincronizarLembretesCompromissos($this->user);
    }

    public function test_listar_nao_grava_nada_no_banco(): void
    {
        $this->compromisso();
        $this->sincronizar();
        $this->compromisso();

        $escritas = [];
        DB::listen(function ($consulta) use (&$escritas): void {
            if (preg_match('/^\s*(insert|update|delete)/i', $consulta->sql)) {
                $escritas[] = $consulta->sql;
            }
        });

        $this->getJson('/api/notificacoes')->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame([], $escritas);
    }

    public function test_sincronizar_de_novo_nao_cresce_em_consultas_com_a_agenda(): void
    {
        $contar = function (): int {
            $this->sincronizar();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->sincronizar();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->compromisso();
        $comUm = $contar();
        foreach (range(1, 9) as $_) {
            $this->compromisso();
        }

        $this->assertSame($comUm, $contar());
    }

    public function test_lembrete_limpo_nao_volta_e_o_whatsapp_ainda_sai(): void
    {
        $this->compromisso();
        $this->sincronizar();
        $this->deleteJson('/api/notificacoes')->assertOk();

        Carbon::setTestNow('2026-12-17 07:00:00');
        $this->artisan('compromissos:sincronizar-lembretes')->assertSuccessful();

        $this->getJson('/api/notificacoes')->assertOk()->assertJsonCount(0, 'data');
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
    }

    public function test_limpar_depois_do_envio_nao_repete_o_whatsapp(): void
    {
        $this->compromisso();
        $this->sincronizar();
        $notificacao = Notificacao::sole();
        $notificacao->update(['whatsapp_enviado_em' => now(), 'whatsapp_status' => 'sent']);

        $this->deleteJson('/api/notificacoes')->assertOk();
        Carbon::setTestNow('2026-12-17 07:00:00');
        $this->artisan('compromissos:sincronizar-lembretes')->assertSuccessful();

        $this->assertSame($notificacao->id, Notificacao::sole()->id);
        Queue::assertNothingPushed();
    }

    public function test_compromisso_remarcado_volta_a_avisar(): void
    {
        $compromisso = $this->compromisso();
        $this->sincronizar();
        $this->deleteJson('/api/notificacoes')->assertOk();

        $compromisso->update(['titulo' => 'Outro título']);
        app(NotificacaoService::class)->sincronizarCompromissoAtualizado($compromisso);
        $this->getJson('/api/notificacoes')->assertJsonCount(0, 'data');

        $compromisso->update(['hora' => '22:00']);
        app(NotificacaoService::class)->sincronizarCompromissoAtualizado($compromisso);
        $this->getJson('/api/notificacoes')->assertJsonCount(1, 'data');
    }

    public function test_trocar_o_responsavel_remove_o_lembrete_do_anterior(): void
    {
        $compromisso = $this->compromisso();
        $this->sincronizar();
        $novo = $this->usuarioComPapel('funcionario');

        $compromisso->update(['user_id' => $novo->id]);
        app(NotificacaoService::class)->sincronizarCompromissoAtualizado($compromisso->fresh());

        $this->assertSame([$novo->id], Notificacao::pluck('usuario_id')->all());
    }

    public function test_banco_recusa_lembrete_repetido(): void
    {
        $this->compromisso();
        $this->sincronizar();

        $this->expectException(UniqueConstraintViolationException::class);
        Notificacao::sole()->replicate()->save();
    }

    public function test_rodada_da_meia_noite_atualiza_lembretes_sem_whatsapp(): void
    {
        $this->compromisso();

        $this->artisan('compromissos:sincronizar-lembretes --sem-whatsapp')->assertSuccessful();

        $this->getJson('/api/notificacoes')->assertJsonPath('data.0.tipo', 'COMPROMISSO_HOJE');
        Queue::assertNothingPushed();
        $this->assertNull(app(ConfiguracaoSistemaService::class)->ultimaRodadaLembretes());
    }

    public function test_reativar_usuario_recria_os_lembretes(): void
    {
        $this->compromisso();
        $this->user->forceFill(['desativado_em' => now()])->save();

        app(UserService::class)->reativar($this->user);

        $this->assertSame(1, Notificacao::where('usuario_id', $this->user->id)->count());
    }

    public function test_migration_mantem_o_lembrete_ja_enviado_ao_remover_repetidos(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Alterar a estrutura encerra a transação do teste neste banco.');
        }

        $this->compromisso();
        $this->sincronizar();
        $migration = require database_path('migrations/2026_12_22_000004_add_discard_and_unique_to_notificacoes.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('notificacoes', 'descartada_em'));

        $original = (array) DB::table('notificacoes')->first();
        DB::table('notificacoes')->insert(['id' => fake()->uuid(), 'created_at' => now()->addHour()] + $original);
        DB::table('notificacoes')->where('id', $original['id'])->update(['whatsapp_enviado_em' => now()]);

        $migration->up();

        $this->assertSame([$original['id']], DB::table('notificacoes')->pluck('id')->all());
    }
}
