<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HuertoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'direccion' => $this->direccion,
            'ciudad' => $this->ciudad,
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'area_m2' => $this->area_m2,
            'estado' => $this->estado,
            'propietario' => $this->propietario ? [
                'id' => $this->propietario->id,
                'nombres' => $this->propietario->nombres,
                'apellidos' => $this->propietario->apellidos,
            ] : null,
            'ruta_imagen' => $this->ruta_imagen,
            'imagen_url' => $this->ruta_imagen
                ? (
                    str_starts_with($this->ruta_imagen, 'https://')
                        ? $this->ruta_imagen
                        : asset('storage/'.$this->ruta_imagen)
                )
                : null,
            'creado_en' => $this->creado_en?->toIso8601String(),
            'actualizado_en' => $this->actualizado_en?->toIso8601String(),
        ];
    }
}
