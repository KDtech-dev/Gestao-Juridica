<?php

namespace App\Support;

final class Documento
{
    public static function normalizar(mixed $valor): string
    {
        return is_scalar($valor) ? preg_replace('/[^0-9A-Z]/', '', strtoupper((string) $valor)) : '';
    }
}
