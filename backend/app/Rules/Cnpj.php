<?php

namespace App\Rules;

use App\Support\Documento;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Cnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid($value)) {
            $fail("validation.{$attribute}.invalid");
        }
    }

    public static function isValid(mixed $value): bool
    {
        $cnpj = Documento::normalizar($value);

        if (preg_match('/^[0-9A-Z]{12}\d{2}$/', $cnpj) !== 1 || preg_match('/^(\d)\1{13}$/', $cnpj) === 1) {
            return false;
        }

        $pesos = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        foreach ([12, 13] as $tamanho) {
            $soma = 0;
            foreach (array_slice($pesos, 13 - $tamanho) as $indice => $peso) {
                $soma += (ord($cnpj[$indice]) - 48) * $peso;
            }

            $resto = $soma % 11;
            if ((int) $cnpj[$tamanho] !== ($resto < 2 ? 0 : 11 - $resto)) {
                return false;
            }
        }

        return true;
    }
}
