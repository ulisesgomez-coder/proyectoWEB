<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Orden extends Model
{
    protected $table = 'ordenes';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';
    protected $fillable = [
        'folio',
        'usuario_id',
        'tipo',
        'estado',
        'subtotal',
        'total',
        'notas',
        'fecha_solicitud',
        'fecha_finalizacion', 'fecha_limite', 'clave_operacion'
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
            'fecha_solicitud' => 'datetime',
            'fecha_finalizacion' => 'datetime', 'fecha_limite' => 'datetime'
        ];
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleOrden::class, 'orden_id');
    }
}
