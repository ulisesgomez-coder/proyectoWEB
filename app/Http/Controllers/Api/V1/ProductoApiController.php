<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Http\Requests\Api\Admin\GuardarProductoRequest;
use App\Http\Requests\Api\Admin\ListarProductosRequest;
use App\Http\Resources\Api\Admin\ProductoResource;

class ProductoApiController extends Controller
{
    // GET /api/v1/admin/productos
    public function index(ListarProductosRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $productos = Producto::query()
            ->with('huerto:id,nombre,ciudad')
            ->whereNull('eliminado_en')
            ->orderByDesc('id')
            ->paginate(
                (int) ($datos['per_page'] ?? 5),
                ['*'],
                'page',
                (int) ($datos['page'] ?? 1)
            );

        return response()->json([
            'success' => true,
            'message' => 'Productos consultados correctamente.',
            'data' => [
                'registros' => $productos->getCollection()
                                                    ->map(
                                                        fn (Producto $producto) => $this->formatear($producto)
                                                    )
                                                    ->values(),
                'paginacion' => [
                    'pagina_actual' => $productos->currentPage(),
                    'por_pagina' => $productos->perPage(),
                    'total' => $productos->total(),
                    'ultima_pagina' => $productos->lastPage(),
                ],
            ],
            'errors' => null,
        ], 200);
    }

    // GET /api/v1/admin/productos/{id}
    public function show(string $id): JsonResponse
    {
        $validator = Validator::make(
            ['id' => $id],
            ['id' => ['required', 'integer', 'min:1']],
            [
                'id.integer' => 'El identificador debe ser un número entero.',
                'id.min' => 'El identificador debe ser mayor o igual a 1.',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'El identificador enviado no es válido.',
                'data' => null,
                'errors' => $validator->errors(),
            ], 400);
        }

        $producto = Producto::query()
            ->with('huerto:id,nombre,ciudad')
            ->whereNull('eliminado_en')
            ->find($id);

        if ($producto === null) {
            return response()->json([
                'success' => false,
                'message' => 'El producto solicitado no existe.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Producto consultado correctamente.',
            'data' => $this->formatear($producto),
            'errors' => null,
        ], 200);
    }

    // POST /api/v1/admin/productos
    public function store(GuardarProductoRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $datos['existencias_minimas'] =
            $datos['existencias_minimas'] ?? 0;

        $datos['estado'] = $datos['estado'] ?? 'disponible';

        $producto = Producto::create($datos);

        // Recuperar los valores definitivos almacenados en la tabla.
        $producto->refresh();
        $producto->load('huerto:id,nombre,ciudad');

        return response()->json([
            'success' => true,
            'message' => 'Producto creado correctamente.',
            'data' => $this->formatear($producto),
            'errors' => null,
        ], 201);
    }

    // PUT/PATCH /api/v1/admin/productos/{id}
    public function update(GuardarProductoRequest $request, string $id): JsonResponse
    {
        $validatorId = Validator::make(
            ['id' => $id],
            ['id' => ['required', 'integer', 'min:1']],
            [
                'id.integer' => 'El identificador debe ser un número entero.',
                'id.min' => 'El identificador debe ser mayor o igual a 1.',
            ]
        );

        if ($validatorId->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'El identificador enviado no es válido.',
                'data' => null,
                'errors' => $validatorId->errors(),
            ], 400);
        }

        $producto = Producto::query()
            ->whereNull('eliminado_en')
            ->find($id);

        if ($producto === null) {
            return response()->json([
                'success' => false,
                'message' => 'El producto solicitado no existe.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        $producto->fill($request->validated());
        $producto->save();

        $producto->refresh();
        $producto->load('huerto:id,nombre,ciudad');

        return response()->json([
            'success' => true,
            'message' => 'Producto actualizado correctamente.',
            'data' => $this->formatear($producto),
            'errors' => null,
        ], 200);
    }

    // DELETE /api/v1/admin/productos/{id}
    public function destroy(string $id): JsonResponse
    {
        $validator = Validator::make(
            ['id' => $id],
            ['id' => ['required', 'integer', 'min:1']],
            [
                'id.integer' => 'El identificador debe ser un número entero.',
                'id.min' => 'El identificador debe ser mayor o igual a 1.',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'El identificador enviado no es válido.',
                'data' => null,
                'errors' => $validator->errors(),
            ], 400);
        }

        $producto = Producto::query()
            ->whereNull('eliminado_en')
            ->find($id);

        if ($producto === null) {
            return response()->json([
                'success' => false,
                'message' => 'El producto no existe o ya está eliminado.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        $producto->eliminado_en = now();
        $producto->save();

        return response()->json([
            'success' => true,
            'message' => 'Producto eliminado lógicamente correctamente.',
            'data' => [
                'id' => $producto->id,
                'nombre' => $producto->nombre,
                'eliminado_en' => $producto->eliminado_en->toIso8601String(),
            ],
            'errors' => null,
        ], 200);
    }

    private function formatear(Producto $producto): array
    {
        return (new ProductoResource($producto))->resolve();
    }
}
