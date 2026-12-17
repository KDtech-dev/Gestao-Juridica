<?php

namespace Tests\Feature;

use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\ConfiguracaoSistema;
use App\Models\Funcionario;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\ConfiguracaoSistemaService;
use App\Services\NotificacaoService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class LembreteAtrasadoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        Queue::fake();
        config(['services.baileys.token' => 'token-de-teste']);
        app(ConfiguracaoSistemaService::class)->atualizarHorarioLembreteWhatsapp('07:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function compromissoDeHoje(?User $user = null): Compromisso
    {
        if (! $user) {
            $user = $this->usuarioComPapel('funcionario');
            Funcionario::create(['user_id' => $user->id, 'celular' => '38999998888']);
        }

        return Compromisso::factory()->create([
            'user_id' => $user->id,
            'data' => now()->toDateString(),
            'hora' => '23:00',
            'status' => 'PENDENTE',
        ]);
    }

    private function rodarAs(string $momento): void
    {
        Carbon::setTestNow($momento);
        $this->artisan('compromissos:sincronizar-lembretes')->assertSuccessful();
    }

    private function lembreteDe(Compromisso $compromisso): ?Notificacao
    {
        return Notificacao::query()
            ->where('compromisso_id', $compromisso->id)
            ->where('tipo', 'COMPROMISSO_HOJE')
            ->first();
    }

    public function test_antes_do_horario_nada_acontece(): void
    {
        Carbon::setTestNow('2026-12-17 06:59:00');
        $compromisso = $this->compromissoDeHoje();

        $this->rodarAs('2026-12-17 06:59:00');

        $this->assertNull($this->lembreteDe($compromisso));
        Queue::assertNothingPushed();
    }

    public function test_no_horario_envia_e_registra_a_rodada_do_dia(): void
    {
        Carbon::setTestNow('2026-12-17 07:00:00');
        $compromisso = $this->compromissoDeHoje();

        $this->rodarAs('2026-12-17 07:00:00');

        $this->assertSame('queued', $this->lembreteDe($compromisso)->whatsapp_status);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
        $this->assertSame('2026-12-17', ConfiguracaoSistema::query()->whereKey('lembretes_ultima_rodada')->value('valor'));
    }

    public function test_se_o_horario_passou_sem_rodar_a_primeira_execucao_depois_faz_a_rodada(): void
    {
        Carbon::setTestNow('2026-12-17 09:13:00');
        $compromisso = $this->compromissoDeHoje();

        $this->rodarAs('2026-12-17 09:13:00');

        $this->assertSame('queued', $this->lembreteDe($compromisso)->whatsapp_status);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
    }

    public function test_a_rodada_acontece_uma_vez_por_dia(): void
    {
        Carbon::setTestNow('2026-12-17 07:00:00');
        $primeiro = $this->compromissoDeHoje();
        $this->rodarAs('2026-12-17 07:00:00');

        Carbon::setTestNow('2026-12-17 08:00:00');
        $segundo = $this->compromissoDeHoje();
        $this->rodarAs('2026-12-17 08:00:00');
        $this->rodarAs('2026-12-17 08:01:00');

        $this->assertNull($this->lembreteDe($segundo));
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, fn ($job) => $job->notificacaoId === $this->lembreteDe($primeiro)->id);

        Carbon::setTestNow('2026-12-18 07:30:00');
        $amanha = $this->compromissoDeHoje();
        $this->rodarAs('2026-12-18 07:30:00');

        $this->assertSame('queued', $this->lembreteDe($amanha)->whatsapp_status);
        $this->assertSame('2026-12-18', ConfiguracaoSistema::query()->whereKey('lembretes_ultima_rodada')->value('valor'));
    }

    public function test_a_rodada_so_envia_o_que_nunca_foi_tentado_ou_estava_pausado(): void
    {
        Carbon::setTestNow('2026-12-17 06:00:00');
        $semTentativa = $this->compromissoDeHoje();
        $pausado = $this->compromissoDeHoje();
        $falhou = $this->compromissoDeHoje();
        $enviado = $this->compromissoDeHoje();
        foreach ([$semTentativa, $pausado, $falhou, $enviado] as $compromisso) {
            app(NotificacaoService::class)->sincronizarLembretesCompromissos($compromisso->criador);
        }
        $this->lembreteDe($pausado)->update(['whatsapp_status' => 'paused']);
        $this->lembreteDe($falhou)->update(['whatsapp_status' => 'failed', 'whatsapp_erro' => 'Serviço Baileys retornou HTTP 503.']);
        $this->lembreteDe($enviado)->update(['whatsapp_status' => 'sent', 'whatsapp_enviado_em' => now()]);

        $this->rodarAs('2026-12-17 07:00:00');

        $this->assertSame('queued', $this->lembreteDe($semTentativa)->whatsapp_status);
        $this->assertSame('queued', $this->lembreteDe($pausado)->whatsapp_status);
        $this->assertSame('failed', $this->lembreteDe($falhou)->whatsapp_status);
        $this->assertSame('Serviço Baileys retornou HTTP 503.', $this->lembreteDe($falhou)->whatsapp_erro);
        $this->assertSame('sent', $this->lembreteDe($enviado)->whatsapp_status);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 2);
    }

    public function test_com_whatsapp_pausado_a_rodada_cria_os_lembretes_sem_enviar(): void
    {
        app(ConfiguracaoSistemaService::class)->atualizarLembretesWhatsappAtivos(false);
        Carbon::setTestNow('2026-12-17 07:05:00');
        $compromisso = $this->compromissoDeHoje();

        $this->rodarAs('2026-12-17 07:05:00');

        $this->assertNotNull($this->lembreteDe($compromisso));
        $this->assertNull($this->lembreteDe($compromisso)->whatsapp_status);
        Queue::assertNothingPushed();
    }
}
