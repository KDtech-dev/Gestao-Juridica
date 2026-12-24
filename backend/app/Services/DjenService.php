<?php

namespace App\Services;

use App\Exceptions\AdvogadoSemOabException;
use App\Exceptions\CasoSemNumeroProcessoException;
use App\Exceptions\DjenPageLimitReachedException;
use App\Helpers\NumeroCnj;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\ComunicacaoDjen;
use App\Services\Djen\DjenClient;
use App\Services\Djen\LimpadorTextoDjen;
use App\Services\Djen\ProgressoSincronizacao;
use Carbon\Carbon;

class DjenService
{
    private const SUFIXOS_OAB = ['', 'A', 'B', 'O'];

    public function __construct(private DjenClient $client, private LimpadorTextoDjen $limpador) {}

    public function sincronizarCaso(Caso $caso, ?Carbon $desde = null, ?callable $onPage = null): int
    {
        $numero = $caso->numero_processo_limpo;

        if (! $numero) {
            throw new CasoSemNumeroProcessoException;
        }

        $filtros = array_filter([
            'numeroProcesso' => $numero,
            'siglaTribunal' => NumeroCnj::siglaTribunal($numero),
            'itensPorPagina' => config('services.djen.per_page'),
        ]);

        $progresso = new ProgressoSincronizacao($onPage !== null ? $onPage(...) : null);
        $this->buscarDesde($filtros, $desde, $caso, $progresso);

        return $progresso->total();
    }

    private function buscarDesde(array $filtros, ?Carbon $desde, ?Caso $caso, ProgressoSincronizacao $progresso): void
    {
        if (! $desde) {
            $this->buscar($filtros, null, null, $caso, $progresso);

            return;
        }

        $inicio = $desde->copy()->startOfDay();
        $fim = Carbon::today();

        $this->buscar($filtros, $inicio, $fim->greaterThan($inicio) ? $fim : $inicio->copy(), $caso, $progresso);
    }

    private function buscar(array $filtros, ?Carbon $inicio, ?Carbon $fim, ?Caso $caso, ProgressoSincronizacao $progresso): void
    {
        $porPagina = max(1, (int) config('services.djen.per_page'));
        $limitePaginas = max(1, (int) config('services.djen.max_pages', 20));
        $periodo = $inicio && $fim ? [
            'dataDisponibilizacaoInicio' => $inicio->format('Y-m-d'),
            'dataDisponibilizacaoFim' => $fim->format('Y-m-d'),
        ] : [];

        for ($pagina = 1; $pagina <= $limitePaginas; $pagina++) {
            $resposta = $this->client->consultar($filtros + $periodo + ['pagina' => $pagina]);

            if ($pagina === 1 && isset($resposta['count']) && (int) ceil((int) $resposta['count'] / $porPagina) > $limitePaginas) {
                $this->dividir($filtros, $inicio, $fim, $caso, $progresso, $limitePaginas);

                return;
            }

            $itens = $resposta['items'] ?? [];

            foreach ($itens as $item) {
                $this->gravarUmaVez($item, $caso, $progresso);
            }

            $progresso->paginaConcluida();

            if (count($itens) < $porPagina) {
                return;
            }

            if ($pagina === $limitePaginas) {
                $this->dividir($filtros, $inicio, $fim, $caso, $progresso, $limitePaginas);

                return;
            }

            $this->waitBetweenRequests();
        }
    }

    private function dividir(array $filtros, ?Carbon $inicio, ?Carbon $fim, ?Caso $caso, ProgressoSincronizacao $progresso, int $limitePaginas): void
    {
        if (! $inicio || ! $fim || $inicio->isSameDay($fim)) {
            throw DjenPageLimitReachedException::forLimit($limitePaginas, $inicio?->format('Y-m-d'));
        }

        $meio = $inicio->copy()->addDays(intdiv((int) $inicio->diffInDays($fim), 2));

        $this->waitBetweenRequests();
        $this->buscar($filtros, $inicio, $meio, $caso, $progresso);
        $this->waitBetweenRequests();
        $this->buscar($filtros, $meio->copy()->addDay(), $fim, $caso, $progresso);
    }

    private function gravarUmaVez(array $item, ?Caso $caso, ProgressoSincronizacao $progresso): void
    {
        $djenId = (string) ($item['id'] ?? $item['hash']);

        if ($progresso->jaVisto($djenId)) {
            return;
        }

        $progresso->registrar($djenId, $this->gravar($item, $caso)->wasRecentlyCreated);
    }

    private function gravar(array $item, ?Caso $caso): ComunicacaoDjen
    {
        $dados = $this->mapear($item);

        $casoId = $caso?->id
            ?? ($dados['numero_processo']
                ? Caso::where('numero_processo_limpo', $dados['numero_processo'])->value('id')
                : null);

        if ($casoId) {
            $dados['caso_id'] = $casoId;
        }

        return ComunicacaoDjen::withTrashed()->updateOrCreate(
            ['djen_id' => $dados['djen_id']],
            $dados
        );
    }

    private function mapear(array $item): array
    {
        return [
            'djen_id' => (string) ($item['id'] ?? $item['hash']),
            'numero_processo' => NumeroCnj::limpar($item['numero_processo'] ?? $item['numeroprocessocommascara'] ?? null),
            'sigla_tribunal' => $this->cortar($item['siglaTribunal'] ?? null, 20),
            'nome_orgao' => $this->cortar($item['nomeOrgao'] ?? null, 255),
            'tipo_comunicacao' => $this->cortar($item['tipoComunicacao'] ?? null, 255),
            'data_disponibilizacao' => $this->parseData($item['data_disponibilizacao'] ?? $item['datadisponibilizacao'] ?? null),
            'texto' => $item['texto'] ?? null,
            'texto_limpo' => $this->limpador->limpar($item['texto'] ?? null),
            'link' => $this->cortar($item['link'] ?? null, 10000),
            'status_djen' => $this->cortar($item['status'] ?? null, 50),
            'motivo_cancelamento' => $this->cortar($item['motivo_cancelamento'] ?? null, 10000),
            'data_cancelamento' => $this->parseData($item['data_cancelamento'] ?? null),
            'payload' => $item,
        ];
    }

    private function cortar(mixed $valor, int $limite): ?string
    {
        return is_scalar($valor) ? mb_substr((string) $valor, 0, $limite) : null;
    }

    private function parseData(?string $valor): ?string
    {
        if (! $valor) {
            return null;
        }

        try {
            $data = str_contains($valor, '/')
                ? Carbon::createFromFormat('d/m/Y', substr($valor, 0, 10))
                : Carbon::parse($valor);

            return $data->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public function sincronizarAdvogado(Advogado $advogado, ?Carbon $desde = null, ?callable $onPage = null): int
    {
        $numero = preg_replace('/\D/', '', (string) $advogado->oab_numero);

        if (! $numero || ! $advogado->oab_uf) {
            throw new AdvogadoSemOabException;
        }

        $progresso = new ProgressoSincronizacao($onPage !== null ? $onPage(...) : null);

        foreach (self::SUFIXOS_OAB as $indice => $sufixo) {
            if ($indice > 0) {
                $this->waitBetweenRequests();
            }

            $filtros = array_filter([
                'numeroOab' => $sufixo ? "{$numero}-{$sufixo}" : $numero,
                'ufOab' => $advogado->oab_uf,
                'itensPorPagina' => config('services.djen.per_page'),
            ]);

            $this->buscarDesde($filtros, $desde, null, $progresso);
        }

        return $progresso->total();
    }

    private function waitBetweenRequests(): void
    {
        $delay = max(0, (int) config('services.djen.page_delay_us', 500_000));
        if ($delay > 0) {
            usleep($delay);
        }
    }
}
