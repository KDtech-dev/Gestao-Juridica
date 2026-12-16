<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuthLoginRequest;
use App\Http\Requests\AuthLogoutRequest;
use App\Http\Requests\AuthRefreshRequest;
use App\Services\IAuthService;
use App\Services\ResponseService;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(private IAuthService $service) {}

    public function login(AuthLoginRequest $request): JsonResponse
    {

        return ResponseService::success(
            $this->service->login($request->validated())
        );
    }

    public function logout(AuthLogoutRequest $request): JsonResponse
    {
        $this->service->logout($request->validated('token'));

        return ResponseService::success([], 'auth.logout.success');
    }

    public function refresh(AuthRefreshRequest $request): JsonResponse
    {
        return ResponseService::success(
            $this->service->refresh($request->validated('token')),
            'auth.refresh.success'
        );
    }
}
