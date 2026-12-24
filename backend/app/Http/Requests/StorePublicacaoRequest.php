<?php

namespace App\Http\Requests;

use App\Rules\TamanhoTotalDoEnvio;
use Illuminate\Foundation\Http\FormRequest;

class StorePublicacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'titulo' => 'required|string|max:255',
            'categoria_id' => 'nullable|exists:categorias,id',
            'imagem' => 'nullable|file|mimes:jpg,jpeg,png,gif,webp|max:5120|dimensions:max_width=5000,max_height=5000',
            'autor' => 'required|string|max:255',
            'resumo' => 'nullable|string|max:2000',
            'conteudo' => 'nullable|string|max:1000000',
            'status' => 'required|in:rascunho,publicado,arquivado',
            'publicado_em' => 'nullable|date',
            'anexos' => ['nullable', 'array', 'max:10', new TamanhoTotalDoEnvio],
            'anexos.*' => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
        ];
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'validation.titulo.required',
            'titulo.string' => 'validation.titulo.string',
            'titulo.max' => 'validation.titulo.max',
            'categoria_id.exists' => 'validation.categoria_id.exists',
            'imagem.file' => 'validation.imagem.file',
            'imagem.mimes' => 'validation.imagem.mimes',
            'imagem.max' => 'validation.imagem.max',
            'autor.required' => 'validation.autor.required',
            'imagem.dimensions' => 'validation.imagem.dimensions',
            'autor.string' => 'validation.autor.string',
            'autor.max' => 'validation.autor.max',
            'resumo.string' => 'validation.resumo.string',
            'resumo.max' => 'validation.resumo.max',
            'conteudo.string' => 'validation.conteudo.string',
            'status.required' => 'validation.status.required',
            'status.in' => 'validation.status.in',
            'publicado_em.date' => 'validation.publicado_em.date',
            'anexos.array' => 'validation.anexos.array',
            'anexos.max' => 'validation.anexos.max',
            'anexos.*.arquivo.file' => 'validation.anexos.arquivo.file',
            'anexos.*.arquivo.mimes' => 'validation.anexos.arquivo.mimes',
            'anexos.*.arquivo.max' => 'validation.anexos.arquivo.max',
            'anexos.*.nome.string' => 'validation.anexos.nome.string',
            'anexos.*.nome.max' => 'validation.anexos.nome.max',
        ];
    }
}
