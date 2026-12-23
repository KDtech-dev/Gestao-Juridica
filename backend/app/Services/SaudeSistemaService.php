<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class SaudeSistemaService
{
    public const CHAVE_AGENDADOR = 'operacao:agendador';

    public function registrarAgendador(): void
    {
        Cache::put(self::CHAVE_AGENDADOR, now()->timestamp, now()->addDay());
    }

    public function verificar(bool $comHttp = true): array
    {
        $verificacoes = [
            'banco' => fn () => $this->banco(),
            'agendador' => fn () => $this->agendador(),
            'filas' => fn () => $this->filas(),
            'falhas' => fn () => $this->falhas(),
            'backup' => fn () => $this->backup(),
            'disco' => fn () => $this->disco(),
        ];

        if ($comHttp) {
            $verificacoes['api'] = fn () => $this->endereco(config('app.url').'/up');
            $verificacoes['site'] = fn () => $this->endereco(config('app.frontend_url').'/login');
        }

        return array_map(function (callable $verificacao) {
            try {
                return $verificacao();
            } catch (Throwable $erro) {
                return 'não foi possível verificar ('.class_basename($erro).')';
            }
        }, $verificacoes);
    }

    private function banco(): ?string
    {
        DB::select('select 1');

        return null;
    }

    private function agendador(): ?string
    {
        $ultimo = Cache::get(self::CHAVE_AGENDADOR);

        if ($ultimo === null) {
            return 'nenhuma execução registrada';
        }

        $minutos = intdiv(now()->timestamp - (int) $ultimo, 60);

        return $minutos > 5 ? "parado há {$minutos} minutos" : null;
    }

    private function filas(): ?string
    {
        $problemas = [];

        foreach (config('operacao.fila_max_minutos') as $fila => $limite) {
            $maisAntigo = DB::table('jobs')->where('queue', $fila)->whereNull('reserved_at')->min('available_at');
            $minutos = $maisAntigo === null ? 0 : intdiv(now()->timestamp - (int) $maisAntigo, 60);

            if ($minutos > $limite) {
                $problemas[] = "{$fila} com job esperando há {$minutos} minutos";
            }
        }

        return $problemas === [] ? null : implode('; ', $problemas);
    }

    private function falhas(): ?string
    {
        $total = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return $total > 0 ? "{$total} job(s) com falha nas últimas 24 horas" : null;
    }

    private function backup(): ?string
    {
        $pasta = config('operacao.backup_dir');

        if (! is_string($pasta) || $pasta === '') {
            return 'BACKUP_DIR não definido';
        }

        $completos = array_map('dirname', glob(rtrim($pasta, '/').'/[0-9]*_[0-9]*/SHA256SUMS') ?: []);

        if ($completos === []) {
            return 'nenhum backup completo encontrado';
        }

        sort($completos);
        $data = CarbonImmutable::createFromFormat('Y-m-d_His', basename((string) end($completos)), 'UTC');
        $horas = intdiv(now()->timestamp - $data->timestamp, 3600);

        return $horas > config('operacao.backup_max_horas') ? "o último backup tem {$horas} horas" : null;
    }

    private function disco(): ?string
    {
        $livre = (int) floor(disk_free_space(storage_path()) / disk_total_space(storage_path()) * 100);

        return $livre < config('operacao.disco_min_percentual') ? "só {$livre}% livre" : null;
    }

    private function endereco(string $url): ?string
    {
        $resposta = Http::timeout(5)->get($url);

        return $resposta->successful() ? null : "respondeu {$resposta->status()}";
    }
}
