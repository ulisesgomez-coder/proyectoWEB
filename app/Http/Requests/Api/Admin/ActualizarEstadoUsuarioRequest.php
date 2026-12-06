<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActualizarEstadoUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administrar-cuentas') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $id = (string) $this->route('id');
        abort_unless(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 400);
        $tipo = strtolower(trim(explode(';', $this->header('Content-Type', ''))[0]));
        abort_unless($tipo === 'application/json', 415);
        try {
            $objeto = json_decode($this->getContent(), false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            abort(400);
        }
        abort_unless($objeto instanceof \stdClass, 400);
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        $reglas = ['tipo' => ['required', Rule::in(['cliente', 'administrador'])]];
        if ($this->json('tipo') === 'administrador') {
            $reglas['activo'] = ['sometimes', 'required', 'boolean'];
            $reglas['nivel'] = ['sometimes', 'required', 'integer', Rule::in([1, 2, 3])];
        } elseif ($this->json('tipo') === 'cliente') {
            $reglas['estado'] = ['sometimes', 'required', Rule::in(['activo', 'inactivo'])];
            $reglas['rol_id'] = ['sometimes', 'required', 'integer', Rule::exists('roles', 'id')];
        }
        return $reglas;
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio y no puede ser null.',
            'tipo.in' => 'El tipo debe ser cliente o administrador.',
            'activo.boolean' => 'Activo debe ser true o false.',
            'nivel.in' => 'El nivel debe ser 1, 2 o 3.',
            'integer' => 'El campo :attribute debe ser entero.',
            'estado.in' => 'El estado debe ser activo o inactivo.',
            'rol_id.exists' => 'El rol seleccionado no existe.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $entrada = $this->validationData();
            $reglas = $this->rules();
            if (count(array_intersect(array_keys($entrada), ['activo', 'nivel', 'estado', 'rol_id'])) === 0) {
                $validator->errors()->add('body', 'Envía un estado o permiso para modificar.');
            }
            foreach (array_keys($entrada) as $campo) {
                if (!array_key_exists($campo, $reglas)) {
                    $validator->errors()->add($campo, 'Este campo no está permitido para este tipo de cuenta.');
                }
            }
        });
    }
}
