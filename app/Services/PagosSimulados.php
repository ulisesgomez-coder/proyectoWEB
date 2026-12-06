<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Pago;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PagosSimulados
{
    public function iniciar(array $datos, int $usuarioId): Pago
    {
        abort_unless(app()->environment(['local', 'testing']), 503);
        app(ExpirarApartados::class)->ejecutar();
        $pago = DB::transaction(function () use ($datos, $usuarioId) {
            \App\Models\Usuario::whereKey($usuarioId)->lockForUpdate()->firstOrFail();
            $orden = Orden::lockForUpdate()->findOrFail($datos['orden_id']);
            Gate::authorize('view', $orden);
            abort_unless(in_array($orden->tipo, ['pedido', 'apartado'], true), 409);
            $previo = Pago::where('usuario_id', $usuarioId)->where('clave_operacion', $datos['clave_operacion'])->first();
            if ($previo) {
                abort_if((int)$previo->orden_id !== (int)$orden->id || $previo->metodo !== $datos['metodo'] ||
                    $previo->instrumento_prueba !== $datos['instrumento_prueba'], 409);
                return $previo;
            }
            // Recuperar el intento pendiente aunque se haya recargado el navegador.
            if ($orden->estado === 'procesando_pago') {
                return Pago::where('orden_id', $orden->id)->where('estado', 'procesando')->firstOrFail();
            }
            abort_if($orden->estado !== 'pendiente', 409);
            if (bccomp($orden->total, '0.00', 2) <= 0) {
                throw ValidationException::withMessages(['orden_id' => 'El monto del pedido debe ser mayor que cero.']);
            }
            $pago = Pago::create([
                'usuario_id' => $usuarioId, 'orden_id' => $orden->id,
                'serie' => 'TXN-'.strtoupper((string)Str::ulid()),
                'clave_operacion' => $datos['clave_operacion'],
                'pasarela' => 'huerticut_simulada', 'moneda' => 'MXN',
                'metodo' => $datos['metodo'], 'instrumento_prueba' => $datos['instrumento_prueba'],
                'estado' => 'procesando', 'monto' => $orden->total,
                'respuesta_pasarela' => ['mensaje' => 'Esperando confirmación de la pasarela simulada.'],
            ]);
            // Mientras el resultado sea incierto, no cancelar ni devolver inventario.
            $orden->update(['estado' => 'procesando_pago']);
            return $pago;
        }, 3);
        return $this->confirmar($pago);
    }

    public function confirmar(Pago $pago): Pago
    {
        abort_unless(app()->environment(['local', 'testing']), 503);
        if ($pago->estado !== 'procesando') {
            return $pago->load('orden');
        }
        try {
            $url = rtrim((string)config('pagos.url'), '/');
            $partes = parse_url($url);
            if (($partes['scheme'] ?? '') !== 'http' || !in_array($partes['host'] ?? '', ['127.0.0.1', 'localhost'], true)) {
                throw new \RuntimeException('La simulación solo admite una dirección local.');
            }
            $archivo = config('pagos.clave_archivo');
            $clave = is_file($archivo) ? trim(file_get_contents($archivo)) : '';
            if (strlen($clave) < 32) {
                throw new \RuntimeException('Falta iniciar la pasarela simulada.');
            }
            $respuesta = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(2)->timeout(6)
                ->withHeaders(['X-Simulador-Clave' => $clave])
                ->post($url.'/pagos', [
                    'serie' => $pago->serie, 'orden_id' => (int)$pago->orden_id,
                    'monto' => $pago->monto, 'moneda' => $pago->moneda,
                    'metodo' => $pago->metodo, 'instrumento' => $pago->instrumento_prueba,
                ])->throw()->json();
            // Nunca aprobar solo porque HTTP devolvió 200: verificar la operación y el importe.
            if (!is_array($respuesta) || ($respuesta['serie'] ?? null) !== $pago->serie ||
                ($respuesta['orden_id'] ?? null) !== (int)$pago->orden_id ||
                ($respuesta['monto'] ?? null) !== $pago->monto ||
                ($respuesta['moneda'] ?? null) !== 'MXN' ||
                ($respuesta['metodo'] ?? null) !== $pago->metodo ||
                !in_array($respuesta['estado'] ?? '', ['aprobado', 'rechazado'], true) ||
                !preg_match('/^SIM-[A-F0-9]{32}$/', $respuesta['referencia'] ?? '') ||
                !is_string($respuesta['mensaje'] ?? null) || strlen($respuesta['mensaje']) > 250 ||
                !in_array($respuesta['codigo'] ?? '', ['aprobado', 'rechazado', 'fondos_insuficientes'], true) ||
                (($respuesta['estado'] === 'aprobado') !== ($respuesta['codigo'] === 'aprobado'))) {
                throw new \RuntimeException('Respuesta de pago inválida.');
            }
            $fecha = $respuesta['estado'] === 'aprobado' ? \Carbon\Carbon::parse($respuesta['pagado_en'] ?? 'invalid') : null;
            if ($fecha && ($fecha->gt(now()->addMinutes(5)) || $fecha->lt($pago->creado_en->copy()->subMinutes(5)))) {
                throw new \RuntimeException('Fecha de pago inválida.');
            }
            DB::transaction(function () use ($pago, $respuesta, $fecha) {
                $orden = Orden::lockForUpdate()->findOrFail($pago->orden_id);
                $actual = Pago::lockForUpdate()->findOrFail($pago->id);
                if ($actual->estado !== 'procesando') {
                    return;
                }
                abort_if($orden->estado !== 'procesando_pago', 409);
                $actual->update([
                    'estado' => $respuesta['estado'], 'referencia' => $respuesta['referencia'],
                    'pagado_en' => $fecha,
                    'respuesta_pasarela' => array_intersect_key($respuesta, array_flip([
                        'serie', 'orden_id', 'monto', 'moneda', 'metodo', 'estado',
                        'referencia', 'codigo', 'mensaje', 'pagado_en',
                    ])),
                ]);
                $orden->update(['estado' => $respuesta['estado'] === 'aprobado' ? 'pagado' : 'pendiente']);
            }, 3);
        } catch (\Throwable $e) {
            // Un timeout no demuestra rechazo. Mantener la misma referencia para conciliar.
            Pago::whereKey($pago->id)->where('estado', 'procesando')->update([
                'respuesta_pasarela' => json_encode([
                    'codigo' => 'confirmacion_pendiente',
                    'mensaje' => 'No se pudo confirmar con la pasarela. Revisa que esté iniciada y consulta de nuevo este mismo pago.',
                ]),
            ]);
        }
        app(ExpirarApartados::class)->ejecutar();
        return $pago->fresh()->load('orden');
    }
}
