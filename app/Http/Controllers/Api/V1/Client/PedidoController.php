<?php
namespace App\Http\Controllers\Api\V1\Client;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Client\CrearPedidoRequest;
use App\Http\Resources\Api\Client\PedidoResource;
use App\Models\Orden;
use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class PedidoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        app(\App\Services\ExpirarApartados::class)->ejecutar();
        $datos = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50']
        ]);
        // El listado siempre se filtra por la cuenta del token, nunca por parámetros del cliente.
        $pedidos = Orden::where('tipo', $this->tipo($request))->where('usuario_id', $request->user()->id)
            ->with('detalles')->orderByDesc('id')->paginate($datos['per_page'] ?? 10);
        return $this->ok('Pedidos consultados correctamente.', [
            'registros' => PedidoResource::collection($pedidos->getCollection())->resolve($request),
            'paginacion' => [
                'pagina_actual' => $pedidos->currentPage(),
                'ultima_pagina' => $pedidos->lastPage(),
                'total' => $pedidos->total()
            ],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        app(\App\Services\ExpirarApartados::class)->ejecutar();
        $pedido = Orden::where('tipo', $this->tipo($request))->findOrFail($id);
        Gate::authorize('view', $pedido);
        return $this->ok('Pedido consultado correctamente.', (new PedidoResource($pedido->load('detalles')))->resolve($request));
    }

    public function store(CrearPedidoRequest $request): JsonResponse
    {
        app(\App\Services\ExpirarApartados::class)->ejecutar();
        $datos = $request->validated();
        $tipo = $this->tipo($request);
        $pedido = DB::transaction(function () use ($datos, $request, $tipo) {
            // Serializar reintentos de la misma cuenta antes de bloquear productos.
            \App\Models\Usuario::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (!empty($datos['clave_operacion'])) {
                $previo = Orden::where('usuario_id', $request->user()->id)
                    ->where('clave_operacion', $datos['clave_operacion'])->first();
                if ($previo) {
                    abort_if($previo->tipo !== $tipo, 409);
                    return $previo;
                }
            }
            $items = $datos['items'] ?? [['producto_id' => $datos['producto_id'], 'cantidad' => $datos['cantidad']]];
            usort($items, fn ($a, $b) => $a['producto_id'] <=> $b['producto_id']);
            $partidas = [];
            $total = '0.00';
            foreach ($items as $item) {
                $producto = Producto::whereNull('eliminado_en')->lockForUpdate()->find($item['producto_id']);
                if (!$producto || $producto->estado !== 'disponible' ||
                    ($producto->disponible_hasta && $producto->disponible_hasta->toDateString() < now()->toDateString()) ||
                    !$producto->huerto()->where('estado', 'activo')->whereNull('eliminado_en')->exists()) {
                    throw ValidationException::withMessages(['producto_id' => 'Un producto ya no está disponible.']);
                }
                if ($tipo === 'apartado' && $producto->disponible_hasta &&
                    \Carbon\Carbon::parse($datos['fecha_limite'])->gt($producto->disponible_hasta->copy()->endOfDay())) {
                    throw ValidationException::withMessages(['fecha_limite' => 'La fecha supera la disponibilidad del producto.']);
                }
                $cantidad = bcadd((string)$item['cantidad'], '0', 3);
                if (in_array($producto->unidad, ['pieza', 'manojo'], true) && bccomp($cantidad, bcadd($cantidad, '0', 0), 3) !== 0) {
                    throw ValidationException::withMessages(['cantidad' => 'Las piezas y los manojos requieren cantidades enteras.']);
                }
                if (bccomp($producto->existencias, $cantidad, 3) < 0) {
                    throw ValidationException::withMessages(['cantidad' => 'No hay existencias suficientes para '.$producto->nombre.'.']);
                }
                $importe = bcadd(bcmul($producto->precio_unitario, $cantidad, 5), '0.005', 2);
                $total = bcadd($total, $importe, 2);
                if (bccomp($total, '9999999999.99', 2) > 0) {
                    throw ValidationException::withMessages(['cantidad' => 'El total supera el importe permitido.']);
                }
                $partidas[] = [$producto, $cantidad, $importe];
            }
            $pedido = Orden::create([
                'folio' => ($tipo === 'apartado' ? 'APT-' : 'PED-').strtoupper((string)Str::ulid()),
                'usuario_id' => $request->user()->id, 'tipo' => $tipo, 'estado' => 'pendiente',
                'subtotal' => $total, 'total' => $total, 'notas' => $datos['notas'] ?? null,
                'fecha_solicitud' => now(), 'fecha_limite' => $datos['fecha_limite'] ?? null,
                'clave_operacion' => $datos['clave_operacion'] ?? null,
            ]);
            foreach ($partidas as [$producto, $cantidad, $importe]) {
                $pedido->detalles()->create([
                    'producto_id' => $producto->id, 'nombre_producto' => $producto->nombre,
                    'unidad' => $producto->unidad, 'cantidad' => $cantidad,
                    'precio_unitario' => $producto->precio_unitario, 'total_partida' => $importe,
                ]);
                $producto->existencias = bcsub($producto->existencias, $cantidad, 3);
                $producto->save();
                $this->movimiento($pedido, $producto, $cantidad, 'salida', 'Reserva por '.$tipo);
            }
            return $pedido;
        }, 3);
        return $this->ok(
            'Operación registrada correctamente. No se ha realizado ningún pago.',
            (new PedidoResource($pedido->load('detalles')))->resolve($request),
            201
        );
    }

    private function tipo(Request $request): string
    {
        return $request->is('api/v1/client/mis-apartados*') ? 'apartado' : 'pedido';
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        app(\App\Services\ExpirarApartados::class)->ejecutar();
        $pedido = DB::transaction(function () use ($id, $request) {
            $pedido = Orden::where('tipo', $this->tipo($request))->lockForUpdate()->findOrFail($id);
            Gate::authorize('cancel', $pedido);
            abort_if($pedido->estado !== 'pendiente', 409);
            foreach ($pedido->detalles()->orderBy('producto_id')->get() as $detalle) {
                $producto = Producto::lockForUpdate()->findOrFail($detalle->producto_id);
                $existencias = bcadd($producto->existencias, $detalle->cantidad, 3);
                abort_if(bccomp($existencias, '999999999.999', 3) > 0, 409);
                $producto->existencias = $existencias;
                $producto->save();
                $this->movimiento($pedido, $producto, $detalle->cantidad, 'entrada', 'Devolución por cancelación');
            }
            $pedido->estado = 'cancelado';
            $pedido->fecha_finalizacion = now();
            $pedido->save();
            return $pedido;
        }, 3);
        return $this->ok('Pedido cancelado correctamente.', (new PedidoResource($pedido->load('detalles')))->resolve($request));
    }

    private function movimiento(Orden $pedido, Producto $producto, string $cantidad, string $tipo, string $motivo): void
    {
        DB::table('movimientos_inventario')->insert([
            'producto_id' => $producto->id,
            'usuario_id' => $pedido->usuario_id,
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'existencias_resultantes' => $producto->existencias,
            'motivo' => $motivo,
            'referencia_type' => Orden::class,
            'referencia_id' => $pedido->id,
            'creado_en' => now(),
            'actualizado_en' => now(),
        ]);
    }

    private function ok(string $message, mixed $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'errors' => null
        ], $status);
    }
}
