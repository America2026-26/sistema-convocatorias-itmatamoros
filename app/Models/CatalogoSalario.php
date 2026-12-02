<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogoSalario extends Model
{
    protected $fillable = [
        'tipo_personal',
        'clave_presupuestal',
        'sueldo_mensual',
    ];

    protected function casts(): array
    {
        return [
            'sueldo_mensual' => 'decimal:2',
        ];
    }
}
