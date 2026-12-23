<?php

namespace App\Providers;

use App\Builders\ResponseBuilder;
use App\Builders\UploadBuilder;
use App\Models\Advogado;
use App\Models\Caso;
use App\Models\Cliente;
use App\Models\Compromisso;
use App\Models\Funcionario;
use App\Models\Publicacao;
use App\Models\User;
use App\Observers\AuditableObserver;
use App\Validation\FieldKeyValidator;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton('api-response', function () {
            return new ResponseBuilder;
        });

        $this->app->singleton('api-upload', function () {
            return new UploadBuilder;
        });
    }

    public function boot(): void
    {
        foreach ([User::class, Advogado::class, Funcionario::class, Cliente::class, Caso::class, Compromisso::class, Publicacao::class] as $model) {
            $model::observe(AuditableObserver::class);
        }

        Validator::resolver(
            fn ($translator, $data, $rules, $messages, $attributes) => new FieldKeyValidator($translator, $data, $rules, $messages, $attributes)
        );

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        RateLimiter::for('api', function (Request $request) {
            if ($user = $request->user('sanctum')) {
                return Limit::perMinute(300)->by('user:'.$user->getKey());
            }

            return Limit::perMinute(in_array($request->ip(), ['127.0.0.1', '::1'], true) ? 1200 : 120)->by('ip:'.$request->ip());
        });

        RateLimiter::for('troca-de-senha', fn (Request $request) => Limit::perMinute(5)->by('senha:'.$request->user()?->getKey()));

        RateLimiter::for('retorno-whatsapp', fn (Request $request) => Limit::perMinute(600)->by('retorno:'.$request->ip()));

        RateLimiter::for('auth-login', function (Request $request) {
            $identifier = $request->input('identifier');
            $identifier = is_string($identifier) ? Str::lower(trim($identifier)) : '';

            if (preg_match('/^[\d.\-\s]+$/', $identifier) === 1) {
                $identifier = preg_replace('/\D/', '', $identifier);
            }

            return [
                Limit::perMinute(5)->by('identifier:'.$identifier.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-forgot-password', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('auth-reset-password', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('user-invite-resend', function (Request $request) {
            $user = $request->route('user');

            return Limit::perMinute(1)->by('invite:'.$request->user()?->getKey().':'.(is_object($user) ? $user->getKey() : $user));
        });

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return config('app.frontend_url').'/reset-password?token='.$token
                .'&email='.urlencode($notifiable->getEmailForPasswordReset());
        });
    }
}
