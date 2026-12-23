<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AdvogadoSemOabException;
use App\Exceptions\CasoSemNumeroProcessoException;
use App\Exceptions\DjenIndisponivelException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ComunicacaoDjenResource;
use App\Http\Resources\DjenSyncRunResource;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\ComunicacaoDjen;
use App\Models\DjenSyncRun;
use App\Services\ActivityLogger;
use App\Services\DjenSyncCoordinator;
use App\Services\DjenSyncStatusService;
use App\Services\ResponseService;
use Illuminate\Http\Request;

class ComunicacaoDjenController extends Controller
{
    public function __construct(private DjenSyncCoordinator $syncCoordinator) {}

    public function index(Request $request)
    {
        $filtros = $request->validate([
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'caso_id' => ['sometimes', 'uuid', 'exists:casos,id'],
            'sigla_tribunal' => ['sometimes', 'string', 'max:20'],
            'data_inicio' => ['sometimes', 'date'],
            'data_fim' => ['sometimes', 'date', 'after_or_equal:data_inicio'],
            'somente_nao_lidas' => ['sometimes', 'boolean'],
            'sem_caso' => ['sometimes', 'boolean'],
        ]);
        $query = ComunicacaoDjen::query()->with('caso')->latest('data_disponibilizacao');

        if ($request->boolean('somente_nao_lidas')) {
            $query->whereNull('lida_em');
        }

        if ($request->boolean('sem_caso')) {
            $query->whereNull('caso_id');
        }

        if ($request->filled('caso_id')) {
            $query->where('caso_id', $request->string('caso_id'));
        }

        if ($request->filled('sigla_tribunal')) {
            $query->where('sigla_tribunal', $request->string('sigla_tribunal'));
        }

        if ($request->filled('data_inicio')) {
            $query->whereDate('data_disponibilizacao', '>=', $request->date('data_inicio'));
        }

        if ($request->filled('data_fim')) {
            $query->whereDate('data_disponibilizacao', '<=', $request->date('data_fim'));
        }

        $comunicacoes = $query->paginate($filtros['por_pagina'] ?? 20);

        return ResponseService::success([
                'items' => ComunicacaoDjenResource::collection($comunicacoes)->resolve($request),
                'pagination' => [
                    'current_page' => $comunicacoes->currentPage(),
                    'per_page' => $comunicacoes->perPage(),
                    'last_page' => $comunicacoes->lastPage(),
                    'total' => $comunicacoes->total(),
                ],
            ]);
    }

    public function show(ComunicacaoDjen $comunicacaoDjen)
    {
        $comunicacaoDjen->load('caso');

        return ResponseService::success(new ComunicacaoDjenResource($comunicacaoDjen));
    }

    public function marcarLida(ComunicacaoDjen $comunicacaoDjen)
    {
        $comunicacaoDjen->update(['lida_em' => now()]);

        return ResponseService::success(new ComunicacaoDjenResource($comunicacaoDjen));
    }

    public function vincular(Request $request, ComunicacaoDjen $comunicacaoDjen)
    {
        $request->validate(['caso_id' => ['required', 'uuid', 'exists:casos,id']]);

        $comunicacaoDjen->update(['caso_id' => $request->string('caso_id')]);
        app(ActivityLogger::class)->record('djen_linked', 'djen', $comunicacaoDjen, details: ['caso_id' => (string) $request->string('caso_id')]);

        return ResponseService::success(new ComunicacaoDjenResource($comunicacaoDjen->load('caso')));
    }

    public function sincronizarCaso(Caso $caso, Request $request)
    {
        try {
            [$run, $created] = $this->syncCoordinator->enqueue($caso, $request->user());

            return ResponseService::success(
                new DjenSyncRunResource($run),
                $created ? 'Sincronização adicionada à fila.' : 'Já existe uma sincronização em andamento para este caso.',
                $created ? 202 : 200,
            );
        } catch (CasoSemNumeroProcessoException|DjenIndisponivelException $e) {
            return ResponseService::error($e->getMessage(), 422);
        }
    }

    public function sincronizarAdvogado(Advogado $advogado, Request $request)
    {
        abort_unless($advogado->user()->exists(), 404);

        if ($advogado->user->estaDesativado()) {
            return ResponseService::error('internal.djen.errors.lawyerInactive', 422);
        }

        try {
            [$run, $created] = $this->syncCoordinator->enqueue($advogado, $request->user());

            return ResponseService::success(
                new DjenSyncRunResource($run),
                $created ? 'Sincronização adicionada à fila.' : 'Já existe uma sincronização em andamento para este advogado.',
                $created ? 202 : 200,
            );
        } catch (AdvogadoSemOabException|DjenIndisponivelException $e) {
            return ResponseService::error($e->getMessage(), 422);
        }
    }

    public function resumoSincronizacao(DjenSyncStatusService $status)
    {
        return ResponseService::success($status->resumo());
    }

    public function syncRun(DjenSyncRun $djenSyncRun, Request $request)
    {
        abort_unless(
            $request->user()->hasRole('admin') || $djenSyncRun->initiated_by === $request->user()->id,
            403,
        );

        return ResponseService::success(new DjenSyncRunResource($djenSyncRun));
    }
}
