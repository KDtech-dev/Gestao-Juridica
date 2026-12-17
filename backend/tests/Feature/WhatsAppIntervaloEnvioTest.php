<?php

namespace Tests\Feature;

use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\Funcionario;
use App\Models\Notificacao;
use App\Services\ConfiguracaoSistemaService;
use App\Services\WhatsAppService;
use Carbon\CarbonInterval;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class WhatsAppIntervaloEnvioTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        config([
            'services.baileys.url' => 'http://baileys.teste:3100',
            'services.baileys.token' => 'token-de-teste',
            'services.baileys.send_interval_ms' => 3000,
        ]);
        Carbon::setTestNow('2026-12-17 07:00:00');
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['*' => Http::response(['message_id' => 'MSG'], 200)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function lembrete(?string $celular = '38999998888'): Notificacao
    {
        $user = $this->usuarioComPapel('funcionario');
        Funcionario::create(['user_id' => $user->id, 'celular' => $celular]);
        $compromisso = Compromisso::factory()->create([
            'user_id' => $user->id,
            'data' => now()->toDateString(),
            'hora' => '23:00',
            'status' => 'PENDENTE',
        ]);
        Notificacao::query()->where('compromisso_id', $compromisso->id)->delete();

        return Notificacao::create([
            'usuario_id' => $user->id,
            'compromisso_id' => $compromisso->id,
            'tipo' => 'COMPROMISSO_HOJE',
            'titulo' => 'Compromisso hoje',
            'mensagem' => 'Lembrete',
            'dados' => [],
            'whatsapp_status' => 'queued',
            'whatsapp_enfileirado_em' => now(),
        ]);
    }

    private function processar(Notificacao $notificacao): void
    {
        (new EnviarNotificacaoWhatsAppJob($notificacao->id))
            ->withFakeQueueInteractions()
            ->handle(app(WhatsAppService::class), app(ConfiguracaoSistemaService::class));
    }

    public function test_envios_seguidos_esperam_o_intervalo(): void
    {
        $this->processar($this->lembrete());
        $this->processar($this->lembrete());
        $this->processar($this->lembrete());

        Sleep::assertSequence([
            Sleep::for(3000)->milliseconds(),
            Sleep::for(3000)->milliseconds(),
        ]);
        Http::assertSentCount(3);
    }

    public function test_sem_espera_quando_o_intervalo_ja_passou(): void
    {
        $this->processar($this->lembrete());
        Carbon::setTestNow(now()->addSeconds(2));
        $this->processar($this->lembrete());
        Carbon::setTestNow(now()->addSeconds(10));
        $this->processar($this->lembrete());

        Sleep::assertSequence([Sleep::for(1000)->milliseconds()]);
    }

    public function test_intervalo_zero_nao_espera(): void
    {
        config(['services.baileys.send_interval_ms' => 0]);

        $this->processar($this->lembrete());
        $this->processar($this->lembrete());

        Sleep::assertNeverSlept();
        Http::assertSentCount(2);
    }

    public function test_job_que_nao_envia_nao_ocupa_o_intervalo(): void
    {
        $this->processar($this->lembrete());
        Carbon::setTestNow(now()->addSeconds(3));
        $this->processar($this->lembrete(null));
        $this->processar($this->lembrete());

        Sleep::assertNeverSlept();
        Http::assertSentCount(2);
    }

    public function test_espera_respeita_o_valor_configurado(): void
    {
        config(['services.baileys.send_interval_ms' => 1500]);

        $this->processar($this->lembrete());
        $this->processar($this->lembrete());

        Sleep::assertSlept(fn (CarbonInterval $duracao) => (int) $duracao->totalMilliseconds === 1500, 1);
    }
}
