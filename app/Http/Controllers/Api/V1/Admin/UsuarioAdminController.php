<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ListarUsuariosRequest;
use App\Http\Requests\Api\Admin\ActualizarEstadoUsuarioRequest;
use App\Http\Resources\Api\Admin\CuentaAdministradaResource;
use App\Models\Administrador;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;

class UsuarioAdminController extends Controller
{
    // Unificar ambas tablas sin confundir sus identificadores.
    private function cuentas(): Builder
    {
        $clientes = DB::table('usuarios as u')
            ->leftJoin('roles as r', 'r.id', '=', 'u.rol_id')
            ->whereNull('u.eliminado_en')
            ->selectRaw("u.id, 'cliente' as tipo, u.nombres as nombre, u.apellidos,
                NULL as usuario, u.correo as email, u.estado, NULL as nivel,
                u.rol_id, r.nombre as rol_nombre");
        $administradores = DB::table('administradors as a')
            ->selectRaw("a.id, 'administrador' as tipo, a.nombre_completo as nombre,
                NULL as apellidos, a.usuario, a.email,
                CASE WHEN a.activo = 1 THEN 'activo' ELSE 'inactivo' END as estado,
                a.nivel, NULL as rol_id, NULL as rol_nombre");
        return DB::query()->fromSub($clientes->unionAll($administradores), 'cuentas');
    }

    public function index(ListarUsuariosRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $consulta = $this->cuentas();
        if (isset($datos['tipo'])) {
            $consulta->where('tipo', $datos['tipo']);
        }
        $pagina = $consulta->orderBy('tipo')->orderBy('id')->paginate(
            (int)($datos['per_page'] ?? 10),
            ['*'],
            'page',
            (int)($datos['page'] ?? 1)
        );
        return response()->json([
            'success' => true,
            'message' => 'Cuentas consultadas correctamente.',
            'data' => [
                'registros' => CuentaAdministradaResource::collection($pagina->getCollection())->resolve($request),
                'paginacion' => [
                    'pagina_actual' => $pagina->currentPage(),
                    'por_pagina' => $pagina->perPage(),
                    'total' => $pagina->total(),
                    'ultima_pagina' => $pagina->lastPage(),
                ],
            ],
            'errors' => null,
        ]);
    }

    // Catálogo para seleccionar un rol existente de la tabla usuarios.
    public function roles(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Roles consultados correctamente.',
            'data' => DB::table('roles')->orderBy('id')->get(['id', 'nombre', 'descripcion']),
            'errors' => null,
        ]);
    }

    public function updateEstado(ActualizarEstadoUsuarioRequest $request, string $id): JsonResponse
    {
        $datos = $request->validated();
        $actorId = $request->user()->getKey();
        DB::transaction(function () use ($datos, $id, $actorId) {
            // Serializar los cambios administrativos y comprobar permisos actuales.
            $admins = Administrador::orderBy('id')->lockForUpdate()->get();
            $actor = $admins->firstWhere('id', $actorId);
            abort_unless($actor && $actor->activo && $actor->nivel === 3, 403);

            if ($datos['tipo'] === 'administrador') {
                $cuenta = Administrador::find($id);
                abort_if($cuenta === null, 404);
                $activo = array_key_exists('activo', $datos) ? (bool)$datos['activo'] : $cuenta->activo;
                $nivel = array_key_exists('nivel', $datos) ? (int)$datos['nivel'] : $cuenta->nivel;
                // Evitar que el administrador pierda su propio acceso por accidente.
                if ((int)$cuenta->id === (int)$actorId && (!$activo || $nivel !== 3)) {
                    throw new HttpResponseException(response()->json([
                        'success' => false,
                        'message' => 'No puedes desactivar tu propia cuenta ni reducir tu propio nivel.',
                        'data' => null,
                        'errors' => null,
                    ], 409));
                }
                $cambio = $activo !== $cuenta->activo || $nivel !== $cuenta->nivel;
                if ($cambio) {
                    $cuenta->activo = $activo;
                    $cuenta->nivel = $nivel;
                    $cuenta->save();
                    // Las otras sesiones API de esta cuenta deberán iniciar sesión de nuevo.
                    $cuenta->tokens()->delete();
                }
            } else {
                $cuenta = Usuario::whereNull('eliminado_en')->lockForUpdate()->find($id);
                abort_if($cuenta === null, 404);
                if (array_key_exists('estado', $datos)) {
                    $cuenta->estado = $datos['estado'];
                }
                if (array_key_exists('rol_id', $datos)) {
                    $cuenta->rol_id = $datos['rol_id'];
                }
                $cuenta->save();
            }
        });
        $cuenta = $this->cuentas()->where('tipo', $datos['tipo'])->where('id', $id)->first();
        return response()->json([
            'success' => true,
            'message' => 'Cuenta actualizada correctamente.',
            'data' => (new CuentaAdministradaResource($cuenta))->resolve($request),
            'errors' => null,
        ]);
    }
}
