<?php

namespace App\Helpers;

class HorariosDiarios
{
    public static function de(?string $valor, array $padrao): array
    {
        $horarios = collect(explode(',', (string) $valor))
            ->map(fn (string $horario) => trim($horario))
            ->filter(fn (string $horario) => preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $horario) === 1)
            ->map(fn (string $horario) => vsprintf('%02d:%02d', explode(':', $horario)))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $horarios ?: $padrao;
    }
}
