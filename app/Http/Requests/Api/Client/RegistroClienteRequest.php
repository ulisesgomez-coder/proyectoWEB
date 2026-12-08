<?php

namespace App\Http\Requests\Api\Client;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegistroClienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        // El registro es público.
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('correo'))) {
            $this->merge([
                'correo' => mb_strtolower(trim($this->input('correo'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'nombres' => ['required', 'string', 'min:2', 'max:100'],
            'apellidos' => ['required', 'string', 'min:2', 'max:100'],
            'correo' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:usuarios,correo',
            ],
            'password' => [
                'required',
                'string',
                'max:72',
                'confirmed',
                Password::min(8)->letters()->numbers(),
            ],
            'telefono' => ['nullable', 'string', 'max:25'],
            // Estos valores los decide el servidor.
            'rol_id' => ['prohibited'],
            'nivel' => ['prohibited'],
            'estado' => ['prohibited'],
            'activo' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max' => 'El campo :attribute no debe superar :max caracteres.',
            'correo.email' => 'Escribe un correo electrónico válido.',
            'correo.unique' => 'Este correo electrónico ya está registrado.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.letters' => 'La contraseña debe incluir letras.',
            'password.numbers' => 'La contraseña debe incluir números.',
            'prohibited' => 'No está permitido enviar el campo :attribute.',
        ];
    }
}
