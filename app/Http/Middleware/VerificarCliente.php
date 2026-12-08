<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class VerificarCliente
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $cliente = $request->user();

        // El token pertenece a un usuario del área cliente.
        if (
            !$cliente instanceof Usuario ||
            $cliente->estado !== 'activo' ||
            $cliente->eliminado_en !== null
        ) {
            return $this->rechazar();
        }

        $esCliente = DB::table('roles')
            ->where('id', $cliente->rol_id)
            ->where('nombre', 'cliente')
            ->exists();

        if (!$esCliente) {
            return $this->rechazar();
        }

        return $next($request);
    }

    private function rechazar(): Response
    {
        return response()->json([
            'success' => false,
            'message' => 'Esta cuenta no tiene acceso al área de clientes.',
            'data' => null,
            'errors' => null,
        ], 403);
    }
}
