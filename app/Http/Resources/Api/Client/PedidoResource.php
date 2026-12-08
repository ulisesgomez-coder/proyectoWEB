<?php

namespace App\Http\Resources\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PedidoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int)$this->id,
            'usuario_id' => (int)$this->usuario_id,
            'tipo' => $this->tipo,
            'fecha_limite' => $this->fecha_limite?->toIso8601String(),
            'folio' => $this->folio,
            'estado' => $this->estado,
            'subtotal' => $this->subtotal,
            'total' => $this->total,
            'notas' => $this->notas,
            'fecha_solicitud' => $this->fecha_solicitud?->toIso8601String(),
            'fecha_finalizacion' => $this->fecha_finalizacion?->toIso8601String(),
            'detalles' => $this->detalles->map(fn ($d) => [
                'producto_id' => (int)$d->producto_id,
                'nombre_producto' => $d->nombre_producto,
                'unidad' => $d->unidad,
                'cantidad' => $d->cantidad,
                'precio_unitario' => $d->precio_unitario,
                'total_partida' => $d->total_partida,
            ])->values(),
        ];
    }
}
