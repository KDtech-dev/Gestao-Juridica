<?php

namespace App\Console\Commands;

use App\Models\Anexo;
use App\Models\Publicacao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LimparAnexosOrfaosCommand extends Command
{
    protected $signature = 'anexos:limpar-orfaos {--apply : Apaga os arquivos encontrados}';

    protected $description = 'Localiza arquivos de publicações que já foram excluídas; só apaga com --apply';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('apply');
        $total = 0;

        foreach (['local', 'public'] as $nome) {
            $disco = Storage::disk($nome);

            foreach ($disco->directories('publicacoes') as $pasta) {
                $id = basename($pasta);

                if (! Str::isUuid($id) || Publicacao::query()->whereKey($id)->exists()) {
                    continue;
                }

                foreach ($disco->allFiles($pasta) as $arquivo) {
                    $total++;
                    $this->line("{$nome}: {$arquivo}");
                }

                if ($aplicar) {
                    $disco->deleteDirectory($pasta);
                }
            }
        }

        $registros = Anexo::withTrashed()
            ->whereNull('publicacao_id')
            ->whereNull('anexavel_id')
            ->where('arquivo', 'like', 'publicacoes/%');
        $linhas = $registros->count();

        if ($aplicar) {
            $registros->forceDelete();
            $this->info("{$total} arquivo(s) e {$linhas} registro(s) apagados.");

            return self::SUCCESS;
        }

        $this->info("{$total} arquivo(s) e {$linhas} registro(s) órfãos. Nada foi apagado; confira a lista e use --apply para apagar.");

        return self::SUCCESS;
    }
}
