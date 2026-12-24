<?php

namespace App\Services;

use App\Exceptions\WhatsAppEnvioFalhouException;
use Illuminate\Support\Facades\Http;

class WhatsAppService
{
    public function enviar(string $telefone, string $mensagem, ?string $chave = null): ?string
    {
        $url = rtrim((string) config('services.baileys.url'), '/');
        $token = (string) config('services.baileys.token');

        if ($url === '' || $token === '') {
            throw new WhatsAppEnvioFalhouException('Serviço Baileys não configurado.', false);
        }

        $numero = $this->normalizarNumero($telefone)
            ?? throw new WhatsAppEnvioFalhouException('Número de celular inválido para o WhatsApp.', false);

        $response = Http::acceptJson()
            ->withToken($token)
            ->connectTimeout(5)
            ->timeout(20)
            ->post($url.'/messages', array_filter([
                'phone' => $numero,
                'message' => $mensagem,
                'idempotency_key' => $chave,
            ]));

        if ($response->failed()) {
            $status = $response->status();
            $temporario = $status === 408 || $status === 425 || $status === 429 || $status >= 500;

            throw new WhatsAppEnvioFalhouException(
                "Serviço Baileys retornou HTTP {$status}.",
                $temporario,
                $status,
            );
        }

        return $response->json('message_id');
    }

    public function normalizarNumero(string $telefone): ?string
    {
        $numero = preg_replace('/\D/', '', $telefone);

        if (str_starts_with(trim($telefone), '+')) {
            return preg_match('/^[1-9]\d{7,14}$/', $numero) === 1 ? $numero : null;
        }

        $numero = ltrim($numero, '0');
        $tamanho = strlen($numero);

        if ($tamanho === 10 || $tamanho === 11) {
            return '55'.$numero;
        }

        if (($tamanho === 12 || $tamanho === 13) && str_starts_with($numero, '55')) {
            return $numero;
        }

        return null;
    }
}
