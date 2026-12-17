<?php

namespace App\Jobs;

use App\Exceptions\WhatsAppEnvioFalhouException;
use App\Models\Notificacao;
use App\Services\ConfiguracaoSistemaService;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

class EnviarNotificacaoWhatsAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Uma tentativa inicial e até três novas tentativas temporárias. */
    public int $tries = 4;

    public function __construct(
        public readonly string $notificacaoId,
    ) {
        $this->onQueue('whatsapp');
    }

    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function handle(WhatsAppService $whatsApp, ConfiguracaoSistemaService $configuracoes): void
    {
        $notificacao = Notificacao::query()->find($this->notificacaoId);

        if (! $notificacao || $notificacao->whatsapp_enviado_em) {
            return;
        }

        if ($notificacao->whatsapp_status !== 'queued') {
            return;
        }

        if (! $configuracoes->lembretesWhatsappAtivos()) {
            $notificacao->update([
                'whatsapp_enfileirado_em' => null,
                'whatsapp_erro' => null,
                'whatsapp_status' => 'paused',
            ]);

            return;
        }

        $notificacao->loadMissing(['usuario.funcionario', 'usuario.advogado']);

        if ($notificacao->usuario?->estaDesativado()) {
            $notificacao->update([
                'whatsapp_enfileirado_em' => null,
                'whatsapp_erro' => 'O responsável pelo compromisso está desativado.',
                'whatsapp_status' => 'failed',
            ]);

            return;
        }
        $telefone = $notificacao->usuario?->funcionario?->celular
            ?? $notificacao->usuario?->advogado?->celular;

        if (! $telefone) {
            $this->fail(new WhatsAppEnvioFalhouException('O responsável pelo compromisso não tem celular cadastrado.', false));

            return;
        }

        $this->aguardarIntervaloEntreEnvios();

        try {
            $messageId = $whatsApp->enviar($telefone, $notificacao->mensagem);
        } catch (WhatsAppEnvioFalhouException $exception) {
            if (! $exception->retryable) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        }
        $notificacao->update([
            'whatsapp_enviado_em' => now(),
            'whatsapp_enfileirado_em' => null,
            'whatsapp_erro' => null,
            'whatsapp_status' => 'sent',
            'whatsapp_message_id' => $messageId,
        ]);
    }

    private function aguardarIntervaloEntreEnvios(): void
    {
        $intervalo = max(0, (int) config('services.baileys.send_interval_ms', 3000));

        if ($intervalo === 0) {
            return;
        }

        $espera = Cache::lock('whatsapp:intervalo-envio', 10)->block(10, function () use ($intervalo): int {
            $agora = (int) now()->getPreciseTimestamp(3);
            $proximo = max($agora, (int) Cache::get('whatsapp:proximo-envio', 0));
            Cache::put('whatsapp:proximo-envio', $proximo + $intervalo, now()->addHour());

            return $proximo - $agora;
        });

        if ($espera > 0) {
            Sleep::for($espera)->milliseconds();
        }
    }

    public function failed(Throwable $exception): void
    {
        Notificacao::query()
            ->whereKey($this->notificacaoId)
            ->whereNull('whatsapp_enviado_em')
            ->update([
                'whatsapp_enfileirado_em' => null,
                'whatsapp_erro' => mb_substr($exception->getMessage(), 0, 4000),
                'whatsapp_status' => 'failed',
            ]);

        Log::warning('Falha ao enviar notificação via WhatsApp após novas tentativas', [
            'notificacao_id' => $this->notificacaoId,
            'erro' => $exception->getMessage(),
        ]);
    }
}
