<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusCompromisso;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompromissoRequest;
use App\Http\Requests\UpdateCompromissoRequest;
use App\Http\Resources\CompromissoResource;
use App\Models\Compromisso;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CompromissoService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompromissoController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected CompromissoService $service
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'responsavel_id' => ['sometimes', 'nullable', 'uuid'],
            'status' => ['sometimes', 'nullable', Rule::enum(StatusCompromisso::class)],
        ]);
        $somenteDoUsuario = $request->query('visao') === 'pessoal';
        $periodo = $request->query('periodo');
        $periodo = in_array($periodo, ['today', 'week', 'month', 'upcoming'], true)
            ? $periodo
            : null;

        return response()->json([
            'success' => true,
            'data' => CompromissoResource::collection(
                $this->service->listar($somenteDoUsuario, $periodo, $filtros)
            ),
        ]);
    }

    public function responsaveis(Request $request): JsonResponse
    {
        $incluir = $request->validate([
            'incluir' => ['sometimes', 'nullable', 'uuid'],
        ])['incluir'] ?? null;

        return response()->json([
            'success' => true,
            'data' => User::query()
                ->where(fn ($query) => $query->whereNull('desativado_em')->when($incluir, fn ($query) => $query->orWhere('id', $incluir)))
                ->orderBy('name')
                ->get(['id', 'name', 'desativado_em'])
                ->map(fn (User $user) => $user->estaDesativado()
                    ? ['id' => $user->id, 'name' => $user->name, 'desativado' => true]
                    : ['id' => $user->id, 'name' => $user->name])
                ->values(),
        ]);
    }

    public function store(
        StoreCompromissoRequest $request
    ): JsonResponse {
        $compromisso = $this->service
            ->criar($request->validated());

        return response()->json([
            'success' => true,
            'data' => new CompromissoResource($compromisso),
        ]);
    }

    public function show(Compromisso $compromisso): JsonResponse
    {
        $compromisso = $this->service->buscar($compromisso);

        return response()->json([
            'success' => true,
            'data' => new CompromissoResource($compromisso),
        ]);
    }

    public function visualizarAnexo(Compromisso $compromisso): StreamedResponse
    {
        return $this->responderAnexo($compromisso, 'inline');
    }

    public function downloadAnexo(Compromisso $compromisso): StreamedResponse
    {
        return $this->responderAnexo($compromisso, 'attachment');
    }

    private function responderAnexo(
        Compromisso $compromisso,
        string $disposition,
    ): StreamedResponse {
        $path = $compromisso->anexo;

        abort_unless(
            $path &&
                str_starts_with($path, 'compromissos/') &&
                Storage::disk('local')->exists($path),
            404,
        );

        app(ActivityLogger::class)->record(
            $disposition === 'inline' ? 'attachment_viewed' : 'attachment_downloaded',
            'appointments',
            $compromisso,
        );

        $name = basename($path);
        $mime = Storage::disk('local')->mimeType($path) ?: 'application/octet-stream';

        return Storage::disk('local')->response($path, $name, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.addslashes($name).'"',
        ]);
    }

    public function update(
        UpdateCompromissoRequest $request,
        Compromisso $compromisso
    ): JsonResponse {
        $this->authorize('update', $compromisso);

        $compromisso = $this->service
            ->atualizar(
                $compromisso,
                $request->validated()
            );

        return response()->json([
            'success' => true,
            'data' => new CompromissoResource($compromisso),
        ]);
    }

    public function destroy(
        Compromisso $compromisso
    ): JsonResponse {
        $this->authorize('delete', $compromisso);

        $this->service->deletar($compromisso);

        return response()->json([
            'success' => true,
        ]);
    }
}
