<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Rules\Cpf;
use App\Services\ProfileColorService;
use App\Support\Locales;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

class CriarAdminCommand extends Command
{
    protected $signature = 'usuarios:criar-admin
        {--name= : Nome completo}
        {--email= : E-mail de acesso}
        {--cpf= : CPF (com ou sem máscara)}';

    protected $description = 'Cria um usuário administrador com e-mail já verificado';

    public function handle(ProfileColorService $colors): int
    {
        if (! Role::query()->where('name', 'admin')->where('guard_name', 'api')->exists()) {
            $this->error('O papel admin não existe. Rode antes: php artisan db:seed');

            return self::FAILURE;
        }

        $dados = [
            'name' => $this->option('name') ?: $this->ask('Nome completo'),
            'email' => $this->option('email') ?: $this->ask('E-mail'),
            'cpf' => preg_replace('/\D/', '', (string) ($this->option('cpf') ?: $this->ask('CPF'))),
            'password' => $this->secret('Senha (mínimo 8 caracteres, com letras e números)'),
            'password_confirmation' => $this->secret('Confirme a senha'),
        ];

        $validator = new Validator(app('translator'), $dados, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', config('app.email_dns_check') ? 'email:rfc,dns' : 'email:rfc', 'max:255', 'unique:users,email'],
            'cpf' => ['required', 'unique:users,cpf'],
            'password' => ['required', 'confirmed', 'min:8'],
        ], [
            'name.required' => 'Informe o nome.',
            'name.max' => 'O nome pode ter no máximo 255 caracteres.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'E-mail inválido.',
            'email.max' => 'O e-mail pode ter no máximo 255 caracteres.',
            'email.unique' => 'Já existe um usuário com este e-mail.',
            'cpf.required' => 'Informe o CPF.',
            'cpf.unique' => 'Já existe um usuário com este CPF.',
            'password.required' => 'Informe a senha.',
            'password.confirmed' => 'A confirmação não confere com a senha.',
            'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
        ]);
        $validator->setPresenceVerifier(app('validation.presence'));
        $validator->after(function (Validator $validator) use ($dados) {
            if ($dados['cpf'] !== '' && ! Cpf::isValid($dados['cpf'])) {
                $validator->errors()->add('cpf', 'CPF inválido.');
            }
            if (! preg_match('/[A-Za-z]/', $dados['password'] ?? '') || ! preg_match('/\d/', $dados['password'] ?? '')) {
                $validator->errors()->add('password', 'A senha precisa ter letras e números.');
            }
        });

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        $cor = $colors->nextAvailable();
        if ($cor === null) {
            $this->error('Não há cor de perfil disponível para um novo usuário.');

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($dados, $cor) {
            $user = new User;
            $user->forceFill([
                'name' => $dados['name'],
                'email' => $dados['email'],
                'cpf' => $dados['cpf'],
                'password' => Hash::make($dados['password']),
                'cor_perfil' => $cor,
                'locale' => Locales::DEFAULT,
                'email_verified_at' => now(),
            ])->save();
            $user->assignRole('admin');

            return $user;
        });

        $this->info("Administrador criado: {$user->email}");

        return self::SUCCESS;
    }
}
