<?php

namespace App\Rules;

use App\Support\Documento;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CpfOuCnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $documento = Documento::normalizar($value);

        $valid = match (strlen($documento)) {
            11 => ctype_digit($documento) && Cpf::isValid($documento),
            14 => Cnpj::isValid($documento),
            default => false,
        };

        if (! $valid) {
            $fail("validation.{$attribute}.invalid");
        }
    }
}
