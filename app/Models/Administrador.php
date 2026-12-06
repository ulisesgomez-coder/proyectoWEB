<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Administrador extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'administradors';

    protected $fillable = [
        'nombre_completo',
        'usuario',
        'email',
        'password',
        'activo',
        'nivel',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'nivel' => 'integer',
        ];
    }
}
