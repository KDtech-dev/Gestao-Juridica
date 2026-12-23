<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class AuthLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $identifier = $this->input('identifier');

        if (! is_string($identifier)) {
            return;
        }

        $identifier = trim($identifier);

        if (preg_match('/^[\d.\-\s]+$/', $identifier) === 1) {
            $identifier = preg_replace('/\D/', '', $identifier);
        }

        $this->merge(['identifier' => $identifier]);
    }

    public function rules(): array
    {
        return [
            'identifier' => ['bail', 'required', 'string', $this->emailOuCpf(...)],
            'password' => ['required', 'string'],
            'sessao' => ['sometimes', 'string', 'in:cookie'],
            'lembrar' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'identifier.required' => 'validation.identifier.required',
            'identifier.string' => 'validation.identifier.invalid',
            'password.required' => 'validation.password.required',
        ];
    }

    private function emailOuCpf(string $attribute, mixed $value, Closure $fail): void
    {
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false && preg_match('/^\d{11}$/', $value) !== 1) {
            $fail('validation.identifier.invalid');
        }
    }
}
