<?php

namespace App\Services\Djen;

use Closure;

class ProgressoSincronizacao
{
    private int $paginas = 0;

    private int $criados = 0;

    private int $atualizados = 0;

    private array $vistos = [];

    public function __construct(private readonly ?Closure $aoConcluirPagina = null) {}

    public function jaVisto(string $djenId): bool
    {
        return isset($this->vistos[$djenId]);
    }

    public function registrar(string $djenId, bool $criado): void
    {
        $this->vistos[$djenId] = true;
        $criado ? $this->criados++ : $this->atualizados++;
    }

    public function paginaConcluida(): void
    {
        $this->paginas++;

        if ($this->aoConcluirPagina !== null) {
            ($this->aoConcluirPagina)($this->estatisticas());
        }
    }

    public function total(): int
    {
        return $this->criados + $this->atualizados;
    }

    public function estatisticas(): array
    {
        return [
            'pages_completed' => $this->paginas,
            'items_processed' => $this->total(),
            'items_created' => $this->criados,
            'items_updated' => $this->atualizados,
        ];
    }
}
