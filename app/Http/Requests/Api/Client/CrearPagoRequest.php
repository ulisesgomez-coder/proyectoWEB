<?php

namespace App\Http\Requests\Api\Client;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CrearPagoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof \App\Models\Usuario;
    }

    public function rules(): array
    {
        return [
            'orden_id' => ['required', 'integer', 'min:1'],
            'metodo' => ['required', 'in:tarjeta,transferencia'],
            'instrumento_prueba' => ['required', 'in:aprobacion,rechazo,sin_fondos'],
            'clave_operacion' => ['required', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach (array_keys($this->all()) as $campo) {
                if (!in_array($campo, ['orden_id', 'metodo', 'instrumento_prueba', 'clave_operacion'], true)) {
                    $v->errors()->add($campo, 'No se permite enviar montos, usuarios, estados, referencias ni otros campos.');
                }
            }
        });
    }
}
