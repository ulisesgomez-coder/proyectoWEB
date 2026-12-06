<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarHuertoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $tipo = strtolower(trim(explode(';', $this->header('Content-Type', ''))[0]));
        $permitidos = $this->isMethod('POST')
            ? ['application/json', 'multipart/form-data'] : ['application/json'];
        abort_unless(in_array($tipo, $permitidos, true), 415);
        if ($tipo === 'application/json') {
            try {
                $objeto = json_decode($this->getContent(), false, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                abort(400);
            }
            abort_unless($objeto instanceof \stdClass, 400);
        }
    }

    public function validationData(): array
    {
        return array_replace(
            $this->isJson() ? $this->json()->all() : $this->request->all(),
            $this->allFiles()
        );
    }

    public function rules(): array
    {
        $reglas = [
            'propietario_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('usuarios', 'id')
                                                    ->whereNull('eliminado_en')
                                                    ->where('estado', 'activo'),
            ],
            'nombre' => ['required', 'string', 'min:3', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'direccion' => ['required', 'string', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:100'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'area_m2' => ['nullable', 'numeric', 'between:0,99999999.99'],
            'estado' => ['sometimes', 'required', Rule::in(['activo', 'inactivo'])],
            'imagen' => [
                'bail',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
        ];
        if (!$this->isMethod('POST')) {
            unset($reglas['imagen']);
            foreach ($reglas as $campo => &$regla) {
                $regla = array_values(array_filter($regla, fn ($r) => $r !== 'sometimes'));
                if ($this->isMethod('PATCH')) {
                    array_unshift($regla, 'sometimes');
                } elseif (in_array($campo, ['descripcion', 'ciudad', 'latitud', 'longitud', 'area_m2'], true)) {
                    array_unshift($regla, 'present');
                }
            }
            unset($regla);
        }
        return $reglas;
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'numeric' => 'El campo :attribute debe ser numérico.',
            'nombre.min' => 'El nombre debe tener al menos 3 caracteres.',
            'nombre.max' => 'El nombre no debe superar 150 caracteres.',
            'descripcion.max' => 'La descripción no debe superar 5000 caracteres.',
            'direccion.max' => 'La dirección no debe superar 255 caracteres.',
            'ciudad.max' => 'La ciudad no debe superar 100 caracteres.',
            'propietario_id.exists' => 'El propietario no existe o no está activo.',
            'latitud.between' => 'La latitud debe estar entre -90 y 90.',
            'longitud.between' => 'La longitud debe estar entre -180 y 180.',
            'area_m2.between' => 'La superficie debe estar entre 0 y 99999999.99.',
            'estado.in' => 'El estado debe ser activo o inactivo.',
            'imagen.image' => 'El archivo debe ser una imagen válida.',
            'imagen.mimes' => 'La imagen debe ser JPG, PNG o WEBP.',
            'imagen.max' => 'La imagen no debe superar 2 MB.',
            'imagen.uploaded' => 'La imagen no pudo cargarse. Revisa su tamaño.',
            'present' => 'Incluye el campo :attribute en PUT, aunque sea null.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $entrada = $this->validationData();
            if ($this->isMethod('PATCH') && $entrada === []) {
                $validator->errors()->add('body', 'Envía al menos un campo para actualizar.');
            }
            foreach (array_keys($entrada) as $campo) {
                if (!array_key_exists($campo, $this->rules())) {
                    $validator->errors()->add($campo, 'Este campo no está permitido.');
                }
            }
        });
    }
}
