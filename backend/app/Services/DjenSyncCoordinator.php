<?php

namespace App\Services;

use App\Exceptions\AdvogadoSemOabException;
use App\Exceptions\CasoSemNumeroProcessoException;
use App\Jobs\SyncDjenRunJob;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class DjenSyncCoordinator
{
    public function enqueue(Model $target, ?User $actor = null, bool $retroativo = false): array
    {
        [$type, $key] = match (true) {
            $target instanceof Caso => ['caso', DjenSyncRun::chaveDoCaso($target->numero_processo_limpo)],
            $target instanceof Advogado => ['advogado', DjenSyncRun::chaveDoAdvogado($target->oab_numero, $target->oab_uf)],
            default => throw new \InvalidArgumentException('Tipo de destino DJEN inválido.'),
        };

        $active = DjenSyncRun::query()
            ->where('target_type', $type)
            ->where('target_id', (string) $target->getKey())
            ->whereIn('status', [DjenSyncRun::STATUS_QUEUED, DjenSyncRun::STATUS_RUNNING])
            ->latest('created_at')
            ->first();

        if ($active && ! $this->expirou($active)) {
            return [$active, false];
        }

        if ($active) {
            SyncDjenRunJob::registrarFalha($active, DjenSyncRun::ERRO_EXPIRADA, 'A sincronização passou do tempo máximo sem terminar.');
        }

        if ($target instanceof Caso && ! $target->numero_processo_limpo) {
            throw new CasoSemNumeroProcessoException;
        }

        if ($target instanceof Advogado && (! preg_replace('/\D/', '', (string) $target->oab_numero) || ! $target->oab_uf)) {
            throw new AdvogadoSemOabException;
        }

        $run = DjenSyncRun::query()->create([
            'target_type' => $type,
            'target_id' => (string) $target->getKey(),
            'target_key' => $key,
            'initiated_by' => $actor?->id,
            'status' => DjenSyncRun::STATUS_QUEUED,
            'from_date' => $retroativo
                ? $this->backfillDate()
                : $this->checkpointDate($type, (string) $target->getKey(), (string) $key),
        ]);

        SyncDjenRunJob::dispatch($run->id)->afterCommit()->onQueue('djen');

        return [$run->fresh(), true];
    }

    private function expirou(DjenSyncRun $run): bool
    {
        $horas = $run->status === DjenSyncRun::STATUS_RUNNING
            ? SyncDjenRunJob::HORAS_MAXIMAS_EXECUTANDO
            : SyncDjenRunJob::HORAS_MAXIMAS_NA_FILA;

        return $run->updated_at->lt(now()->subHours($horas));
    }

    private function checkpointDate(string $type, string $targetId, string $key): string
    {
        $checkpoint = DjenSyncRun::query()
            ->where('target_type', $type)
            ->where('target_id', $targetId)
            ->where(fn ($query) => $query->where('target_key', $key)->orWhereNull('target_key'))
            ->where('status', DjenSyncRun::STATUS_COMPLETED)
            ->whereNotNull('checkpoint_at')
            ->latest('checkpoint_at')
            ->value('checkpoint_at');

        return $checkpoint
            ? Carbon::parse($checkpoint)->subDays(3)->toDateString()
            : $this->backfillDate();
    }

    private function backfillDate(): string
    {
        return now()->subDays(max(1, (int) config('services.djen.backfill_days', 60)))->toDateString();
    }
}
