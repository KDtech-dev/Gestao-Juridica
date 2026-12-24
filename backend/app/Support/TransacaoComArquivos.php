<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class TransacaoComArquivos
{
    private array $novos = [];

    private bool $confirmada = false;

    public static function executar(Closure $operacao): mixed
    {
        $arquivos = new self;

        try {
            return DB::transaction(function () use ($operacao, $arquivos) {
                DB::afterCommit(function () use ($arquivos): void {
                    $arquivos->confirmada = true;
                });

                return $operacao($arquivos);
            });
        } catch (Throwable $exception) {
            foreach ($arquivos->confirmada ? [] : $arquivos->novos as [$disco, $caminho]) {
                Storage::disk($disco)->delete($caminho);
            }

            throw $exception;
        }
    }

    public function guardar(UploadedFile $arquivo, string $pasta, string $disco): string
    {
        $caminho = $arquivo->store($pasta, $disco);
        $this->novos[] = [$disco, $caminho];

        return $caminho;
    }

    public function gravar(string $disco, string $caminho, string $conteudo): string
    {
        if (! Storage::disk($disco)->exists($caminho)) {
            $this->novos[] = [$disco, $caminho];
        }

        Storage::disk($disco)->put($caminho, $conteudo);

        return $caminho;
    }

    public function apagar(?string $caminho, string ...$discos): void
    {
        if (! $caminho) {
            return;
        }

        DB::afterCommit(function () use ($caminho, $discos): void {
            foreach ($discos as $disco) {
                Storage::disk($disco)->delete($caminho);
            }
        });
    }
}
