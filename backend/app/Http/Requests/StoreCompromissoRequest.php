<?php

namespace App\Http\Requests;

use App\Enums\StatusCompromisso;
use App\Enums\TipoCompromisso;
use App\Http\Requests\Concerns\ValidatesCompromissoNotInPast;
use App\Rules\UsuarioAtivo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCompromissoRequest extends FormRequest
{
    use ValidatesCompromissoNotInPast;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string'],
            'data' => ['required', 'date'],
            'hora' => ['nullable'],
            'starts_at' => ['nullable', 'date'],
            'tipo' => ['required', Rule::enum(TipoCompromisso::class)],
            'status' => ['sometimes', Rule::enum(StatusCompromisso::class)],
            'anexo' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
            'user_id' => ['nullable', 'string', 'uuid', 'exists:users,id', new UsuarioAtivo],
        ];
    }

    public function messages(): array
    {
        return [
            'anexo.file' => 'validation.anexos.arquivo.file',
            'anexo.mimes' => 'validation.anexos.arquivo.mimes',
            'anexo.max' => 'validation.anexos.arquivo.max',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->rejectPastSchedule($validator, null));
    }

    protected function prepareForValidation(): void
    {
        $startsAt = $this->input('starts_at', $this->input('startsAt'));

        if (! $startsAt) {
            return;
        }

        $dataHora = CarbonImmutable::parse($startsAt);

        $this->merge([
            'data' => $dataHora->toDateString(),
            'hora' => $dataHora->format('H:i'),
        ]);
    }
}
