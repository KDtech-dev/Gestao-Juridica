<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyRequestLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = Locales::normalize($request->header('X-Locale'));

        if ($locale !== null) {
            $request->attributes->set('locale', $locale);
        }

        $response = $next($request);

        $user = $request->user();
        if ($locale !== null && $user !== null && $user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->saveQuietly();
        }

        return $response;
    }
}
