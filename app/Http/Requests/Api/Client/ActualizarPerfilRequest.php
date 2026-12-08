<?php

namespace App\Http\Requests\Api\Client;

use App\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ActualizarPerfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof Usuario;
    }

    // Los datos editables se reciben en el cuerpo JSON.
    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        $esPut = $this->isMethod('PUT');

        return [
            'nombres' => [
                $esPut ? 'required' : 'sometimes',
                'required',
                'string',
                'min:2',
                'max:100',
            ],
            'apellidos' => [
                $esPut ? 'required' : 'sometimes',
                'required',
                'string',
                'min:2',
                'max:100',
            ],
            'correo' => [
                $esPut ? 'required' : 'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('usuarios', 'correo')
                                                    ->ignore($this->user()->id),
            ],
            'telefono' => [
                $esPut ? 'present' : 'sometimes',
                'nullable',
                'string',
                'max:25',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $datos = $this->validationData();

            if (!$this->isJson()) {
                $validator->errors()->add(
                    'body',
                    'Envía los datos en formato JSON.'
                );

                return;
            }

            if (empty($datos)) {
                $validator->errors()->add(
                    'body',
                    'Envía al menos un campo para actualizar.'
                );
            }

            $permitidos = [
                'nombres',
                'apellidos',
                'correo',
                'telefono',
            ];

            foreach (array_keys($datos) as $campo) {
                if (!in_array($campo, $permitidos, true)) {
                    $validator->errors()->add(
                        (string) $campo,
                        'Este campo no se puede modificar desde el perfil.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'present' => 'Debes incluir el campo :attribute, aunque sea null.',
            'string' => 'El campo :attribute debe ser texto.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max' => 'El campo :attribute no debe superar :max caracteres.',
            'correo.email' => 'Escribe un correo electrónico válido.',
            'correo.unique' => 'Ese correo ya pertenece a otra cuenta.',
        ];
    }
}
