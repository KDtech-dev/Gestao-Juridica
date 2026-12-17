<?php

namespace App\Console\Commands;

use App\Services\WhatsAppConexaoService;
use Illuminate\Console\Command;

class VerificarConexaoWhatsAppCommand extends Command
{
    protected $signature = 'whatsapp:verificar-conexao';

    protected $description = 'Consulta o serviço do WhatsApp e avisa os administradores quando a conexão cai ou volta';

    public function handle(WhatsAppConexaoService $conexao): int
    {
        if (! $conexao->configurado()) {
            $this->info('Serviço do WhatsApp não configurado; nada a verificar.');

            return self::SUCCESS;
        }

        $motivo = $conexao->verificar();

        $this->info($motivo === null ? 'WhatsApp conectado.' : "WhatsApp com problema: {$motivo}.");

        return self::SUCCESS;
    }
}
