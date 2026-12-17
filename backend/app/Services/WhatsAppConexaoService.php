<?php

namespace App\Services;

use App\Models\ConfiguracaoSistema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WhatsAppConexaoService
{
    private const FALHAS_SEGUIDAS = 'whatsapp_conexao_falhas_seguidas';

    private const QUEDA_AVISADA = 'whatsapp_conexao_queda_avisada';

    private const FALHAS_PARA_AVISAR = 2;

    public function __construct(private AlertasSistemaService $alertas) {}

    public function configurado(): bool
    {
        return trim((string) config('services.baileys.url')) !== ''
            && trim((string) config('services.baileys.token')) !== '';
    }

    public function verificar(): ?string
    {
        $motivo = $this->problemaAtual();
        $quedaAvisada = $this->valor(self::QUEDA_AVISADA) === '1';

        if ($motivo === null) {
            if ($quedaAvisada) {
                $this->alertas->whatsappVoltou();
            }

            $this->salvar(self::FALHAS_SEGUIDAS, '0');
            $this->salvar(self::QUEDA_AVISADA, '0');

            return null;
        }

        $falhas = (int) $this->valor(self::FALHAS_SEGUIDAS) + 1;
        $this->salvar(self::FALHAS_SEGUIDAS, (string) $falhas);

        if ($falhas >= self::FALHAS_PARA_AVISAR && ! $quedaAvisada) {
            $this->alertas->whatsappCaiu($motivo);
            $this->salvar(self::QUEDA_AVISADA, '1');
        }

        return $motivo;
    }

    private function problemaAtual(): ?string
    {
        try {
            $resposta = Http::acceptJson()
                ->withToken((string) config('services.baileys.token'))
                ->connectTimeout(3)
                ->timeout(5)
                ->get(rtrim((string) config('services.baileys.url'), '/').'/status');
        } catch (ConnectionException) {
            return 'unreachable';
        }

        if (! $resposta->successful()) {
            return 'unreachable';
        }

        return match (true) {
            in_array($resposta->json('status'), ['disconnected', 'logged_out'], true) => $resposta->json('status'),
            (bool) $resposta->json('qr_pending') => 'qr_pending',
            default => null,
        };
    }

    private function valor(string $chave): ?string
    {
        return ConfiguracaoSistema::query()->whereKey($chave)->value('valor');
    }

    private function salvar(string $chave, string $valor): void
    {
        ConfiguracaoSistema::query()->updateOrCreate(['chave' => $chave], ['valor' => $valor]);
    }
}
