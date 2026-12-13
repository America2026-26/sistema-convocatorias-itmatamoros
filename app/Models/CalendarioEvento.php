<?php

namespace App\Models;

use Database\Factories\CalendarioEventoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $titulo
 * @property Carbon $fecha
 * @property bool $es_no_laborable
 * @property string|null $descripcion
 */
class CalendarioEvento extends Model
{
    /** @use HasFactory<CalendarioEventoFactory> */
    use HasFactory;

    protected $fillable = [
        'titulo',
        'fecha',
        'es_no_laborable',
        'descripcion',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'es_no_laborable' => 'boolean',
        ];
    }
}
