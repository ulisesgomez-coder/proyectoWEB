<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Client\LoginClienteRequest;
use App\Http\Requests\Api\Client\RegistroClienteRequest;
use App\Http\Resources\Api\Client\ClienteResource;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    // Registrar un nuevo cliente.
    public function register(
        RegistroClienteRequest $request
    ): JsonResponse {
        $datos = $request->validated();

        $rolId = DB::table('roles')
            ->where('nombre', 'cliente')
            ->value('id');

        if ($rolId === null) {
            report(new \RuntimeException(
                'No está configurado el rol cliente en la tabla roles.'
            ));

            return response()->json([
                'success' => false,
                'message' => 'El registro no está disponible temporalmente.',
                'data' => null,
                'errors' => null,
            ], 500);
        }

        $cliente = new Usuario();

        $cliente->nombres = $datos['nombres'];
        $cliente->apellidos = $datos['apellidos'];
        $cliente->correo = $datos['correo'];
        $cliente->telefono = $datos['telefono'] ?? null;

        // Guardar la contraseña protegida mediante un hash.
        $cliente->contrasena = Hash::make($datos['password']);

        // El servidor asigna el rol y el estado.
        $cliente->rol_id = $rolId;
        $cliente->estado = 'activo';

        $cliente->save();

        return response()->json([
            'success' => true,
            'message' => 'Cliente registrado correctamente.',
            'data' => [
                'cliente' => (
                                                    new ClienteResource($cliente)
                                                )->resolve($request),
            ],
            'errors' => null,
        ], 201);
    }

    // Iniciar sesión y generar el token del cliente.
    public function login(
        LoginClienteRequest $request
    ): JsonResponse {
        $datos = $request->validated();

        $cliente = Usuario::where('correo', $datos['correo'])
            ->whereNull('eliminado_en')
            ->first();

        // Verificar el correo y la contraseña.
        if (
            !$cliente ||
            !Hash::check($datos['password'], $cliente->contrasena)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'El correo o la contraseña son incorrectos.',
                'data' => null,
                'errors' => null,
            ], 401);
        }

        // Comprobar que tenga el rol de cliente.
        $esCliente = DB::table('roles')
            ->where('id', $cliente->rol_id)
            ->where('nombre', 'cliente')
            ->exists();

        if ($cliente->estado !== 'activo' || !$esCliente) {
            return response()->json([
                'success' => false,
                'message' => 'Esta cuenta no tiene acceso al área de clientes.',
                'data' => null,
                'errors' => null,
            ], 403);
        }

        $expiraEn = now()->addHours(8);

        $token = $cliente->createToken(
            'client-token',
            ['client'],
            $expiraEn
        );

        return response()->json([
            'success' => true,
            'message' => 'Inicio de sesión del cliente exitoso.',
            'data' => [
                'cliente' => (
                                                    new ClienteResource($cliente)
                                                )->resolve($request),
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiraEn->toIso8601String(),
            ],
            'errors' => null,
        ], 200);
    }

    // Consultar únicamente el perfil del cliente autenticado.
    public function perfil(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Perfil consultado correctamente.',
            'data' => [
                'cliente' => (
                                                    new ClienteResource($request->user())
                                                )->resolve($request),
            ],
            'errors' => null,
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sesión del cliente cerrada correctamente.',
            'data' => null,
            'errors' => null,
        ], 200);
    }
}
