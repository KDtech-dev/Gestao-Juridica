<?php

namespace App\Services;

use App\Models\Compromisso;
use App\Support\TransacaoComArquivos;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

class CompromissoService
{
    public function listar(
        bool $somenteDoUsuario = false,
        ?string $periodo = null,
        array $filtros = [],
    ) {
        $hoje = CarbonImmutable::today();
        $query = Compromisso::query()
            ->with('criador')
            ->orderBy('data')
            ->orderBy('hora');

        if ($somenteDoUsuario) {
            $query->where('user_id', Auth::id());
        }

        if (! empty($filtros['responsavel_id'])) {
            $query->where('user_id', $filtros['responsavel_id']);
        }

        if (! empty($filtros['status'])) {
            $query->where('status', $filtros['status']);
        }

        if ($periodo) {
            $query->where('status', '!=', 'CANCELADO');
            $this->aplicarFiltroPeriodo($query, $periodo, $hoje);
        }

        return $query->get();
    }

    public function buscar(Compromisso $compromisso): Compromisso
    {
        return $compromisso->fresh('criador');
    }

    private function aplicarFiltroPeriodo($query, string $periodo, CarbonImmutable $hoje): void
    {
        if ($periodo === 'today') {
            $query->whereDate('data', $hoje->toDateString());

            return;
        }

        if ($periodo === 'week') {
            $query->whereBetween('data', [
                $hoje->toDateString(),
                $hoje->endOfWeek()->toDateString(),
            ]);

            return;
        }

        if ($periodo === 'month') {
            $query->whereBetween('data', [
                $hoje->toDateString(),
                $hoje->endOfMonth()->toDateString(),
            ]);

            return;
        }

        if ($periodo === 'upcoming') {
            $query->whereDate('data', '>=', $hoje->toDateString());
        }
    }

    public function criar(array $dados): Compromisso
    {
        unset($dados['starts_at'], $dados['startsAt']);
        $dados['user_id'] = $dados['user_id'] ?? Auth::id();

        return TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos) use ($dados) {
            if (($dados['anexo'] ?? null) instanceof UploadedFile) {
                $dados['anexo'] = $arquivos->guardar($dados['anexo'], 'compromissos', 'local');
            }

            $compromisso = Compromisso::create($dados);
            app(NotificacaoService::class)->registrarCompromissoCriado($compromisso);

            return $compromisso;
        });
    }

    public function atualizar(Compromisso $compromisso, array $dados): Compromisso
    {
        unset($dados['starts_at'], $dados['startsAt']);

        return TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos) use ($compromisso, $dados) {
            if (($dados['anexo'] ?? null) instanceof UploadedFile) {
                $arquivos->apagar($compromisso->anexo, 'local', 'public');
                $dados['anexo'] = $arquivos->guardar($dados['anexo'], 'compromissos', 'local');
            }

            $compromisso->update($dados);
            app(NotificacaoService::class)->sincronizarCompromissoAtualizado($compromisso);

            return $compromisso;
        });
    }

    public function deletar(Compromisso $compromisso): void
    {
        TransacaoComArquivos::executar(function (TransacaoComArquivos $arquivos) use ($compromisso): void {
            app(NotificacaoService::class)->removerNotificacoesDoCompromisso($compromisso);
            $arquivos->apagar($compromisso->anexo, 'local', 'public');
            $compromisso->delete();
        });
    }
}
