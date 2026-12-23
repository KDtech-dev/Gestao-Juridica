<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UnicoIncluindoExcluidos implements ValidationRule
{
    public function __construct(
        private readonly string $modelo,
        private readonly ?string $ignorar = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $existente = $this->modelo::withTrashed()
            ->where($attribute, $value)
            ->when($this->ignorar, fn ($query) => $query->whereKeyNot($this->ignorar))
            ->first();

        if ($existente) {
            $fail("validation.{$attribute}.".($existente->trashed() ? 'trashed' : 'unique'));
        }
    }
}
