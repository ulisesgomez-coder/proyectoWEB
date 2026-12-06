<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pago extends Model
{
    protected $table = 'transacciones';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';
    protected $fillable = [
        'orden_id', 'usuario_id', 'serie', 'clave_operacion', 'pasarela',
        'moneda', 'instrumento_prueba', 'referencia', 'metodo', 'estado',
        'monto', 'pagado_en', 'respuesta_pasarela',
    ];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'pagado_en' => 'datetime', 'respuesta_pasarela' => 'array'];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }
}
