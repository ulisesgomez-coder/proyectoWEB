<?php

namespace App\Http\Resources\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductoCatalogoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'unidad' => $this->unidad,
            'precio_unitario' => $this->precio_unitario,
            'existencias' => $this->existencias,
            'fecha_cosecha' => $this->fecha_cosecha?->format('Y-m-d'),
            'disponible_hasta' => $this->disponible_hasta?->format('Y-m-d'),
            'imagen_url' => $this->ruta_imagen
                ? (
                    str_starts_with($this->ruta_imagen, 'https://')
                        ? $this->ruta_imagen
                        : asset('storage/'.$this->ruta_imagen)
                )
                : null,
            'huerto' => $this->huerto ? [
                'id' => (int) $this->huerto->id,
                'nombre' => $this->huerto->nombre,
                'ciudad' => $this->huerto->ciudad,
            ] : null,
        ];
    }
}
