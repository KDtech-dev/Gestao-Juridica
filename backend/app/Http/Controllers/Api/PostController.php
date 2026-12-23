<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusPublicacao;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicacaoPublicaResource;
use App\Models\Anexo;
use App\Services\PublicacaoService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PostController extends Controller
{
    public function __construct(
        protected PublicacaoService $service
    ) {}

    public function index()
    {
        return response()->json([
            'success' => true,
            'data'    => PublicacaoPublicaResource::collection($this->service->getPublicacoesPublicas()),
        ]);
    }

    public function show(string $id)
    {
        return response()->json([
            'success' => true,
            'data'    => new PublicacaoPublicaResource($this->service->getPublicacaoPublicaById($id)),
        ]);
    }

    public function anexo(string $post, string $anexo): StreamedResponse
    {
        return $this->responderAnexo($post, $anexo, 'inline');
    }

    public function anexoDownload(string $post, string $anexo): StreamedResponse
    {
        return $this->responderAnexo($post, $anexo, 'attachment');
    }

    private function responderAnexo(string $post, string $uuid, string $disposicao): StreamedResponse
    {
        $anexo = Anexo::with('publicacao')->where('uuid', $uuid)->firstOrFail();

        abort_unless(
            $anexo->arquivo
                && $anexo->publicacao?->id === $post
                && $anexo->publicacao->status === StatusPublicacao::PUBLICADO,
            404
        );

        $disco = Storage::disk($anexo->disco());
        abort_unless($disco->exists($anexo->arquivo), 404);

        return $disco->response($anexo->arquivo, $anexo->nome_arquivo, [
            'Content-Disposition' => $disposicao.'; filename="'.addslashes($anexo->nome_arquivo).'"',
        ]);
    }
}
