<?php
namespace App\Services;
use App\Models\Orden;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;

class ExpirarApartados
{
    public function ejecutar(): void
    {
        Orden::where('tipo', 'apartado')->where('estado', 'pendiente')
            ->where('fecha_limite', '<=', now())->select('id')->chunkById(100, function ($lote) {
                foreach ($lote as $registro) {
                    DB::transaction(function () use ($registro) {
                        $orden = Orden::lockForUpdate()->findOrFail($registro->id);
                        if ($orden->estado !== 'pendiente' || $orden->fecha_limite->isFuture()) {
                            return;
                        }
                        foreach ($orden->detalles()->orderBy('producto_id')->get() as $detalle) {
                            $producto = Producto::lockForUpdate()->findOrFail($detalle->producto_id);
                            $producto->existencias = bcadd($producto->existencias, $detalle->cantidad, 3);
                            $producto->save();
                            DB::table('movimientos_inventario')->insert([
                                'producto_id' => $producto->id, 'usuario_id' => $orden->usuario_id,
                                'tipo' => 'entrada', 'cantidad' => $detalle->cantidad,
                                'existencias_resultantes' => $producto->existencias,
                                'motivo' => 'Devolución por apartado expirado',
                                'referencia_type' => Orden::class, 'referencia_id' => $orden->id,
                                'creado_en' => now(), 'actualizado_en' => now(),
                            ]);
                        }
                        $orden->update(['estado' => 'expirado', 'fecha_finalizacion' => now()]);
                    }, 3);
                }
            });
    }
}
