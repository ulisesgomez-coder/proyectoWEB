<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetalleOrden extends Model
{
    protected $table = 'detalles_orden';
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';
    protected $fillable = [
        'producto_id',
        'nombre_producto',
        'unidad',
        'cantidad',
        'precio_unitario',
        'total_partida'
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'precio_unitario' => 'decimal:2',
            'total_partida' => 'decimal:2'
        ];
    }
}
