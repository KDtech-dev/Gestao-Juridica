<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmarEmailRequest;
use App\Http\Requests\DefinirSenhaRequest;
use App\Models\UserEmailToken;
use App\Services\UserEmailVerificationService;
use Illuminate\Http\JsonResponse;

class UserInviteController extends Controller
{
    public function __construct(private readonly UserEmailVerificationService $emailVerification) {}

    public function definirSenha(DefinirSenhaRequest $request): JsonResponse
    {
        $this->emailVerification->definirSenha($request->validated('token'), $request->validated('password'));

        return response()->json([
            'success' => true,
            'message' => 'auth.invite.passwordDefined',
        ]);
    }

    public function confirmarEmail(ConfirmarEmailRequest $request): JsonResponse
    {
        $tipo = $this->emailVerification->confirmarEmail($request->validated('token'));

        return response()->json([
            'success' => true,
            'message' => $tipo === UserEmailToken::CONFIRMACAO ? 'auth.confirmEmail.accountConfirmed' : 'auth.invite.emailConfirmed',
        ]);
    }
}
