<?php

namespace App\Http\Requests;

use App\Enums\PermissionEnum;
use App\Models\User;
use App\Rules\CorDePerfilDisponivel;
use App\Rules\Cpf;
use App\Support\ProfileColors;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $userAlvo = $this->route('user');
        $userLogado = $this->user();

        if (! $userLogado) {
            return false;
        }

        if ($userLogado->hasRole('admin')) {
            return true;
        }

        return $userLogado->id === $userAlvo->id;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('cor_perfil')) {
            $this->merge(['cor_perfil' => strtolower($this->input('cor_perfil'))]);
        }

        if ($this->filled('celular')) {
            $this->merge(['celular' => preg_replace('/\D/', '', (string) $this->input('celular'))]);
        }
    }

    public function rules(): array
    {
        $user = $this->targetUser();
        $userId = $user?->id;
        $advogadoId = $user?->advogado?->id;
        $oabObrigatoria = $advogadoId === null && $this->papelFinal() === 'advogado' && ($this->has('role') || $this->filled('advogado')) ? ['required'] : ['sometimes'];

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', config('app.email_dns_check') ? 'email:rfc,dns' : 'email:rfc', 'max:255', "unique:users,email,{$userId}"],
            'cpf' => ['sometimes', 'string', 'size:11', new Cpf, "unique:users,cpf,{$userId}"],
            'password' => ['prohibited'],
            'role' => ['sometimes', 'string', 'in:funcionario,advogado,admin'],
            'celular' => ['sometimes', 'nullable', 'string', 'max:20', Rule::prohibitedIf(fn () => $this->papelFinal() !== 'admin')],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(PermissionEnum::class)],
            'cor_perfil' => ['sometimes', 'required', 'string', Rule::in(ProfileColors::OPTIONS), new CorDePerfilDisponivel($userId, $user?->cor_perfil)],

            'endereco' => ['sometimes', 'nullable', 'array'],
            'endereco.logradouro' => ['required_with:endereco', 'string', 'max:255'],
            'endereco.numero' => ['required_with:endereco', 'string', 'max:20'],
            'endereco.complemento' => ['nullable', 'string', 'max:100'],
            'endereco.bairro' => ['required_with:endereco', 'string', 'max:100'],
            'endereco.cidade' => ['required_with:endereco', 'string', 'max:100'],
            'endereco.uf' => ['required_with:endereco', 'string', 'size:2'],
            'endereco.cep' => ['required_with:endereco', 'string', 'size:8'],

            'funcionario' => ['sometimes', 'nullable', 'array'],
            'funcionario.data_nascimento' => ['sometimes', 'nullable', 'date', 'before:today'],
            'funcionario.sexo' => ['sometimes', 'nullable', 'in:masculino,feminino,outro,prefiro_nao_dizer'],
            'funcionario.celular' => ['sometimes', 'nullable', 'string', 'max:20'],
            'funcionario.resumo_pessoal' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'funcionario.foto_perfil' => ['sometimes', 'nullable', 'string', 'max:500'],

            'advogado' => ['sometimes', 'nullable', 'array'],
            'advogado.data_nascimento' => ['sometimes', 'nullable', 'date', 'before:today'],
            'advogado.sexo' => ['sometimes', 'nullable', 'in:masculino,feminino,outro,prefiro_nao_dizer'],
            'advogado.celular' => ['sometimes', 'nullable', 'string', 'max:20'],
            'advogado.resumo_pessoal' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'advogado.foto_perfil' => ['sometimes', 'nullable', 'string', 'max:500'],
            'advogado.oab_numero' => [...$oabObrigatoria, 'string', 'max:20', Rule::unique('advogados', 'oab_numero')->where('oab_uf', $this->input('advogado.oab_uf', $user?->advogado?->oab_uf))->ignore($advogadoId)],
            'advogado.oab_uf' => [
                ...$oabObrigatoria,
                'string',
                'size:2',
                ...($this->has('advogado.oab_numero') ? [] : [Rule::unique('advogados', 'oab_uf')->where('oab_numero', $user?->advogado?->oab_numero)->ignore($advogadoId)]),
            ],
            'advogado.categorias' => ['sometimes', 'nullable', 'array'],
            'advogado.categorias.*' => ['integer', 'exists:categorias,id'],
        ];
    }

    protected function targetUser(): ?User
    {
        return $this->route('user');
    }

    protected function papelFinal(): ?string
    {
        return $this->input('role') ?? $this->targetUser()?->getRoleNames()->first();
    }

    public function messages(): array
    {
        return [
            'email.email' => 'validation.email.invalid',
            'email.unique' => 'validation.email.unique',
            'cor_perfil.in' => 'validation.cor_perfil.in',
            'advogado.oab_numero.required' => 'validation.oab_numero.required_if',
            'advogado.oab_uf.required' => 'validation.oab_uf.required_if',
            'advogado.oab_uf.unique' => 'validation.oab_numero.unique',
            'role.in' => 'validation.role.in',
            'cpf.size' => 'validation.cpf.size',
            'endereco.uf.size' => 'validation.uf.size',
            'endereco.cep.size' => 'validation.cep.size',
        ];
    }
}
