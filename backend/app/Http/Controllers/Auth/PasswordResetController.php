<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class PasswordResetController extends Controller
{
    public function sendResetLink(ForgotPasswordRequest $request)
    {
        $credenciais = $request->only('email');

        dispatch(function () use ($credenciais): void {
            try {
                if (! User::where('email', $credenciais['email'])->first()?->estaDesativado()) {
                    Password::sendResetLink($credenciais);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        })->afterResponse();

        return response()->json([
            'success' => true,
            'message' => 'auth.forgotPassword.success',
        ]);
    }

    public function reset(ResetPasswordRequest $request)
    {
        if (User::where('email', $request->input('email'))->first()?->estaDesativado()) {
            return response()->json([
                'success' => false,
                'message' => $this->mapStatusToKey(Password::INVALID_TOKEN),
            ], 400);
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->setRememberToken(Str::random(60));

                $user->save();
                $user->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json([
                'success' => true,
                'message' => 'auth.resetPassword.success',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $this->mapStatusToKey($status),
        ], 400);
    }

    private function mapStatusToKey(string $status): string
    {
        return match ($status) {
            Password::INVALID_TOKEN, Password::INVALID_USER => 'auth.resetPassword.invalidToken',
            Password::RESET_THROTTLED => 'auth.resetPassword.throttled',
            default => 'auth.resetPassword.error',
        };
    }
}
