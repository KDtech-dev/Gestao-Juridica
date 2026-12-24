<?php

namespace App\Rules;

use App\Helpers\NumeroCnj;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NumeroProcessoCnj implements ValidationRule
{
    public function __construct(private readonly ?string $numeroAtual = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $atual = $this->numeroAtual === null ? null : preg_replace('/\D/', '', $this->numeroAtual);

        if ($value !== $atual && ! NumeroCnj::digitoValido((string) $value)) {
            $fail('validation.numero_processo.invalid');
        }
    }
}
