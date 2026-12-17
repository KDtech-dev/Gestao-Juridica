<?php

namespace App\Console\Commands;

use App\Models\ComunicacaoDjen;
use App\Services\Djen\LimpadorTextoDjen;
use Illuminate\Console\Command;

class LimparTextosDjenCommand extends Command
{
    protected $signature = 'djen:limpar-textos {--dry-run : Mostra quantas comunicações seriam preenchidas, sem gravar}';

    protected $description = 'Preenche texto_limpo das comunicações do DJEN já gravadas, sem alterar o texto original';

    public function handle(LimpadorTextoDjen $limpador): int
    {
        $simular = (bool) $this->option('dry-run');
        $total = 0;

        ComunicacaoDjen::withTrashed()
            ->whereNull('texto_limpo')
            ->whereNotNull('texto')
            ->select(['id', 'texto'])
            ->chunkById(200, function ($comunicacoes) use ($limpador, $simular, &$total): void {
                foreach ($comunicacoes as $comunicacao) {
                    $total++;

                    if (! $simular) {
                        ComunicacaoDjen::withTrashed()
                            ->whereKey($comunicacao->id)
                            ->toBase()
                            ->update(['texto_limpo' => $limpador->limpar($comunicacao->texto)]);
                    }
                }
            });

        $this->info($simular
            ? "{$total} comunicação(ões) seriam atualizada(s). Nada foi gravado (--dry-run)."
            : "{$total} comunicação(ões) atualizada(s).");

        return self::SUCCESS;
    }
}
