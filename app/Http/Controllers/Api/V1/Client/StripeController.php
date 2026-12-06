<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Client\PagoResource;
use App\Models\Pago;
use App\Services\PagosStripe;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Stripe\Webhook;

class StripeController extends Controller
{
    public function checkout(Request $request, PagosStripe $pagos)
    {
        $datos = $request->validate(['orden_id' => ['required', 'integer', 'min:1'], 'clave_operacion' => ['required', 'uuid']]);
        if (array_diff(array_keys($request->all()), ['orden_id', 'clave_operacion'])) {
            throw ValidationException::withMessages(['body' => 'Solo se admite el pedido y la clave del intento.']);
        }
        $resultado = $pagos->iniciar($datos['orden_id'], $request->user()->id, $datos['clave_operacion']);
        return response()->json(['success' => true, 'data' => [
            'url' => $resultado['url'],
            'pago' => (new PagoResource($resultado['pago']))->resolve($request),
        ]]);
    }

    public function webhook(Request $request, PagosStripe $pagos)
    {
        abort_unless(config('integraciones.stripe_enabled') && config('integraciones.stripe_webhook_secret'), 503);
        abort_if(strlen($request->getContent()) > 262144, 413);
        try {
            $evento = Webhook::constructEvent($request->getContent(), $request->header('Stripe-Signature', ''), config('integraciones.stripe_webhook_secret'));
        } catch (\Throwable $error) {
            return response()->json(['error' => 'Firma inválida.'], 400);
        }
        if (!$evento->livemode && in_array($evento->type, ['checkout.session.completed', 'checkout.session.expired'], true)) {
            $sesion = $evento->data->object->toArray();
            $pago = Pago::where('pasarela', 'stripe_test')->find($sesion['metadata']['pago_id'] ?? 0);
            if ($pago) {
                $pagos->aplicar($pago, $sesion);
            }
        }
        return response()->json(['received' => true]);
    }
}
