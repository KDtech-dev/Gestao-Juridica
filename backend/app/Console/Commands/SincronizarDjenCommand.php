<?php

namespace App\Console\Commands;

use App\Models\Advogado;
use App\Models\Caso;
use App\Services\DjenSyncCoordinator;
use Illuminate\Console\Command;

class SincronizarDjenCommand extends Command
{
    protected $signature = 'djen:sincronizar {--retroativo : Ignora o ponto de partida e busca DJEN_BACKFILL_DAYS dias para todos}';

    protected $description = 'Enfileira sincronizações DJEN para casos abertos e advogados';

    public function handle(DjenSyncCoordinator $coordinator): int
    {
        if (! config('services.djen.sync_enabled')) {
            $this->warn('Sincronização DJEN desligada (DJEN_SYNC_ENABLED=false). Nenhum job foi enfileirado.');

            return self::SUCCESS;
        }

        $retroativo = (bool) $this->option('retroativo');
        $enfileiradas = 0;
        $ignoradas = 0;

        Caso::query()->whereNotIn('status', Caso::STATUS_FINALIZADOS)->whereNotNull('numero_processo_limpo')->each(
            function (Caso $caso) use ($coordinator, $retroativo, &$enfileiradas, &$ignoradas): void {
                try {
                    [$run, $created] = $coordinator->enqueue($caso, retroativo: $retroativo);
                    $created ? $enfileiradas++ : $ignoradas++;
                    $this->line("Caso {$caso->numero_processo}: {$run->status} ({$run->id})");
                } catch (\Throwable $exception) {
                    $ignoradas++;
                    report($exception);
                    $this->warn("Caso {$caso->numero_processo}: {$exception->getMessage()}");
                }
            }
        );

        Advogado::query()->comUsuario()->whereNotNull('oab_numero')->whereNotNull('oab_uf')->each(
            function (Advogado $advogado) use ($coordinator, $retroativo, &$enfileiradas, &$ignoradas): void {
                try {
                    [$run, $created] = $coordinator->enqueue($advogado, retroativo: $retroativo);
                    $created ? $enfileiradas++ : $ignoradas++;
                    $this->line("OAB {$advogado->oab_numero}/{$advogado->oab_uf}: {$run->status} ({$run->id})");
                } catch (\Throwable $exception) {
                    $ignoradas++;
                    report($exception);
                    $this->warn("OAB {$advogado->oab_numero}: {$exception->getMessage()}");
                }
            }
        );

        $this->info("Enfileiradas: {$enfileiradas}; ignoradas ou já em andamento: {$ignoradas}.");

        return self::SUCCESS;
    }
}
