<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CpfOuCnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        $valid = match (strlen($digits)) {
            11 => Cpf::isValid($digits),
            14 => Cnpj::isValid($digits),
            default => false,
        };

        if (! $valid) {
            $fail("validation.{$attribute}.invalid");
        }
    }
}
