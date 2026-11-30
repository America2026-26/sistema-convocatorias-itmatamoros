<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConvocatoriaExcel extends Model
{
    public const TYPE_SALARIES = 'salarios';

    public const TYPE_POSITIONS = 'plazas';

    /**
     * @var array<string, string>
     */
    public const TYPES = [
        self::TYPE_SALARIES => 'Información salarial por plaza',
        self::TYPE_POSITIONS => 'Información de plazas',
    ];

    protected $fillable = [
        'convocatoria_id',
        'publicado_por',
        'tipo',
        'nombre_archivo',
        'ruta_archivo',
        'es_actual',
    ];

    protected function casts(): array
    {
        return [
            'es_actual' => 'boolean',
        ];
    }

    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    public function publicador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publicado_por');
    }
}
