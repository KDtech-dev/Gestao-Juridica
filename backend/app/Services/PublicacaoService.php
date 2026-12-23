<?php

namespace App\Services;

use App\Enums\StatusPublicacao;
use App\Models\Anexo;
use App\Models\Publicacao;
use App\Support\TransacaoComArquivos;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Interfaces\ImageManagerInterface;

class PublicacaoService
{
    public function __construct(
        protected ImageManagerInterface $imageManager
    ) {}

    public function getPublicacoes(int $porPagina = 100): LengthAwarePaginator
    {
        return Publicacao::query()
            ->with(['categoria', 'anexos'])
            ->latest()
            ->orderBy('id')
            ->paginate($porPagina)
            ->through(fn (Publicacao $publicacao) => $publicacao->resumirConteudo());
    }

    public function getPublicacaoById(string $id)
    {
        return Publicacao::query()
            ->where('id', $id)
            ->with(['categoria', 'anexos'])
            ->firstOrFail();
    }

    public function getPublicacoesPublicas(int $porPagina = 100): LengthAwarePaginator
    {
        return $this->publicQuery()
            ->orderByDesc('publicado_em')
            ->orderBy('id')
            ->paginate($porPagina)
            ->through(fn (Publicacao $publicacao) => $publicacao->resumirConteudo());
    }

    public function getPublicacaoPublicaById(string $id)
    {
        return $this->publicQuery()
            ->where('id', $id)
            ->firstOrFail();
    }

    public function createPublicacao(array $data)
    {
        $imagem = $data['imagem'] ?? null;
        $anexos = $data['anexos'] ?? [];

        unset(
            $data['anexos'],
            $data['imagem'],
            $data['anexos_remover'],
            $data['imagem_caminho']
        );

        $data['user_id'] = Auth::id();
        $this->handlePublishedAt($data);

        $publicacao = TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos) use ($data, $imagem, $anexos) {
            $publicacao = Publicacao::create($data);

            if ($imagem instanceof UploadedFile) {
                $publicacao->update(['imagem_caminho' => $this->processImagem($imagem, $publicacao, $arquivos)]);
            }

            $this->storeAnexos($publicacao, $anexos, $arquivos);

            return $publicacao;
        });

        return $publicacao->fresh([
            'categoria',
            'user',
            'anexos',
        ]);
    }

    public function updatePublicacao(string $id, array $data)
    {
        $imagem = $data['imagem'] ?? null;
        $anexosNovos = $data['anexos'] ?? [];
        $anexosRemover = $data['anexos_remover'] ?? [];

        unset($data['anexos'], $data['imagem'], $data['anexos_remover'], $data['imagem_caminho']);

        $publicacao = Publicacao::query()
            ->findOrFail($id);

        $this->handlePublishedAt($data, $publicacao);

        TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos) use ($publicacao, $data, $imagem, $anexosNovos, $anexosRemover): void {
            if ($imagem instanceof UploadedFile) {
                $data['imagem_caminho'] = $this->processImagem($imagem, $publicacao, $arquivos);
            }

            $publicacao->update($data);
            $this->storeAnexos($publicacao, $anexosNovos, $arquivos);
            $this->removeAnexos($publicacao, $anexosRemover, $arquivos);
        });

        return $publicacao->fresh(['categoria', 'user', 'anexos']);
    }

    public function deletePublicacao(string $id)
    {
        $publicacao = Publicacao::query()
            ->where('id', $id)
            ->firstOrFail();

        DB::transaction(function () use ($publicacao): void {
            $publicacao->anexos()->withTrashed()->forceDelete();
            $publicacao->delete();
        });

        Storage::disk('local')->deleteDirectory("publicacoes/{$id}");
        Storage::disk('public')->deleteDirectory("publicacoes/{$id}");

        return true;
    }

    public function uploadBanner(
        Publicacao $publicacao,
        UploadedFile $imagem
    ): Publicacao {
        TransacaoComArquivos::executar(fn (TransacaoComArquivos $arquivos) => $publicacao->update([
            'imagem_caminho' => $this->processImagem($imagem, $publicacao, $arquivos),
        ]));

        return $publicacao->fresh([
            'categoria',
            'user',
            'anexos',
        ]);
    }

    public function uploadAnexo(
        Publicacao $publicacao,
        UploadedFile $arquivo
    ): Anexo {
        return TransacaoComArquivos::executar(
            fn (TransacaoComArquivos $arquivos) => $this->criarAnexo($publicacao, $arquivo, $arquivos)
        );
    }

    public function deleteAnexo(
        Publicacao $publicacao,
        Anexo $anexo
    ): void {
        abort_unless((string) $anexo->publicacao_id === (string) $publicacao->id, 404);

        TransacaoComArquivos::executar(fn (TransacaoComArquivos $arquivos) => $this->apagarAnexo($anexo, $arquivos));
    }

    private function publicQuery()
    {
        return Publicacao::query()
            ->select([
                'id',
                'titulo',
                'user_id',
                'categoria_id',
                'imagem_caminho',
                'autor',
                'resumo',
                'conteudo',
                'status',
                'publicado_em',
                'created_at',
                'updated_at',
            ])
            ->where('status', StatusPublicacao::PUBLICADO->value)
            ->with(['categoria', 'anexos']);
    }

    private function handlePublishedAt(
        array &$data,
        ?Publicacao $publicacao = null
    ): void {
        $status = $data['status'] ?? $publicacao?->status?->value;

        if (
            $status === StatusPublicacao::PUBLICADO->value
            && empty($data['publicado_em'])
            && empty($publicacao?->publicado_em)
        ) {
            $data['publicado_em'] = now();
        }

        if (
            in_array($status, [
                StatusPublicacao::RASCUNHO->value,
                StatusPublicacao::ARQUIVADO->value,
            ])
        ) {
            $data['publicado_em'] = null;
        }
    }

    private function storeAnexos(Publicacao $publicacao, array $anexos, TransacaoComArquivos $arquivos): void
    {
        foreach ($anexos as $anexo) {
            if ($anexo instanceof UploadedFile) {
                $this->criarAnexo($publicacao, $anexo, $arquivos);
            }
        }
    }

    private function criarAnexo(Publicacao $publicacao, UploadedFile $arquivo, TransacaoComArquivos $arquivos): Anexo
    {
        return $publicacao->anexos()->create([
            'descricao' => 'Anexo da publicação',
            'arquivo' => $arquivos->guardar($arquivo, "publicacoes/{$publicacao->id}/anexos", 'local'),
            'nome_arquivo' => $arquivo->getClientOriginalName(),
        ]);
    }

    private function removeAnexos(Publicacao $publicacao, array $anexoIds, TransacaoComArquivos $arquivos): void
    {
        $publicacao->anexos()
            ->whereIn('uuid', $anexoIds)
            ->get()
            ->each(fn (Anexo $anexo) => $this->apagarAnexo($anexo, $arquivos));
    }

    private function apagarAnexo(Anexo $anexo, TransacaoComArquivos $arquivos): void
    {
        $arquivos->apagar($anexo->arquivo, 'local', 'public');
        $anexo->delete();
    }

    private function processImagem(UploadedFile $imagem, Publicacao $publicacao, TransacaoComArquivos $arquivos): string
    {
        $encoded = (string) $this->imageManager
            ->decode(file_get_contents($imagem->getRealPath()))
            ->scale(width: 1600)
            ->encode(new JpegEncoder(quality: 82));

        $pasta = "publicacoes/{$publicacao->id}/";
        $caminho = $pasta.'banner/'.sha1($encoded).'.jpg';
        $antigo = (string) $publicacao->imagem_caminho;

        if ($antigo !== $caminho && str_starts_with($antigo, $pasta)) {
            $arquivos->apagar($antigo, 'public');
        }

        return $arquivos->gravar('public', $caminho, $encoded);
    }
}
