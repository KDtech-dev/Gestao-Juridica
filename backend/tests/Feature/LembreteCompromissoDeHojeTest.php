<?php

namespace Tests\Feature;

use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\Funcionario;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\ConfiguracaoSistemaService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class LembreteCompromissoDeHojeTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private User $responsavel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        Queue::fake();
        config(['services.baileys.token' => 'token-de-teste']);
        app(ConfiguracaoSistemaService::class)->atualizarHorarioLembreteWhatsapp('07:00');
        Carbon::setTestNow('2026-12-17 10:00:00');

        $this->responsavel = $this->usuarioComPapel('funcionario');
        Funcionario::create(['user_id' => $this->responsavel->id, 'celular' => '38999998888']);
        $this->entrarComo('admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function dados(string $data, string $hora = '15:00', array $extra = []): array
    {
        return array_merge([
            'titulo' => 'Audiência',
            'tipo' => 'AUDIENCIA',
            'status' => 'PENDENTE',
            'data' => $data,
            'hora' => $hora,
            'starts_at' => "{$data} {$hora}:00",
            'user_id' => $this->responsavel->id,
        ], $extra);
    }

    private function criar(string $data, string $hora = '15:00'): Compromisso
    {
        $id = $this->postJson('/api/compromissos', $this->dados($data, $hora))
            ->assertOk()
            ->json('data.id');

        return Compromisso::findOrFail($id);
    }

    private function lembretes(Compromisso $compromisso)
    {
        return Notificacao::query()
            ->where('compromisso_id', $compromisso->id)
            ->whereIn('tipo', ['COMPROMISSO_HOJE', 'COMPROMISSO_SEMANA'])
            ->get();
    }

    public function test_criado_para_hoje_depois_do_horario_envia_na_hora(): void
    {
        $compromisso = $this->criar('2026-12-17');

        $lembretes = $this->lembretes($compromisso);
        $this->assertSame(['COMPROMISSO_HOJE'], $lembretes->pluck('tipo')->all());
        $this->assertSame($this->responsavel->id, $lembretes->first()->usuario_id);
        $this->assertSame('queued', $lembretes->first()->whatsapp_status);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, fn ($job) => $job->notificacaoId === $lembretes->first()->id);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
    }

    public function test_criado_para_hoje_antes_do_horario_espera_a_rodada(): void
    {
        Carbon::setTestNow('2026-12-17 06:30:00');

        $compromisso = $this->criar('2026-12-17');

        $lembrete = $this->lembretes($compromisso)->sole();
        $this->assertSame('COMPROMISSO_HOJE', $lembrete->tipo);
        $this->assertNull($lembrete->whatsapp_status);
        Queue::assertNothingPushed();
    }

    public function test_criado_para_outro_dia_da_semana_nao_envia(): void
    {
        $compromisso = $this->criar('2026-12-18');

        $this->assertSame(['COMPROMISSO_SEMANA'], $this->lembretes($compromisso)->pluck('tipo')->all());
        Queue::assertNothingPushed();
    }

    public function test_com_whatsapp_pausado_cria_o_lembrete_sem_enviar(): void
    {
        app(ConfiguracaoSistemaService::class)->atualizarLembretesWhatsappAtivos(false);

        $compromisso = $this->criar('2026-12-17');

        $this->assertNull($this->lembretes($compromisso)->sole()->whatsapp_status);
        Queue::assertNothingPushed();
    }

    public function test_movido_para_hoje_depois_do_horario_envia_na_hora(): void
    {
        $compromisso = $this->criar('2026-12-18');

        $this->putJson("/api/compromissos/{$compromisso->id}", $this->dados('2026-12-17'))->assertOk();

        $lembrete = $this->lembretes($compromisso)->sole();
        $this->assertSame('COMPROMISSO_HOJE', $lembrete->tipo);
        $this->assertSame('queued', $lembrete->whatsapp_status);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
    }

    public function test_editar_outro_campo_nao_reenvia_o_que_ja_foi_enviado(): void
    {
        $compromisso = $this->criar('2026-12-17');
        $lembrete = $this->lembretes($compromisso)->sole();
        $lembrete->update(['whatsapp_status' => 'sent', 'whatsapp_enviado_em' => now(), 'whatsapp_enfileirado_em' => null, 'whatsapp_message_id' => 'MSG-1']);

        $this->putJson("/api/compromissos/{$compromisso->id}", $this->dados('2026-12-17', '16:30', ['titulo' => 'Audiência remarcada']))->assertOk();

        $depois = $this->lembretes($compromisso)->sole();
        $this->assertSame($lembrete->id, $depois->id);
        $this->assertSame('sent', $depois->whatsapp_status);
        $this->assertSame('MSG-1', $depois->whatsapp_message_id);
        $this->assertStringContainsString('16:30', $depois->mensagem);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
    }

    public function test_editar_nao_reenvia_o_que_falhou(): void
    {
        $compromisso = $this->criar('2026-12-17');
        $lembrete = $this->lembretes($compromisso)->sole();
        $lembrete->update(['whatsapp_status' => 'failed', 'whatsapp_enfileirado_em' => null, 'whatsapp_erro' => 'Serviço Baileys retornou HTTP 400.']);

        $this->putJson("/api/compromissos/{$compromisso->id}", $this->dados('2026-12-17', '16:30'))->assertOk();

        $this->assertSame('failed', $this->lembretes($compromisso)->sole()->whatsapp_status);
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
    }

    public function test_concluido_ou_movido_para_depois_da_semana_remove_o_lembrete(): void
    {
        $concluido = $this->criar('2026-12-17');
        $adiado = $this->criar('2026-12-17', '17:00');

        $this->putJson("/api/compromissos/{$concluido->id}", $this->dados('2026-12-17', '15:00', ['status' => 'CONCLUIDO']))->assertOk();
        $this->putJson("/api/compromissos/{$adiado->id}", $this->dados('2026-12-28', '17:00'))->assertOk();

        $this->assertCount(0, $this->lembretes($concluido));
        $this->assertCount(0, $this->lembretes($adiado));
    }
}
