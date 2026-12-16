<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserEmailToken;
use App\Notifications\EmailChangeNotification;
use App\Notifications\UserEmailConfirmationNotification;
use App\Notifications\UserInviteNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class UserEmailVerificationService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function enviarConvite(User $user): void
    {
        $token = $this->emitirToken($user, UserEmailToken::CONVITE, $user->email);

        $user->notify(
            (new UserInviteNotification($this->url('definir-senha', $token), $this->horas()))
                ->locale($user->preferredLocale())
        );
    }

    public function enviarConviteSemFalhar(User $user): bool
    {
        return $this->semFalhar(fn () => $this->enviarConvite($user));
    }

    public function enviarConfirmacao(User $user): void
    {
        $user->emailTokens()->where('tipo', UserEmailToken::CONVITE)->delete();
        $token = $this->emitirToken($user, UserEmailToken::CONFIRMACAO, $user->email);

        $user->notify(
            (new UserEmailConfirmationNotification($this->url('confirmar-email', $token, ['tipo' => 'conta']), $this->horas()))
                ->locale($user->preferredLocale())
        );
    }

    public function enviarConfirmacaoSemFalhar(User $user): bool
    {
        return $this->semFalhar(fn () => $this->enviarConfirmacao($user));
    }

    public function alterarEmail(User $user, string $novoEmail): void
    {
        if (! $user->hasVerifiedEmail()) {
            if ($novoEmail !== $user->email) {
                $user->forceFill(['email' => $novoEmail])->save();

                if (! $user->estaDesativado()) {
                    DB::afterCommit(fn () => $this->enviarPendenciaSemFalhar($user->fresh()));
                }
            }

            return;
        }

        if ($novoEmail === $user->email) {
            if ($user->email_pendente !== null) {
                $this->cancelarTrocaEmail($user);
            }

            return;
        }

        if ($novoEmail !== $user->email_pendente) {
            $user->forceFill(['email_pendente' => $novoEmail])->save();

            if (! $user->estaDesativado()) {
                DB::afterCommit(fn () => $this->semFalhar(fn () => $this->enviarConfirmacaoTroca($user->fresh())));
            }
        }
    }

    public function cancelarTrocaEmail(User $user): void
    {
        $user->forceFill(['email_pendente' => null])->save();
        $user->emailTokens()->where('tipo', UserEmailToken::TROCA_EMAIL)->delete();
    }

    public function reenviar(User $user): string
    {
        if ($user->estaDesativado()) {
            throw ValidationException::withMessages(['email' => 'internal.users.deactivation.errors.inactive']);
        }

        if (! $user->hasVerifiedEmail()) {
            if ($user->aguardaConfirmacaoDeEmail()) {
                $this->enviarConfirmacao($user);

                return UserEmailToken::CONFIRMACAO;
            }

            $this->enviarConvite($user);

            return UserEmailToken::CONVITE;
        }

        if ($user->email_pendente) {
            $this->enviarConfirmacaoTroca($user);

            return UserEmailToken::TROCA_EMAIL;
        }

        throw ValidationException::withMessages(['email' => 'internal.users.invite.nothingPending']);
    }

    public function invalidarLinks(User $user): void
    {
        $user->emailTokens()->update(['expires_at' => now()->subSecond()]);
        DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->delete();
    }

    public function definirSenha(string $token, string $senha): User
    {
        return DB::transaction(function () use ($token, $senha) {
            $registro = $this->consumirToken($token, UserEmailToken::CONVITE);
            $user = $registro->user;

            if ($user->email !== $registro->email) {
                throw ValidationException::withMessages(['token' => 'auth.invite.invalidToken']);
            }

            $user->forceFill([
                'password' => Hash::make($senha),
                'email_verified_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();
            $user->tokens()->delete();

            $this->activityLogger->record('invite_accepted', 'auth', $user, actor: $user);

            return $user;
        });
    }

    public function confirmarEmail(string $token): string
    {
        return DB::transaction(function () use ($token) {
            $registro = $this->consumirToken($token, [UserEmailToken::TROCA_EMAIL, UserEmailToken::CONFIRMACAO]);

            if ($registro->tipo === UserEmailToken::CONFIRMACAO) {
                $this->confirmarConta($registro);
            } else {
                $this->confirmarTrocaEmail($registro);
            }

            return $registro->tipo;
        });
    }

    private function confirmarConta(UserEmailToken $registro): void
    {
        $user = $registro->user;

        if ($user->hasVerifiedEmail() || $user->email !== $registro->email) {
            throw ValidationException::withMessages(['token' => 'auth.invite.invalidToken']);
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        $this->activityLogger->record('email_confirmed', 'auth', $user, actor: $user);
    }

    private function confirmarTrocaEmail(UserEmailToken $registro): void
    {
        $user = $registro->user;

        if ($user->email_pendente !== $registro->email) {
            throw ValidationException::withMessages(['token' => 'auth.invite.invalidToken']);
        }

        if (User::where('email', $registro->email)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['token' => 'validation.email.unique']);
        }

        $emailAnterior = $user->email;

        $user->forceFill([
            'email' => $registro->email,
            'email_pendente' => null,
            'email_verified_at' => now(),
        ])->save();

        DB::table(config('auth.passwords.users.table'))->where('email', $emailAnterior)->delete();

        $this->activityLogger->record('email_changed', 'auth', $user, ['email'], actor: $user);
    }

    private function enviarPendenciaSemFalhar(User $user): bool
    {
        return $user->aguardaConfirmacaoDeEmail()
            ? $this->enviarConfirmacaoSemFalhar($user)
            : $this->enviarConviteSemFalhar($user);
    }

    private function semFalhar(callable $envio): bool
    {
        try {
            $envio();

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    private function enviarConfirmacaoTroca(User $user): void
    {
        $token = $this->emitirToken($user, UserEmailToken::TROCA_EMAIL, $user->email_pendente);

        Notification::route('mail', $user->email_pendente)->notify(
            (new EmailChangeNotification($user->name, $this->url('confirmar-email', $token), $this->horas()))
                ->locale($user->preferredLocale())
        );
    }

    private function emitirToken(User $user, string $tipo, string $email): string
    {
        $token = Str::random(64);

        $user->emailTokens()->where('tipo', $tipo)->delete();
        $user->emailTokens()->create([
            'tipo' => $tipo,
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours($this->horas()),
        ]);

        return $token;
    }

    private function consumirToken(string $token, string|array $tipos): UserEmailToken
    {
        $registro = UserEmailToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereIn('tipo', (array) $tipos)
            ->lockForUpdate()
            ->first();

        if (! $registro || $registro->expires_at->isPast() || $registro->user?->estaDesativado()) {
            throw ValidationException::withMessages(['token' => 'auth.invite.invalidToken']);
        }

        $registro->delete();

        return $registro;
    }

    private function url(string $pagina, string $token, array $parametros = []): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/'.$pagina.'?'.http_build_query(['token' => $token] + $parametros);
    }

    private function horas(): int
    {
        return (int) config('app.user_email_token_hours', 72);
    }
}
