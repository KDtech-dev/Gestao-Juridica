<?php

namespace App\Services;

use App\Models\User;
use App\Support\ProfileColors;
use Illuminate\Support\Collection;

class ProfileColorService
{
    public function choices(?string $exceptUserId = null): array
    {
        $usadas = $this->usos($exceptUserId)->filter()->keys();

        return [
            'colors' => ProfileColors::OPTIONS,
            'used' => $usadas->count() < count(ProfileColors::OPTIONS) ? $usadas->all() : [],
        ];
    }

    public function nextAvailable(): string
    {
        $usos = $this->usos();

        return $usos->search($usos->min());
    }

    private function usos(?string $exceptUserId = null): Collection
    {
        $contagem = User::query()
            ->ativos()
            ->whereNotNull('cor_perfil')
            ->when($exceptUserId, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->pluck('cor_perfil')
            ->countBy(fn (string $cor) => strtolower($cor));

        return collect(ProfileColors::OPTIONS)
            ->mapWithKeys(fn (string $cor) => [$cor => $contagem->get($cor, 0)]);
    }
}
