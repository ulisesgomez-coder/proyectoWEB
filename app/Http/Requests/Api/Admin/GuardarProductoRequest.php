<?php

namespace App\Http\Requests\Api\Admin;

use App\Models\Producto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarProductoRequest extends FormRequest
{
    private ?Producto $productoActual = null;

    // Los permisos se comprueban en las rutas mediante Gates.
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (!$this->isMethod('POST')) {
            $id = (string) $this->route('id');
            abort_unless(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 400);
            $this->productoActual = Producto::whereNull('eliminado_en')->find($id);
            abort_if($this->productoActual === null, 404);
        }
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
        $reglas = [
            'huerto_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('huertos', 'id')
                                                    ->whereNull('eliminado_en')
                                                    ->where('estado', 'activo'),
            ],
            'nombre' => [
                'required',
                'string',
                'min:3',
                'max:150',
            ],
            'descripcion' => [
                'nullable', 'string', 'max:5000',
            ],
            'unidad' => [
                'required',
                Rule::in(['kg', 'g', 'pieza', 'manojo']),
            ],
            'precio_unitario' => [
                'required',
                'numeric',
                'between:0,99999999.99',
                'decimal:0,2',
            ],
            'existencias' => [
                'required',
                'numeric',
                'between:0,999999999.999',
                'decimal:0,3',
            ],
            'existencias_minimas' => [
                'sometimes',
                'required',
                'numeric',
                'between:0,999999999.999',
                'decimal:0,3',
            ],
            'fecha_cosecha' => [
                'nullable', 'date_format:Y-m-d',
            ],
            'disponible_hasta' => [
                'nullable', 'date_format:Y-m-d',
            ],
            'estado' => [
                'sometimes',
                'required',
                Rule::in(['disponible', 'agotado', 'inactivo']),
            ],
        ];
        if (!$this->isMethod('POST')) {
            foreach ($reglas as $campo => &$regla) {
                $regla = array_values(array_filter($regla, fn ($r) => $r !== 'sometimes'));
                if ($this->isMethod('PATCH')) {
                    array_unshift($regla, 'sometimes');
                } elseif (in_array($campo, ['descripcion', 'fecha_cosecha', 'disponible_hasta'], true)) {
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
            'huerto_id.exists' => 'El huerto no existe, está inactivo o está en la papelera.',
            'nombre.min' => 'El nombre debe tener al menos 3 caracteres.',
            'nombre.max' => 'El nombre no debe superar 150 caracteres.',
            'descripcion.max' => 'La descripción no debe superar 5000 caracteres.',
            'unidad.in' => 'La unidad debe ser kg, g, pieza o manojo.',
            'precio_unitario.between' => 'El precio debe estar entre 0 y 99999999.99.',
            'precio_unitario.decimal' => 'El precio admite hasta 2 decimales.',
            'existencias.between' => 'Las existencias deben estar entre 0 y 999999999.999.',
            'existencias.decimal' => 'Las existencias admiten hasta 3 decimales.',
            'existencias_minimas.between' => 'Las existencias mínimas deben estar entre 0 y 999999999.999.',
            'existencias_minimas.decimal' => 'Las existencias mínimas admiten hasta 3 decimales.',
            'date_format' => 'El campo :attribute debe usar el formato AAAA-MM-DD.',
            'disponible_hasta.after_or_equal' => 'La disponibilidad no puede terminar antes de la cosecha.',
            'estado.in' => 'El estado debe ser disponible, agotado o inactivo.',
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
            // Comparar las fechas resultantes, incluso si PATCH cambia solo una.
            if ($validator->errors()->has('fecha_cosecha') || $validator->errors()->has('disponible_hasta')) {
                return;
            }
            if (!$this->isMethod('POST') && !array_key_exists('fecha_cosecha', $entrada)
                && !array_key_exists('disponible_hasta', $entrada)) {
                return;
            }
            $cosecha = array_key_exists('fecha_cosecha', $entrada)
                ? $entrada['fecha_cosecha'] : $this->productoActual?->fecha_cosecha?->format('Y-m-d');
            $limite = array_key_exists('disponible_hasta', $entrada)
                ? $entrada['disponible_hasta'] : $this->productoActual?->disponible_hasta?->format('Y-m-d');
            if ($cosecha !== null && $cosecha !== '' && $limite !== null && $limite !== ''
                && strcmp($limite, $cosecha) < 0) {
                $validator->errors()->add('disponible_hasta', 'La disponibilidad no puede terminar antes de la cosecha.');
            }
        });
    }
}
