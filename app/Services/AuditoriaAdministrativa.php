<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AuditoriaAdministrativa
{
    public static function registrar(string $accion, $entidad): void
    {
        DB::table('registros_actividad')->insert([
            'accion' => $accion,
            'entidad_type' => get_class($entidad),
            'entidad_id' => $entidad->id,
            'direccion_ip' => request()->ip(),
            'propiedades' => json_encode(['administrador_id' => auth('admin')->id()]),
            'creado_en' => now(),
            'actualizado_en' => now(),
        ]);
    }
}
