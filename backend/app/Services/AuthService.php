<?php

namespace App\Services;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService implements IAuthService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function login(array $credentials): array
    {
        $identifier = $credentials['identifier'] ?? null;

        if (! $identifier) {
            throw ValidationException::withMessages([
                'login' => 'auth.login.identifierRequired',
            ]);
        }

        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'cpf';
        $user = User::where($field, $identifier)->first();

        $senhaConfere = Hash::check($credentials['password'], $user?->password ?? $this->hashFicticio());

        if (! $user || ! $senhaConfere) {
            $this->activityLogger->record('sign_in_failed', 'auth', $user);

            throw ValidationException::withMessages([
                'login' => 'auth.login.invalidCredentials',
            ]);
        }

        if ($user->estaDesativado()) {
            $this->activityLogger->record('sign_in_failed', 'auth', $user);

            throw ValidationException::withMessages([
                'login' => 'auth.login.inactive',
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            $this->activityLogger->record('sign_in_failed', 'auth', $user);

            throw ValidationException::withMessages([
                'login' => 'auth.login.emailNotVerified',
            ]);
        }

        $token = $user->createToken('api-token', ['*'], $this->validadeDoToken($credentials))->plainTextToken;
        $this->activityLogger->record('signed_in', 'auth', $user, actor: $user);

        return [
            'token' => $token,
            'user' => new UserResource($user),
        ];
    }

    public function logout(string $token): void
    {
        $accessToken = PersonalAccessToken::findToken($token);

        if (! $accessToken) {
            throw new AuthenticationException('Não autenticado');
        }

        if ($accessToken->tokenable instanceof User) {
            $this->activityLogger->record('signed_out', 'auth', $accessToken->tokenable, actor: $accessToken->tokenable);
        }

        $accessToken->delete();
    }

    public function refresh(string $token): array
    {
        $accessToken = PersonalAccessToken::findToken($token);

        if (! $accessToken) {
            throw new AuthenticationException('Não autenticado');
        }

        $user = $accessToken->tokenable;
        $expiraEm = $accessToken->expires_at;
        $accessToken->delete();

        $newToken = $user->createToken('api-token', ['*'], $expiraEm)->plainTextToken;

        return [
            'token' => $newToken,
            'user' => new UserResource($user),
            'expira_em' => $expiraEm,
        ];
    }

    private function validadeDoToken(array $credentials): ?\DateTimeInterface
    {
        if (($credentials['sessao'] ?? null) !== 'cookie' || filter_var($credentials['lembrar'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        return now()->addHours(config('sessao.horas_sem_lembrar'));
    }

    private function hashFicticio(): string
    {
        return Cache::rememberForever(
            'auth:hash-ficticio:'.config('hashing.bcrypt.rounds'),
            fn () => Hash::make(Str::random(40)),
        );
    }
}
