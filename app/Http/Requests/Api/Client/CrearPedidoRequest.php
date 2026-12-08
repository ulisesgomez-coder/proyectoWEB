<?php

namespace App\Http\Requests\Api\Client;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CrearPedidoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof \App\Models\Usuario;
    }

    public function rules(): array
    {
        return [
            'producto_id' => ['required_without:items', \Illuminate\Validation\Rule::prohibitedIf($this->has('items')), 'integer', 'min:1'],
            'cantidad' => ['required_without:items', \Illuminate\Validation\Rule::prohibitedIf($this->has('items')), 'numeric', 'decimal:0,3', 'between:0.001,1000'],
            'items' => ['required_without:producto_id', 'array', 'min:1', 'max:50'],
            'items.*' => ['array:producto_id,cantidad'],
            'items.*.producto_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.cantidad' => ['required', 'numeric', 'decimal:0,3', 'between:0.001,1000'],
            'notas' => ['nullable', 'string', 'max:1000'],
            'clave_operacion' => ['nullable', 'uuid'],
            'fecha_limite' => $this->is('api/v1/client/mis-apartados*')
                ? ['required', 'date', 'after:now', 'before_or_equal:'.now()->addDay()->toIso8601String()]
                : ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach (array_keys($this->all()) as $campo) {
                if (!in_array($campo, ['producto_id', 'cantidad', 'items', 'notas', 'clave_operacion', 'fecha_limite'], true)) {
                    $v->errors()->add($campo, 'Este campo no está permitido; la cuenta y el precio los decide el servidor.');
                }
            }
        });
    }

    public function messages(): array
    {
        return ['items.required_without' => 'Selecciona productos para continuar.',
            'items.min' => 'El pedido no puede estar vacío.',
            'items.*.producto_id.distinct' => 'No repitas productos.',
            'fecha_limite.after' => 'La fecha límite debe ser futura.',
            'fecha_limite.before_or_equal' => 'El apartado puede durar como máximo 24 horas.'];
    }
}
