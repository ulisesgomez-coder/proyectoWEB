<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Producto extends Model
{
    protected $table = 'productos';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'huerto_id',
        'nombre',
        'descripcion',
        'unidad',
        'precio_unitario',
        'existencias',
        'existencias_minimas',
        'fecha_cosecha',
        'disponible_hasta',
        'ruta_imagen',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'precio_unitario' => 'decimal:2',
            'existencias' => 'decimal:3',
            'existencias_minimas' => 'decimal:3',
            'fecha_cosecha' => 'date',
            'disponible_hasta' => 'date',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    public function huerto(): BelongsTo
    {
        return $this->belongsTo(Huerto::class, 'huerto_id');
    }
}
