<?php

namespace App\Jobs;

use App\Exceptions\DjenIndisponivelException;
use App\Exceptions\DjenPageLimitReachedException;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use App\Services\AlertasSistemaService;
use App\Services\DjenService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

class SyncDjenRunJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 1800;

    public const HORAS_MAXIMAS_EXECUTANDO = 2;

    public const HORAS_MAXIMAS_NA_FILA = 24;

    public function __construct(public readonly string $runId) {}

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(DjenService $service): void
    {
        $run = DjenSyncRun::query()->findOrFail($this->runId);
        if ($run->status === DjenSyncRun::STATUS_COMPLETED || $run->error_code === DjenSyncRun::ERRO_EXPIRADA) {
            return;
        }

        $run->forceFill([
            'status' => DjenSyncRun::STATUS_RUNNING,
            'started_at' => $run->started_at ?? now(),
            'completed_at' => null,
            'last_error' => null,
            'error_code' => null,
            'pages_completed' => 0,
            'items_processed' => 0,
            'items_created' => 0,
            'items_updated' => 0,
        ])->save();

        $progress = static function (array $stats) use ($run): void {
            $run->forceFill($stats)->save();
        };
        $from = Carbon::parse($run->from_date)->startOfDay();

        try {
            if ($run->target_type === 'caso') {
                $caso = Caso::query()->findOrFail($run->target_id);
                $service->sincronizarCaso($caso, $from, $progress);
            } elseif ($run->target_type === 'advogado') {
                $advogado = Advogado::query()->comUsuario()->find($run->target_id);
                if (! $advogado) {
                    self::registrarFalha($run, DjenSyncRun::ERRO_ADVOGADO_REMOVIDO, 'Advogado removido antes da sincronização.');

                    return;
                }
                $service->sincronizarAdvogado($advogado, $from, $progress);
            } else {
                throw new \InvalidArgumentException('Tipo de sincronização DJEN inválido.');
            }
        } catch (DjenPageLimitReachedException $exception) {
            self::registrarFalha($run, DjenSyncRun::ERRO_LIMITE_PAGINAS, $exception->getMessage());

            return;
        } catch (DjenIndisponivelException $exception) {
            if ($exception->temporaria) {
                throw $exception;
            }

            self::registrarFalha($run, $exception->codigo, $exception->getMessage());

            return;
        }

        $run->forceFill([
            'status' => DjenSyncRun::STATUS_COMPLETED,
            'checkpoint_at' => now(),
            'completed_at' => now(),
            'last_error' => null,
            'error_code' => null,
        ])->save();
    }

    public function failed(Throwable $exception): void
    {
        $run = DjenSyncRun::query()->find($this->runId);

        if (! $run) {
            return;
        }

        $codigo = match (true) {
            $exception instanceof DjenIndisponivelException => $exception->codigo,
            $exception instanceof ConnectionException => DjenSyncRun::ERRO_INDISPONIVEL,
            $exception instanceof DjenPageLimitReachedException => DjenSyncRun::ERRO_LIMITE_PAGINAS,
            default => DjenSyncRun::ERRO_DESCONHECIDO,
        };

        self::registrarFalha($run, $codigo, $exception->getMessage());
    }

    public static function registrarFalha(DjenSyncRun $run, string $codigo, string $mensagem): void
    {
        $run->forceFill([
            'status' => DjenSyncRun::STATUS_FAILED,
            'completed_at' => now(),
            'last_error' => Str::limit($mensagem, 2000, ''),
            'error_code' => $codigo,
        ])->save();

        if ($codigo !== DjenSyncRun::ERRO_ADVOGADO_REMOVIDO) {
            app(AlertasSistemaService::class)->falhaDjen($run);
        }
    }
}
