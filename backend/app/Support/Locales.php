<?php

namespace App\Support;

class Locales
{
    public const SUPPORTED = ['pt', 'en', 'es'];

    public const DEFAULT = 'pt';

    public static function normalize(mixed $locale): ?string
    {
        return is_string($locale) && in_array($locale, self::SUPPORTED, true) ? $locale : null;
    }
}
