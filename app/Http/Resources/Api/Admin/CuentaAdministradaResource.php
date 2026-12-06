<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CuentaAdministradaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int)$this->id,
            'tipo' => $this->tipo,
            'nombre' => $this->nombre,
            'apellidos' => $this->apellidos,
            'usuario' => $this->usuario,
            'email' => $this->email,
            'estado' => $this->estado,
            'nivel' => $this->nivel === null ? null : (int)$this->nivel,
            'rol' => $this->rol_id === null ? null : [
                'id' => (int)$this->rol_id,
                'nombre' => $this->rol_nombre,
            ],
        ];
    }
}
