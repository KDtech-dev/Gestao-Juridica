<?php

namespace App\Http\Middleware;

use App\Services\ResponseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AutenticarPorCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookies->get(config('sessao.cookie'));

        if (! is_string($token) || $token === '' || $request->bearerToken() !== null) {
            return $next($request);
        }

        if (! $request->isMethodSafe() && ! $request->ajax()) {
            return ResponseService::error('auth.csrf', Response::HTTP_FORBIDDEN);
        }

        $request->headers->set('Authorization', 'Bearer '.$token);
        $request->attributes->set('sessao_por_cookie', true);

        return $next($request);
    }
}
