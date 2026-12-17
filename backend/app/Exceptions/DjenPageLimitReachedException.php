<?php

namespace App\Exceptions;

use RuntimeException;

class DjenPageLimitReachedException extends RuntimeException
{
    public static function forLimit(int $limit, ?string $dia = null): self
    {
        if ($dia !== null) {
            return new self("O DJEN tem mais de {$limit} páginas de comunicações em {$dia}, mesmo consultando um único dia. A execução foi interrompida sem avançar o checkpoint; aumente DJEN_MAX_PAGES e tente novamente.");
        }

        return new self("O DJEN atingiu o limite configurado de {$limit} páginas. A execução foi interrompida sem avançar o checkpoint; aumente DJEN_MAX_PAGES e tente novamente.");
    }
}
