<?php

namespace App\Http\Requests;

use App\Enums\PermissionEnum;
use App\Rules\Cpf;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use App\Support\ProfileColors;
use Override;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $data = $this->all();

        if (isset($data['cpf'])) {
            $data['cpf'] = preg_replace('/\D/', '', $data['cpf']);
        }
        if (isset($data['cor_perfil'])) {
            $data['cor_perfil'] = strtolower($data['cor_perfil']);
        }

        if (isset($data['funcionario']['data_nascimento'])) {
            $data['funcionario']['data_nascimento'] = $this->formatDate($data['funcionario']['data_nascimento']);
        }
        if (isset($data['advogado']['data_nascimento'])) {
            $data['advogado']['data_nascimento'] = $this->formatDate($data['advogado']['data_nascimento']);
        }

        if (isset($data['funcionario']['celular'])) {
            $data['funcionario']['celular'] = preg_replace('/\D/', '', $data['funcionario']['celular']);
        }

        if (isset($data['advogado']['celular'])) {
            $data['advogado']['celular'] = preg_replace('/\D/', '', $data['advogado']['celular']);
        }

        if (isset($data['endereco']['cep'])) {
            $data['endereco']['cep'] = preg_replace('/\D/', '', $data['endereco']['cep']);
        }

        $this->replace($data);
    }

    private function formatDate(?string $date): ?string
    {
        if (empty($date)) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date, $matches)) {
            return $matches[3] . '-' . $matches[2] . '-' . $matches[1];
        }

        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $date, $matches)) {
            return $matches[3] . '-' . $matches[2] . '-' . $matches[1];
        }

        return $date;
    }

    private function definirSenha(): bool
    {
        return $this->input('modo_senha') === 'definir';
    }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', config('app.email_dns_check') ? 'email:rfc,dns' : 'email:rfc', 'max:255', 'unique:users,email'],
            'cpf'      => ['required', 'string', 'size:11', new Cpf, 'unique:users,cpf'],
            'modo_senha' => ['sometimes', 'string', Rule::in(['convite', 'definir'])],
            'password' => $this->definirSenha()
                ? ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()]
                : ['prohibited'],
            'password_confirmation' => $this->definirSenha() ? ['required'] : [],
            'role'     => ['required', 'string', 'in:funcionario,advogado,admin'],
            'permissions'   => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(PermissionEnum::class)],
            'cor_perfil' => ['required', 'string', Rule::in(ProfileColors::OPTIONS), Rule::unique('users', 'cor_perfil')],
            'endereco'                  => ['nullable', 'array'],
            'endereco.logradouro'       => ['required_with:endereco', 'string', 'max:255'],
            'endereco.numero'           => ['required_with:endereco', 'string', 'max:20'],
            'endereco.complemento'      => ['nullable', 'string', 'max:100'],
            'endereco.bairro'           => ['required_with:endereco', 'string', 'max:100'],
            'endereco.cidade'           => ['required_with:endereco', 'string', 'max:100'],
            'endereco.uf'               => ['required_with:endereco', 'string', 'size:2'],
            'endereco.cep'              => ['required_with:endereco', 'string', 'size:8'],

            'funcionario'                       => ['nullable', 'array'],
            'funcionario.data_nascimento'       => ['nullable', 'date', 'before:today'],
            'funcionario.sexo'                  => ['nullable', 'in:masculino,feminino,outro,prefiro_nao_dizer'],
            'funcionario.celular'               => ['nullable', 'string', 'max:20'],
            'funcionario.resumo_pessoal'        => ['nullable', 'string', 'max:2000'],
            'funcionario.foto_perfil'           => ['nullable', 'string', 'max:500'],

            'advogado'                          => ['nullable', 'array'],
            'advogado.data_nascimento'          => ['nullable', 'date', 'before:today'],
            'advogado.sexo'                     => ['nullable', 'in:masculino,feminino,outro,prefiro_nao_dizer'],
            'advogado.celular'                  => ['nullable', 'string', 'max:20'],
            'advogado.resumo_pessoal'           => ['nullable', 'string', 'max:2000'],
            'advogado.foto_perfil'              => ['nullable', 'string', 'max:500'],
            'advogado.oab_numero'               => ['required_if:role,advogado', 'string', 'max:20', 'unique:advogados,oab_numero'],
            'advogado.oab_uf'                   => ['required_if:role,advogado', 'string', 'size:2'],
            'advogado.categorias'   => ['nullable', 'array'],
            'advogado.categorias.*' => ['integer', 'exists:categorias,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'validation.email.required',
            'modo_senha.in' => 'validation.modo_senha.in',
            'password.required' => 'validation.password.required',
            'password.confirmed' => 'validation.password_confirmation.same',
            'password_confirmation.required' => 'validation.password_confirmation.required',
            'email.email' => 'validation.email.invalid',
            'email.unique' => 'validation.email.unique',
            'cor_perfil.in' => 'validation.cor_perfil.in',
            'cor_perfil.unique' => 'validation.cor_perfil.unique',
            'role.in'                       => 'validation.role.in',
            'cpf.size'                       => 'validation.cpf.size',
            'advogado.oab_numero.required_if' => 'validation.oab_numero.required_if',
            'advogado.oab_uf.required_if'     => 'validation.oab_uf.required_if',
            'endereco.uf.size'               => 'validation.uf.size',
            'endereco.cep.size'              => 'validation.cep.size',
        ];
    }
}
