<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListarUsuariosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administrar-cuentas') ?? false;
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'tipo' => ['sometimes', Rule::in(['cliente', 'administrador'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo.in' => 'El tipo debe ser cliente o administrador.',
            'integer' => 'El campo :attribute debe ser entero.',
            'min' => 'El campo :attribute debe ser al menos :min.',
            'between' => 'El campo :attribute debe estar entre :min y :max.',
        ];
    }
}
