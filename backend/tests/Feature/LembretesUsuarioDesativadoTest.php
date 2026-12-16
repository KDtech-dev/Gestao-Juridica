<?php

namespace Tests\Feature;

use App\Jobs\EnviarNotificacaoWhatsAppJob;
use App\Models\Compromisso;
use App\Models\Funcionario;
use App\Models\Notificacao;
use App\Models\User;
use App\Services\ConfiguracaoSistemaService;
use App\Services\NotificacaoService;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class LembretesUsuarioDesativadoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function comCelular(User $user): User
    {
        Funcionario::create(['user_id' => $user->id, 'celular' => '33999990000']);

        return $user;
    }

    private function compromissoDeHoje(User $user): Compromisso
    {
        return Compromisso::factory()->create([
            'user_id' => $user->id,
            'data' => now()->toDateString(),
            'hora' => '23:00',
            'status' => 'PENDENTE',
        ]);
    }

    private function prepararEnvio(): void
    {
        config(['services.baileys.token' => 'token-de-teste']);
        $this->travelTo(now()->setTime(7, 0));
    }

    public function test_rotina_diaria_nao_cria_lembrete_nem_whatsapp_para_desativado(): void
    {
        Queue::fake();
        Notification::fake();
        $this->prepararEnvio();
        $ativo = $this->comCelular($this->usuarioComPapel('funcionario'));
        $desativado = $this->comCelular($this->usuarioComPapel('funcionario', ['desativado_em' => now()->subDay()]));
        $this->compromissoDeHoje($ativo);
        $this->compromissoDeHoje($desativado);

        $this->artisan('compromissos:sincronizar-lembretes')->assertSuccessful();

        $this->assertSame(1, Notificacao::query()->where('usuario_id', $ativo->id)->count());
        $this->assertSame(0, Notificacao::query()->where('usuario_id', $desativado->id)->count());
        Queue::assertPushed(EnviarNotificacaoWhatsAppJob::class, 1);
        Notification::assertNothingSent();
    }

    public function test_editar_compromisso_de_desativado_nao_gera_lembrete(): void
    {
        $desativado = $this->usuarioComPapel('funcionario', ['desativado_em' => now()->subDay()]);
        $compromisso = $this->compromissoDeHoje($desativado);

        app(NotificacaoService::class)->sincronizarCompromissoAtualizado($compromisso);

        $this->assertSame(0, Notificacao::query()->where('usuario_id', $desativado->id)->count());
    }

    public function test_lembretes_do_usuario_desativado_nao_sao_sincronizados(): void
    {
        $desativado = $this->usuarioComPapel('funcionario', ['desativado_em' => now()->subDay()]);
        $this->compromissoDeHoje($desativado);

        app(NotificacaoService::class)->sincronizarLembretesCompromissos($desativado, enviarWhatsApp: true);

        $this->assertSame(0, Notificacao::query()->where('usuario_id', $desativado->id)->count());
    }

    public function test_whatsapp_na_fila_nao_sai_se_o_responsavel_foi_desativado(): void
    {
        $this->prepararEnvio();
        Queue::fake();
        $user = $this->comCelular($this->usuarioComPapel('funcionario'));
        $compromisso = $this->compromissoDeHoje($user);
        app(NotificacaoService::class)->sincronizarLembretesCompromissos($user, enviarWhatsApp: true);
        $notificacao = Notificacao::query()->where('usuario_id', $user->id)->sole();
        $this->assertSame('queued', $notificacao->whatsapp_status);

        $user->forceFill(['desativado_em' => now()])->save();

        $whatsApp = $this->createMock(WhatsAppService::class);
        $whatsApp->expects($this->never())->method('enviar');
        (new EnviarNotificacaoWhatsAppJob($notificacao->id))->handle($whatsApp, app(ConfiguracaoSistemaService::class));

        $this->assertSame('failed', $notificacao->fresh()->whatsapp_status);

        $envio = collect(app(NotificacaoService::class)->listarEnviosWhatsApp())->firstWhere('id', $notificacao->id);
        $this->assertSame('user_inactive', $envio['erro_codigo']);
        $this->assertFalse($envio['pode_reenviar']);
        $this->assertFalse(app(NotificacaoService::class)->reenviarWhatsApp($notificacao->fresh()));
        $this->assertSame($compromisso->id, $notificacao->compromisso_id);
    }
}
