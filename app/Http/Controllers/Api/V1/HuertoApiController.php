<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Huerto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Http\Requests\Api\Admin\GuardarHuertoRequest;
use App\Http\Requests\Api\Admin\ListarHuertosRequest;
use App\Http\Resources\Api\Admin\HuertoResource;

class HuertoApiController extends Controller
{
    public function index(ListarHuertosRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $huertos = Huerto::query()
            ->with('propietario:id,nombres,apellidos')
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
            'message' => 'Huertos consultados correctamente.',
            'data' => [
                'registros' => $huertos->getCollection()
                                                    ->map(fn (Huerto $huerto) => $this->formatear($huerto))
                                                    ->values(),
                'paginacion' => [
                    'pagina_actual' => $huertos->currentPage(),
                    'por_pagina' => $huertos->perPage(),
                    'total' => $huertos->total(),
                    'ultima_pagina' => $huertos->lastPage(),
                ],
            ],
            'errors' => null,
        ], 200);
    }

    // GET /api/v1/admin/huertos/{id}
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

        // find() devuelve null cuando el registro no existe.
        $huerto = Huerto::query()
            ->with('propietario:id,nombres,apellidos')
            ->whereNull('eliminado_en')
            ->find($id);

        if ($huerto === null) {
            return response()->json([
                'success' => false,
                'message' => 'El huerto solicitado no existe.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Huerto consultado correctamente.',
            'data' => $this->formatear($huerto),
            'errors' => null,
        ], 200);
    }

    // POST /api/v1/admin/huertos
    public function store(GuardarHuertoRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $imagen = $datos['imagen'] ?? null;

        // El archivo no se guarda como una columna de la tabla.
        unset($datos['imagen']);

        $datos['estado'] = $datos['estado'] ?? 'activo';

        $rutaImagen = null;

        try {
            $huerto = DB::transaction(function () use (
                $datos,
                $imagen,
                &$rutaImagen
            ) {
                // Primero obtenemos el ID del nuevo registro.
                $huerto = Huerto::create($datos);

                if ($imagen !== null) {
                    // La extensión se obtiene del tipo de archivo detectado.
                    $extension = match ($imagen->getMimeType()) {
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                        default => throw new \RuntimeException(
                            'Tipo de imagen no admitido.'
                        ),
                    };

                    $nombre = "Huerto_{$huerto->id}_1.{$extension}";

                    // Una carpeta única evita sobrescribir otros archivos.
                    $carpeta = 'huertos/'.Str::uuid();
                    $rutaImagen = $carpeta.'/'.$nombre;

                    $guardada = $imagen->storeAs(
                        $carpeta,
                        $nombre,
                        'public'
                    );

                    if ($guardada === false) {
                        throw new \RuntimeException(
                            'No fue posible almacenar la imagen.'
                        );
                    }

                    $huerto->ruta_imagen = $rutaImagen;
                    $huerto->save();
                }

                $huerto->load('propietario:id,nombres,apellidos');

                return $huerto;
            });
        } catch (\Throwable $exception) {
            // La transacción revierte los datos; limpiamos el archivo aparte.
            if ($rutaImagen !== null) {
                try {
                    if (! Storage::disk('public')->delete($rutaImagen)) {
                        report(new \RuntimeException(
                            'No fue posible limpiar una imagen tras un fallo.'
                        ));
                    }
                } catch (\Throwable $errorLimpieza) {
                    report($errorLimpieza);
                }
            }

            // Laravel registra el detalle y responde con el JSON de error.
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Huerto creado correctamente.',
            'data' => $this->formatear($huerto),
            'errors' => null,
        ], 201);
    }

    // PATCH /api/v1/admin/huertos/{id}
    public function update(GuardarHuertoRequest $request, string $id): JsonResponse
    {
        // Validar el identificador antes de buscar.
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

        // Buscar el registro con find(), como exige la actividad.
        $huerto = Huerto::query()
            ->whereNull('eliminado_en')
            ->find($id);

        if ($huerto === null) {
            return response()->json([
                'success' => false,
                'message' => 'El huerto solicitado no existe.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        // Guardar exclusivamente los campos recibidos y validados.
        $huerto->fill($request->validated());
        $huerto->save();

        // Recargar la información para devolver los valores almacenados.
        $huerto->refresh();
        $huerto->load('propietario:id,nombres,apellidos');

        return response()->json([
            'success' => true,
            'message' => 'Huerto actualizado correctamente.',
            'data' => $this->formatear($huerto),
            'errors' => null,
        ], 200);
    }

    // DELETE /api/v1/admin/huertos/{id}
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

        // Buscar únicamente registros que no estén en la papelera.
        $huerto = Huerto::query()
            ->whereNull('eliminado_en')
            ->find($id);

        if ($huerto === null) {
            return response()->json([
                'success' => false,
                'message' => 'El huerto no existe o ya está en la papelera.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        // Registrar la fecha del borrado lógico.
        $huerto->eliminado_en = now();
        $huerto->save();

        return response()->json([
            'success' => true,
            'message' => 'Huerto enviado a la papelera correctamente.',
            'data' => [
                'id' => $huerto->id,
                'nombre' => $huerto->nombre,
                'eliminado_en' => $huerto->eliminado_en->toIso8601String(),
            ],
            'errors' => null,
        ], 200);
    }

    private function formatear(Huerto $huerto): array
    {
        return (new HuertoResource($huerto))->resolve();
    }
}
