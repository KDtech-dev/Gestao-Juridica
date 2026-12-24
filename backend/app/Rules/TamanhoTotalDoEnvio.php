<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class TamanhoTotalDoEnvio implements DataAwareRule, ValidationRule
{
    public const LIMITE_BYTES = 95_000_000;

    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $total = 0;
        array_walk_recursive($this->data, function (mixed $item) use (&$total): void {
            if ($item instanceof UploadedFile) {
                $total += (int) $item->getSize();
            }
        });

        if ($total > self::LIMITE_BYTES) {
            $fail("validation.{$attribute}.tamanho_total");
        }
    }
}
