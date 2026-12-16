<?php

namespace App\Http\Requests;

use App\Enums\StatusCompromisso;
use App\Enums\TipoCompromisso;
use App\Http\Requests\Concerns\ValidatesCompromissoNotInPast;
use App\Models\Compromisso;
use Carbon\CarbonImmutable;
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
            'hora' => ['nullable'],
            'starts_at' => ['nullable', 'date'],
            'tipo' => ['sometimes', Rule::enum(TipoCompromisso::class)],
            'status' => ['sometimes', Rule::enum(StatusCompromisso::class)],
            'anexo' => ['nullable', 'file'],
            'user_id' => ['sometimes', 'string', 'uuid', 'exists:users,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->rejectPastSchedule($validator, $this->route('compromisso') instanceof Compromisso ? $this->route('compromisso') : null));
    }

    protected function prepareForValidation(): void
    {
        $startsAt = $this->input('starts_at', $this->input('startsAt'));

        if (!$startsAt) {
            return;
        }

        $dataHora = CarbonImmutable::parse($startsAt);

        $this->merge([
            'data' => $dataHora->toDateString(),
            'hora' => $dataHora->format('H:i'),
        ]);
    }
}
