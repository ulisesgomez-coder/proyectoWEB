<?php

namespace App\Http\Resources\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PagoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int)$this->id,
            'usuario_id' => (int)$this->usuario_id,
            'orden_id' => (int)$this->orden_id,
            'folio' => $this->orden->folio,
            'tipo_operacion' => $this->orden->tipo,
            'estado_operacion' => $this->orden->estado,
            'serie' => $this->serie,
            'referencia' => $this->referencia,
            'metodo' => $this->metodo,
            'monto' => $this->monto,
            'moneda' => $this->moneda,
            'estado' => $this->estado,
            'pasarela' => $this->pasarela,
            'simulado' => in_array($this->pasarela, ['huerticut_simulada', 'stripe_test'], true),
            'creado_en' => $this->creado_en?->toIso8601String(),
            'pagado_en' => $this->pagado_en?->toIso8601String(),
            'mensaje' => $this->respuesta_pasarela['mensaje'] ?? 'En espera de confirmación.',
            'codigo' => $this->respuesta_pasarela['codigo'] ?? null,
        ];
    }
}
