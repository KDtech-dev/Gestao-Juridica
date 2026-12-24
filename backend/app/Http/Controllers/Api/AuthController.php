<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuthLoginRequest;
use App\Http\Requests\AuthLogoutRequest;
use App\Http\Requests\AuthRefreshRequest;
use App\Services\IAuthService;
use App\Services\ResponseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public function __construct(private IAuthService $service) {}

    public function login(AuthLoginRequest $request): JsonResponse
    {
        $sessao = $this->service->login($request->validated());

        if ($request->validated('sessao') !== 'cookie') {
            return ResponseService::success($sessao);
        }

        return $this->comCookie($request, $sessao, $request->boolean('lembrar'));
    }

    public function logout(AuthLogoutRequest $request): JsonResponse
    {
        $this->service->logout($request->validated('token'));

        return ResponseService::success([], 'auth.logout.success')
            ->withCookie($this->cookie($request, '', 1));
    }

    public function refresh(AuthRefreshRequest $request): JsonResponse
    {
        $sessao = $this->service->refresh($request->validated('token'));

        if ($request->attributes->get('sessao_por_cookie')) {
            return $this->comCookie($request, $sessao, $sessao['expira_em'] === null, 'auth.refresh.success');
        }

        unset($sessao['expira_em']);

        return ResponseService::success($sessao, 'auth.refresh.success');
    }

    private function comCookie(Request $request, array $sessao, bool $lembrar, ?string $mensagem = null): JsonResponse
    {
        $validade = $lembrar ? now()->addMinutes((int) config('sanctum.expiration'))->getTimestamp() : 0;

        return ResponseService::success(['user' => $sessao['user']], $mensagem)
            ->withCookie($this->cookie($request, $sessao['token'], $validade));
    }

    private function cookie(Request $request, string $valor, int $validade): Cookie
    {
        return Cookie::create(
            config('sessao.cookie'),
            $valor,
            $validade,
            '/',
            null,
            $request->isSecure() || config('session.secure'),
            true,
            false,
            Cookie::SAMESITE_STRICT,
        );
    }
}
