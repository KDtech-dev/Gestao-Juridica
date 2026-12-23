<?php

namespace App\Rules;

use App\Services\ProfileColorService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CorDePerfilDisponivel implements ValidationRule
{
    public function __construct(
        private readonly ?string $usuarioId = null,
        private readonly ?string $corAtual = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === $this->corAtual) {
            return;
        }

        if (in_array($value, app(ProfileColorService::class)->choices($this->usuarioId)['used'], true)) {
            $fail('validation.cor_perfil.unique');
        }
    }
}
