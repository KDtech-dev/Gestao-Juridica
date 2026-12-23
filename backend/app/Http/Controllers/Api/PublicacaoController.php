<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePublicacaoRequest;
use App\Http\Requests\UpdatePublicacaoRequest;
use App\Http\Resources\AnexoResource;
use App\Http\Resources\PublicacaoResource;
use App\Models\Anexo;
use App\Models\Publicacao;
use App\Services\PublicacaoService;
use Illuminate\Http\Request;

class PublicacaoController extends Controller
{
    public function __construct(
        protected PublicacaoService $service
    ) {}

    public function index(Request $request)
    {
        $filtros = $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $publicacoes = $this->service->getPublicacoes((int) ($filtros['per_page'] ?? 100));

        return response()->json([
            'success' => true,
            'data' => PublicacaoResource::collection($publicacoes->items()),
            'meta' => $this->metaDePaginacao($publicacoes),
        ]);
    }

    public function show(string $id)
    {
        return response()->json([
            'success' => true,
            'data'    => new PublicacaoResource($this->service->getPublicacaoById($id)),
        ]);
    }

    public function store(StorePublicacaoRequest $request)
    {
        return response()->json([
            'success' => true,
            'data'    => new PublicacaoResource($this->service->createPublicacao($request->validated())),
        ], 201);
    }

    public function update(UpdatePublicacaoRequest $request, string $id)
    {
        $publicacao = $this->service->updatePublicacao(
            $id,
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'data'    => new PublicacaoResource($publicacao),
        ]);
    }
    public function destroy(string $id)
    {
        $this->service->deletePublicacao($id);
        return response()->json([
            'success' => true,
            'data'    => null,
        ]);
    }

    public function indexAnexos(Publicacao $publicacao)
    {
        abort_unless($publicacao->user_id === auth()->id(), 404);

        return response()->json([
            'success' => true,
            'data' => AnexoResource::collection($publicacao->anexos),
        ]);
    }

    public function storeAnexo(
        Request $request,
        Publicacao $publicacao
    ) {
        $request->validate([
            'arquivo' => 'required|file|mimes:doc,docx,jpg,jpeg,png|max:10240',
        ]);

        $anexo = $this->service->uploadAnexo(
            $publicacao,
            $request->file('arquivo')
        );

        return response()->json([
            'success' => true,
            'data' => new AnexoResource($anexo),
        ], 201);
    }

    public function destroyAnexo(
        Publicacao $publicacao,
        Anexo $anexo
    ) {
        $this->service->deleteAnexo(
            $publicacao,
            $anexo
        );

        return response()->json([
            'success' => true,
            'data' => null,
        ]);
    }

    public function storeBanner(
        Request $request,
        Publicacao $publicacao
    ) {
        $request->validate([
            'imagem' => 'required|image|max:10240|dimensions:max_width=5000,max_height=5000',
        ], ['imagem.dimensions' => 'validation.imagem.dimensions']);

        $publicacao = $this->service->uploadBanner(
            $publicacao,
            $request->file('imagem')
        );

        return response()->json([
            'success' => true,
            'data' => new PublicacaoResource($publicacao),
        ]);
    }
}
