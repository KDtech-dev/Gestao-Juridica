<?php

namespace App\Http\Requests;

use App\Models\Caso;
use App\Rules\NumeroProcessoCnj;
use App\Rules\TamanhoTotalDoEnvio;
use App\Rules\UnicoIncluindoExcluidos;
use App\Rules\UsuarioAtivo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCasoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function prepareForValidation(): void
    {
        if ($this->numero_processo) {
            $this->merge([
                'numero_processo' => preg_replace('/\D/', '', $this->numero_processo),
            ]);
        }

        foreach (['clientes', 'categorias'] as $lista) {
            if ($this->has($lista) && $this->input($lista) === null) {
                $this->merge([$lista => []]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'titulo' => 'sometimes|required|string|max:255',
            'numero_processo' => ['nullable', 'string', new NumeroProcessoCnj($this->caso->numero_processo), new UnicoIncluindoExcluidos(Caso::class, $this->caso->id)],
            'descricao' => 'nullable|string',
            'status' => 'nullable|in:aberto,em_andamento,encerrado,arquivado',
            'data_abertura' => 'sometimes|required|date',
            'data_encerramento' => 'nullable|date|after_or_equal:data_abertura',
            'advogado_id' => ['nullable', 'uuid', 'exists:users,id', new UsuarioAtivo($this->caso?->advogado_id)],
            'categorias' => 'nullable|array',
            'categorias.*' => 'integer|exists:categorias,id',
            'clientes' => 'sometimes|array',
            'clientes.*.id' => 'required|uuid|exists:clientes,id',
            'clientes.*.papel' => 'nullable|in:autor,réu,interveniente,testemunha',
            'anexos' => ['nullable', 'array', 'max:10', new TamanhoTotalDoEnvio],
            'anexos.*' => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'anexos_remover' => 'nullable|array',
            'anexos_remover.*' => 'string|uuid|exists:anexos,uuid',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['data_abertura', 'data_encerramento'])) {
                return;
            }

            $abertura = $this->has('data_abertura')
                ? $this->input('data_abertura')
                : $this->caso->data_abertura?->toDateString();
            $encerramento = $this->has('data_encerramento')
                ? $this->input('data_encerramento')
                : $this->caso->data_encerramento?->toDateString();

            $status = $this->input('status') ?? $this->caso->status;
            $jaEstavaSemData = $this->caso->status === 'encerrado' && ! $this->caso->data_encerramento;

            if ($status === 'encerrado' && ! $encerramento && ! $jaEstavaSemData) {
                $validator->errors()->add('data_encerramento', 'validation.data_encerramento.required');
            }

            if (! $abertura || ! $encerramento) {
                return;
            }

            if (CarbonImmutable::parse($encerramento)->startOfDay()->lt(CarbonImmutable::parse($abertura)->startOfDay())) {
                $validator->errors()->add('data_encerramento', 'validation.data_encerramento.after_or_equal');
            }
        });
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'validation.titulo.required',
            'titulo.string' => 'validation.titulo.string',
            'titulo.max' => 'validation.titulo.max',
            'status.in' => 'validation.status.in',
            'data_abertura.required' => 'validation.data_abertura.required',
            'data_abertura.date' => 'validation.data_abertura.invalid',
            'data_encerramento.date' => 'validation.data_encerramento.invalid',
            'data_encerramento.after_or_equal' => 'validation.data_encerramento.after_or_equal',
            'anexos.array' => 'validation.anexos.array',
            'anexos.max' => 'validation.anexos.max',
            'anexos.*.mimes' => 'validation.anexos.arquivo.mimes',
            'anexos.*.max' => 'validation.anexos.arquivo.max',
            'anexos_remover.array' => 'validation.anexos_remover.array',
            'anexos_remover' => 'nullable|array',
            'anexos_remover.*' => 'string|uuid|exists:anexos,uuid',
            'anexos_remover.*.exists' => 'validation.anexos_remover.exists',
        ];
    }
}
