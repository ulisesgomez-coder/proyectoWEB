<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Pago;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PagosStripe
{
    public function __construct(private StripeGateway $gateway)
    {
    }

    public function iniciar(int $ordenId, int $usuarioId, string $clave): array
    {
        abort_unless(config('integraciones.stripe_enabled'), 503);
        app(ExpirarApartados::class)->ejecutar();
        $pago = DB::transaction(function () use ($ordenId, $usuarioId, $clave) {
            Usuario::whereKey($usuarioId)->lockForUpdate()->firstOrFail();
            $orden = Orden::lockForUpdate()->findOrFail($ordenId);
            Gate::authorize('view', $orden);
            $previo = Pago::where('usuario_id', $usuarioId)->where('clave_operacion', $clave)->first();
            if ($previo) {
                abort_unless((int)$previo->orden_id === $ordenId && $previo->pasarela === 'stripe_test', 409);
                return $previo;
            }
            if ($orden->estado === 'procesando_pago') {
                $previo = Pago::where('orden_id', $ordenId)->where('estado', 'procesando')->firstOrFail();
                abort_unless($previo->pasarela === 'stripe_test', 409);
                return $previo;
            }
            abort_unless($orden->estado === 'pendiente' && in_array($orden->tipo, ['pedido', 'apartado'], true), 409);
            abort_unless(bccomp($orden->total, '10.00', 2) >= 0, 422, 'Stripe requiere al menos $10 MXN en este flujo.');
            $pago = Pago::create([
                'usuario_id' => $usuarioId, 'orden_id' => $ordenId,
                'serie' => 'TXN-'.Str::ulid(), 'clave_operacion' => $clave,
                'metodo' => 'tarjeta', 'monto' => $orden->total, 'moneda' => 'MXN',
                'estado' => 'procesando', 'pasarela' => 'stripe_test',
                'respuesta_pasarela' => ['mensaje' => 'Esperando confirmación de Stripe Test.'],
            ]);
            $orden->update(['estado' => 'procesando_pago']);
            return $pago;
        }, 3);
        abort_unless($pago->estado === 'procesando', 409);
        $sesionId = $pago->respuesta_pasarela['checkout_id'] ?? null;
        if ($sesionId) {
            $sesion = $this->gateway->consultar($sesionId);
        } else {
            $frontend = rtrim(config('integraciones.frontend_url'), '/');
            $sesion = $this->gateway->crear([
                'mode' => 'payment', 'payment_method_types' => ['card'],
                'client_reference_id' => (string)$pago->id,
                'metadata' => ['pago_id' => (string)$pago->id, 'serie' => $pago->serie],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'mxn', 'unit_amount' => (int)bcmul($pago->monto, '100', 0),
                        'product_data' => ['name' => 'HuertiCUT · '.$pago->orden->folio],
                    ],
                ]],
                'success_url' => $frontend.'/pagar/'.$pago->orden_id.'?stripe=retorno',
                'cancel_url' => $frontend.'/pagar/'.$pago->orden_id.'?stripe=cancelado',
            ], 'huerticut-'.$pago->serie);
        }
        $pago = $this->aplicar($pago, $sesion);
        return ['pago' => $pago, 'url' => $sesion['status'] === 'open' ? ($sesion['url'] ?? null) : null];
    }

    public function confirmar(Pago $pago): Pago
    {
        if ($pago->estado !== 'procesando') {
            return $pago->load('orden');
        }
        $id = $pago->respuesta_pasarela['checkout_id'] ?? null;
        abort_unless($id, 409, 'Vuelve a abrir el pago para recuperar la sesión de Stripe.');
        return $this->aplicar($pago, $this->gateway->consultar($id));
    }

    public function aplicar(Pago $pago, array $sesion): Pago
    {
        abort_unless(($sesion['livemode'] ?? true) === false &&
            ($sesion['metadata']['serie'] ?? '') === $pago->serie &&
            (string)($sesion['metadata']['pago_id'] ?? '') === (string)$pago->id &&
            (string)($sesion['client_reference_id'] ?? '') === (string)$pago->id &&
            ($sesion['currency'] ?? '') === 'mxn' &&
            (int)($sesion['amount_total'] ?? -1) === (int)bcmul($pago->monto, '100', 0) &&
            str_starts_with($sesion['id'] ?? '', 'cs_test_'), 502);
        DB::transaction(function () use ($pago, $sesion) {
            $orden = Orden::lockForUpdate()->findOrFail($pago->orden_id);
            $actual = Pago::lockForUpdate()->findOrFail($pago->id);
            if ($actual->estado !== 'procesando') {
                return;
            }
            abort_unless($orden->estado === 'procesando_pago', 409);
            $aprobado = ($sesion['payment_status'] ?? '') === 'paid';
            $expirado = !$aprobado && ($sesion['status'] ?? '') === 'expired';
            $actual->referencia = $sesion['id'];
            $actual->estado = $aprobado ? 'aprobado' : ($expirado ? 'rechazado' : 'procesando');
            $actual->pagado_en = $aprobado ? now() : null;
            $actual->respuesta_pasarela = [
                'checkout_id' => $sesion['id'],
                'payment_intent' => $sesion['payment_intent'] ?? null,
                'codigo' => $aprobado ? 'aprobado' : ($expirado ? 'expirado' : 'confirmacion_pendiente'),
                'mensaje' => $aprobado ? 'Stripe Test confirmó el pago. No se cobró dinero real.' :
                    ($expirado ? 'La sesión de Stripe expiró sin pago.' : 'Completa Stripe Checkout o consulta nuevamente su estado.'),
            ];
            $actual->save();
            if ($aprobado || $expirado) {
                $orden->update(['estado' => $aprobado ? 'pagado' : 'pendiente']);
            }
        }, 3);
        app(ExpirarApartados::class)->ejecutar();
        return $pago->fresh()->load('orden');
    }
}
