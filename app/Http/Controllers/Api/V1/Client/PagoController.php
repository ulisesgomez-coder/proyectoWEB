<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Client\CrearPagoRequest;
use App\Http\Resources\Api\Client\PagoResource;
use App\Http\Resources\Api\Client\PedidoResource;
use App\Models\Orden;
use App\Models\Pago;
use App\Services\PagosSimulados;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PagoController extends Controller
{
    public function index(Request $request)
    {
        $datos = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $pagos = Pago::where('usuario_id', $request->user()->id)->with('orden')->orderByDesc('id')->paginate(10);
        return $this->ok([
            'registros' => PagoResource::collection($pagos->getCollection())->resolve($request),
            'paginacion' => ['pagina_actual' => $pagos->currentPage(), 'ultima_pagina' => $pagos->lastPage(), 'total' => $pagos->total()],
        ]);
    }

    public function operacion(Request $request, string $id)
    {
        app(\App\Services\ExpirarApartados::class)->ejecutar();
        $orden = Orden::with('detalles')->findOrFail($id);
        Gate::authorize('view', $orden);
        abort_unless(in_array($orden->tipo, ['pedido', 'apartado'], true), 404);
        $pago = Pago::where('orden_id', $orden->id)->where('usuario_id', $request->user()->id)->latest('id')->first();
        return $this->ok([
            'operacion' => (new PedidoResource($orden))->resolve($request),
            'ultimo_pago' => $pago ? (new PagoResource($pago->load('orden')))->resolve($request) : null,
            'simulado' => true,
        ]);
    }

    public function store(CrearPagoRequest $request, PagosSimulados $servicio)
    {
        $pago = $servicio->iniciar($request->validated(), $request->user()->id);
        return $this->ok((new PagoResource($pago))->resolve($request));
    }

    public function show(Request $request, string $id)
    {
        $pago = Pago::with('orden')->findOrFail($id);
        abort_unless((int)$pago->usuario_id === (int)$request->user()->id, 403);
        return $this->ok((new PagoResource($pago))->resolve($request));
    }

    public function confirmar(Request $request, string $id, PagosSimulados $servicio)
    {
        $pago = Pago::findOrFail($id);
        abort_unless((int)$pago->usuario_id === (int)$request->user()->id, 403);
        Gate::authorize('view', $pago->orden);
        $resultado = $pago->pasarela === 'stripe_test'
            ? app(\App\Services\PagosStripe::class)->confirmar($pago)
            : $servicio->confirmar($pago);
        return $this->ok((new PagoResource($resultado))->resolve($request));
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'message' => 'Consulta de pago procesada.', 'data' => $data, 'errors' => null]);
    }
}
