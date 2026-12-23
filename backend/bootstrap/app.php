<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\ApplyRequestLocale;
use App\Http\Middleware\AutenticarPorCookie;
use App\Http\Middleware\CabecalhosDeSeguranca;
use App\Http\Middleware\CorsHeaders;
use App\Http\Middleware\EnsureCanManagePermissions;
use App\Http\Middleware\NormalizeApiResponse;
use App\Http\Middleware\TrustProxies;
use App\Providers\ServiceServiceProvider;
use App\Services\ResponseService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\TrustProxies as FrameworkTrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(FrameworkTrustProxies::class, TrustProxies::class);
        $middleware->replace(HandleCors::class, CorsHeaders::class);
        $middleware->prepend(CabecalhosDeSeguranca::class);
        $middleware->trimStrings(except: ['new_password', 'new_password_confirmation', 'admin_password']);
        $middleware->throttleApi('api');
        $middleware->prependToGroup('api', AutenticarPorCookie::class);
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'permission.manage' => EnsureCanManagePermissions::class,
        ]);
        $middleware->appendToGroup('api', NormalizeApiResponse::class);
        $middleware->appendToGroup('api', ApplyRequestLocale::class);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withProviders([
        ServiceServiceProvider::class,
    ])
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->renderable(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return;
            }

            return ResponseService::exception(
                $e,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $e->getMessage(),
                $e->errors()
            );
        });

        $exceptions->renderable(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return;
            }
            if ($e instanceof ThrottleRequestsException) {
                return ResponseService::exception($e, $e->getStatusCode(), 'auth.throttled');
            }

            return ResponseService::exception(
                $e,
                $e->getStatusCode(),
                $e->getMessage() ?: 'Recurso não encontrado.'
            );
        });

        $exceptions->renderable(function (DomainException $e, Request $request) {
            if (! $request->is('api/*')) {
                return;
            }
            $code = $e->getCode() >= 400 && $e->getCode() < 600
                ? $e->getCode()
                : Response::HTTP_BAD_REQUEST;

            return ResponseService::exception($e, $code, $e->getMessage());
        });

        $exceptions->renderable(function (ModelNotFoundException $e, Request $request) {
            if (! $request->is('api/*')) {
                return;
            }

            return ResponseService::exception($e, Response::HTTP_NOT_FOUND, 'Recurso não encontrado.');
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return redirect()->guest(route('login'));
            }

            return ResponseService::exception($e, Response::HTTP_UNAUTHORIZED, 'auth.unauthenticated');
        });
    })
    ->create();
