<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdministradorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre_completo' => $this->nombre_completo,
            'usuario' => $this->usuario,
            'email' => $this->email,
            'activo' => (bool) $this->activo,
            'nivel' => (int) $this->nivel,
        ];
    }
}
