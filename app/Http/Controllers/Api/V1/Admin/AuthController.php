<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\LoginRequest;
use App\Http\Resources\Api\Admin\AdministradorResource;
use App\Models\Administrador;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $administrador = Administrador::where(
            'email',
            $datos['email']
        )->first();

        // Comprobar que la cuenta existe y la contraseña coincide.
        if (
            !$administrador ||
            !Hash::check($datos['password'], $administrador->password)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'El correo electrónico o la contraseña son incorrectos.',
                'data' => null,
                'errors' => null,
            ], 401);
        }

        // Reutilizar el Gate existente: cuenta activa y nivel permitido.
        if (
            Gate::forUser($administrador)->denies('consultar')
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Esta cuenta no tiene nivel y permisos administrativos',
                'data' => null,
                'errors' => null,
            ], 403);
        }

        // El token de esta sesión tendrá una duración de ocho horas.
        $expiraEn = now()->addHours(8);

        $token = $administrador->createToken(
            'admin-token',
            ['admin'],
            $expiraEn
        );

        return response()->json([
            'success' => true,
            'message' => 'Inicio de sesión exitoso!.',
            'data' => [
                'administrador' => (
                                                    new AdministradorResource($administrador)
                                                )->resolve($request),
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiraEn->toIso8601String(),
            ],
            'errors' => null,
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        $administrador = $request->user();

        return response()->json([
            'success' => true,
            'message' => 'Administrador consultado correctamente.',
            'data' => [
                'administrador' => (
                                                    new AdministradorResource($administrador)
                                                )->resolve($request),
            ],
            'errors' => null,
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        // Eliminar únicamente el token utilizado en esta solicitud.
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sesión cerrada correctamente.',
            'data' => null,
            'errors' => null,
        ], 200);
    }
}
