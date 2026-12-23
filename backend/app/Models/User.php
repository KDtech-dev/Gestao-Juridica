<?php

namespace App\Models;

use App\Enums\RoleEnum;
use App\Notifications\ResetPasswordNotification;
use App\Services\ProfileColorService;
use App\Services\UserEmailVerificationService;
use App\Support\Locales;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @method \Laravel\Sanctum\NewAccessToken createToken(string $name, array $abilities = ['*'])
 * @method \Laravel\Sanctum\PersonalAccessToken|null currentAccessToken()
 * @method \Illuminate\Support\Collection getRoleNames()
 */
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    use HasApiTokens, HasFactory, HasRoles, HasUuids, MustVerifyEmailTrait, Notifiable;

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->cor_perfil) {
                $user->cor_perfil = strtolower($user->cor_perfil);
            }
        });

        static::creating(function (User $user) {
            if (! $user->cor_perfil) {
                $user->cor_perfil = app(ProfileColorService::class)->nextAvailable();
            }
        });
    }

    protected $guard_name = 'api';

    protected $fillable = [
        'id',
        'name',
        'email',
        'cpf',
        'celular',
        'api_token',
        'password',
        'cor_perfil',
        'foto_perfil',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'api_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'desativado_em' => 'datetime',
        ];
    }

    public function getRoleEnumAttribute(): ?RoleEnum
    {
        $roleName = $this->getRoleNames()->first();

        return match ($roleName) {
            'admin' => RoleEnum::ADMIN,
            'funcionario' => RoleEnum::FUNCIONARIO,
            'advogado' => RoleEnum::ADVOGADO,
            default => null,
        };
    }

    public function getFotoPerfilUrlAttribute(): ?string
    {
        return $this->foto_perfil
            ? Storage::disk('public')->url($this->foto_perfil)
            : null;
    }

    public function funcionario()
    {
        return $this->hasOne(Funcionario::class);
    }

    public function advogado()
    {
        return $this->hasOne(Advogado::class);
    }

    public function scopeAtivos(Builder $query): Builder
    {
        return $query->whereNull('desativado_em');
    }

    public function estaDesativado(): bool
    {
        return $this->desativado_em !== null;
    }

    public function celularWhatsApp(): ?string
    {
        return $this->perfilAtual()?->celular
            ?: $this->celular
            ?: null;
    }

    public function perfilAtual(): Advogado|Funcionario|null
    {
        return match (true) {
            $this->isAdvogado() => $this->advogado,
            $this->isFuncionario() => $this->funcionario,
            default => null,
        };
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function isFuncionario(): bool
    {
        return $this->hasRole('funcionario');
    }

    public function isAdvogado(): bool
    {
        return $this->hasRole('advogado');
    }

    public function notificacoes()
    {
        return $this->hasMany(Notificacao::class, 'usuario_id');
    }

    public function emailTokens()
    {
        return $this->hasMany(UserEmailToken::class);
    }

    public function aguardaConfirmacaoDeEmail(): bool
    {
        return ! $this->hasVerifiedEmail()
            && $this->emailTokens()->where('tipo', UserEmailToken::CONFIRMACAO)->exists();
    }

    public function sendEmailVerificationNotification()
    {
        app(UserEmailVerificationService::class)->enviarConvite($this);
    }

    public function preferredLocale(): string
    {
        return Locales::normalize($this->locale) ?? Locales::DEFAULT;
    }

    public function sendPasswordResetNotification($token)
    {
        $locale = Locales::normalize(request()?->attributes->get('locale')) ?? $this->preferredLocale();

        $this->notify((new ResetPasswordNotification($token))->locale($locale));
    }

    public function compromissos()
    {
        return $this->hasMany(Compromisso::class, 'user_id');
    }
}
