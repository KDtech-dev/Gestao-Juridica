<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UsuarioAtivo implements ValidationRule
{
    public function __construct(private readonly ?string $valorAtual = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === $this->valorAtual) {
            return;
        }

        if (User::query()->whereKey($value)->whereNotNull('desativado_em')->exists()) {
            $fail("validation.{$attribute}.inactive");
        }
    }
}
