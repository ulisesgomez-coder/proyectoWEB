<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Client\ActualizarPerfilRequest;
use App\Http\Resources\Api\Client\ClienteResource;
use Illuminate\Http\JsonResponse;

class PerfilController extends Controller
{
    public function update(
        ActualizarPerfilRequest $request
    ): JsonResponse {
        // La cuenta se identifica mediante el token.
        $cliente = $request->user();

        $datos = $request->validated();

        // Asignar únicamente los campos permitidos.
        foreach (['nombres', 'apellidos', 'correo', 'telefono'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cliente->{$campo} = $datos[$campo];
            }
        }

        // Un correo nuevo no debe conservar la verificación del anterior.
        if ($cliente->isDirty('correo')) {
            $cliente->correo_verificado_en = null;
        }

        $cliente->save();

        return response()->json([
            'success' => true,
            'message' => 'Perfil actualizado correctamente.',
            'data' => [
                'cliente' => (
                                                    new ClienteResource($cliente)
                                                )->resolve($request),
            ],
            'errors' => null,
        ], 200);
    }
}
