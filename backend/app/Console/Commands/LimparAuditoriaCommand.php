<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Command;

class LimparAuditoriaCommand extends Command
{
    protected $signature = 'auditoria:limpar';

    protected $description = 'Apaga registros de auditoria mais antigos que AUDITORIA_RETENCAO_DIAS; sem prazo definido, não apaga nada';

    public function handle(): int
    {
        $dias = (int) config('auditoria.retencao_dias');

        if ($dias < 1) {
            $this->info('Sem prazo de retenção definido; nada foi apagado.');

            return self::SUCCESS;
        }

        $total = ActivityLog::query()->where('created_at', '<', now()->subDays($dias))->delete();
        $this->info("{$total} registro(s) com mais de {$dias} dias apagados.");

        return self::SUCCESS;
    }
}
