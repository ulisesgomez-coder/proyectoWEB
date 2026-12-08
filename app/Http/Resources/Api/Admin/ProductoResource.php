<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'unidad' => $this->unidad,
            'precio_unitario' => $this->precio_unitario,
            'existencias' => $this->existencias,
            'existencias_minimas' => $this->existencias_minimas,
            'fecha_cosecha' => $this->fecha_cosecha?->format('Y-m-d'),
            'disponible_hasta' => $this->disponible_hasta?->format('Y-m-d'),
            'estado' => $this->estado,
            'huerto' => $this->huerto ? [
                'id' => $this->huerto->id,
                'nombre' => $this->huerto->nombre,
                'ciudad' => $this->huerto->ciudad,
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
