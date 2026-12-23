<?php

namespace App\Http\Requests;

use App\Enums\StatusCompromisso;
use App\Enums\TipoCompromisso;
use App\Http\Requests\Concerns\ValidatesCompromissoNotInPast;
use App\Models\Compromisso;
use App\Rules\UsuarioAtivo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCompromissoRequest extends FormRequest
{
    use ValidatesCompromissoNotInPast;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'titulo' => ['sometimes', 'string', 'max:255'],
            'descricao' => ['nullable', 'string'],
            'data' => ['sometimes', 'date'],
            'hora' => ['nullable', 'date_format:H:i,H:i:s'],
            'starts_at' => ['nullable', 'date'],
            'tipo' => ['sometimes', Rule::enum(TipoCompromisso::class)],
            'status' => ['sometimes', Rule::enum(StatusCompromisso::class)],
            'anexo' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
            'user_id' => ['sometimes', 'string', 'uuid', 'exists:users,id', new UsuarioAtivo($this->route('compromisso')?->user_id)],
        ];
    }

    public function messages(): array
    {
        return [
            'hora.date_format' => 'validation.hora.invalid',
            'starts_at.date' => 'validation.data.invalid',
            'anexo.file' => 'validation.anexos.arquivo.file',
            'anexo.mimes' => 'validation.anexos.arquivo.mimes',
            'anexo.max' => 'validation.anexos.arquivo.max',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->rejectPastSchedule($validator, $this->route('compromisso') instanceof Compromisso ? $this->route('compromisso') : null));
    }

    protected function prepareForValidation(): void
    {
        $this->interpretarStartsAt();
    }
}
