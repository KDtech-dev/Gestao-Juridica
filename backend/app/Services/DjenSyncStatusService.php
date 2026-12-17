<?php

namespace App\Services;

use App\Models\Advogado;
use App\Models\Caso;
use App\Models\DjenSyncRun;
use Illuminate\Support\Collection;

class DjenSyncStatusService
{
    public function resumo(): array
    {
        $ultima = DjenSyncRun::query()
            ->where('status', DjenSyncRun::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->latest('completed_at')
            ->first();

        $falhas = DjenSyncRun::query()
            ->where('status', DjenSyncRun::STATUS_FAILED)
            ->where('completed_at', '>=', now()->subDays(7))
            ->latest('completed_at')
            ->limit(20)
            ->get();

        $execucoes = $ultima ? $falhas->concat([$ultima]) : $falhas;
        $casos = Caso::withTrashed()
            ->whereIn('id', $execucoes->where('target_type', 'caso')->pluck('target_id'))
            ->get()
            ->keyBy('id');
        $advogados = Advogado::with('user')
            ->whereIn('id', $execucoes->where('target_type', 'advogado')->pluck('target_id'))
            ->get()
            ->keyBy('id');

        return [
            'ultima_concluida' => $ultima ? [
                'id' => $ultima->id,
                ...$this->alvo($ultima, $casos, $advogados),
                'concluida_em' => $ultima->completed_at->toISOString(),
                'itens_criados' => (int) $ultima->items_created,
            ] : null,
            'falhas' => $falhas->map(fn (DjenSyncRun $run) => [
                'id' => $run->id,
                ...$this->alvo($run, $casos, $advogados),
                'codigo' => $run->error_code ?? DjenSyncRun::ERRO_DESCONHECIDO,
                'ocorrida_em' => $run->completed_at?->toISOString(),
            ])->values()->all(),
            'em_andamento' => DjenSyncRun::query()
                ->whereIn('status', [DjenSyncRun::STATUS_QUEUED, DjenSyncRun::STATUS_RUNNING])
                ->count(),
        ];
    }

    private function alvo(DjenSyncRun $run, Collection $casos, Collection $advogados): array
    {
        if ($run->target_type === 'caso') {
            $caso = $casos->get($run->target_id);

            return [
                'alvo_tipo' => 'caso',
                'alvo' => $caso?->numero_processo ?? $run->target_key,
                'alvo_detalhe' => $caso?->titulo,
                'caso_id' => $caso && ! $caso->trashed() ? $caso->id : null,
            ];
        }

        $advogado = $advogados->get($run->target_id);

        return [
            'alvo_tipo' => 'advogado',
            'alvo' => $advogado?->user?->name,
            'alvo_detalhe' => $advogado
                ? DjenSyncRun::chaveDoAdvogado($advogado->oab_numero, $advogado->oab_uf)
                : $run->target_key,
            'caso_id' => null,
        ];
    }
}
