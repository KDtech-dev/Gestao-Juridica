<?php

namespace App\Console\Commands;

use App\Services\SaudeSistemaService;
use Illuminate\Console\Command;

class VerificarSaudeCommand extends Command
{
    protected $signature = 'sistema:verificar-saude {--sem-http : Não consulta a API e o site por HTTP}';

    protected $description = 'Confere banco, agendador, filas, backup, disco, API e site; termina com erro se algo estiver fora do normal';

    public function handle(SaudeSistemaService $saude): int
    {
        $problemas = array_filter($saude->verificar(! $this->option('sem-http')));

        foreach ($problemas as $item => $problema) {
            $this->error("{$item}: {$problema}");
        }

        if ($problemas === []) {
            $this->info('Tudo certo.');
        }

        return $problemas === [] ? self::SUCCESS : self::FAILURE;
    }
}
