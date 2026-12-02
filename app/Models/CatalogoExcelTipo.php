<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogoExcelTipo extends Model
{
    protected $primaryKey = 'tipo';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tipo',
        'nombre',
    ];
}
