<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Client\ListarCatalogoRequest;
use App\Http\Resources\Api\Client\ProductoCatalogoResource;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogoController extends Controller
{
    // Consultar el catálogo con paginación.
    public function index(
        ListarCatalogoRequest $request
    ): JsonResponse {
        $datos = $request->validated();

        $productos = $this->productosDisponibles()
            ->orderByDesc('id')
            ->paginate(
                (int) ($datos['per_page'] ?? 10),
                ['*'],
                'page',
                (int) ($datos['page'] ?? 1)
            );

        return response()->json([
            'success' => true,
            'message' => 'Catálogo consultado correctamente.',
            'data' => [
                'registros' => ProductoCatalogoResource::collection(
                    $productos->getCollection()
                )->resolve($request),
                'paginacion' => [
                    'pagina_actual' => $productos->currentPage(),
                    'ultima_pagina' => $productos->lastPage(),
                    'por_pagina' => $productos->perPage(),
                    'total' => $productos->total(),
                ],
            ],
            'errors' => null,
        ], 200);
    }

    // Consultar un producto visible en el catálogo.
    public function show(Request $request, string $id): JsonResponse
    {
        $identificador = filter_var(
            $id,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($identificador === false) {
            return response()->json([
                'success' => false,
                'message' => 'El identificador no es válido.',
                'data' => null,
                'errors' => [
                    'id' => ['El identificador debe ser un entero positivo.'],
                ],
            ], 400);
        }

        $producto = $this->productosDisponibles()
            ->find($identificador);

        if (!$producto) {
            return response()->json([
                'success' => false,
                'message' => 'El producto no está disponible en el catálogo.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Producto consultado correctamente.',
            'data' => (
                                        new ProductoCatalogoResource($producto)
                                    )->resolve($request),
            'errors' => null,
        ], 200);
    }

    // Cifras calculadas con los mismos filtros de disponibilidad que el catálogo.
    public function informacion(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Información pública consultada correctamente.',
            'data' => [
                'productos_disponibles' => $this->productosDisponibles()->count(),
                'huertos_participantes' => $this->productosDisponibles()->distinct()->count('huerto_id'),
            ],
            'errors' => null,
        ], 200);
    }

    private function productosDisponibles(): Builder
    {
        app(\App\Services\ExpirarApartados::class)->ejecutar();
        return Producto::query()
            ->with('huerto')
            ->whereNull('eliminado_en')
            ->where('estado', 'disponible')
            ->where('existencias', '>', 0)
            ->where(function (Builder $consulta) {
                $consulta
                    ->whereNull('disponible_hasta')
                    ->orWhereDate(
                        'disponible_hasta',
                        '>=',
                        now()->toDateString()
                    );
            })
            ->whereHas('huerto', function (Builder $consulta) {
                $consulta
                    ->whereNull('eliminado_en')
                    ->where('estado', 'activo');
            });
    }
}
