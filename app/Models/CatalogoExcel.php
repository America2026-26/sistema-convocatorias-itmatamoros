<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogoExcel extends Model
{
    public const TYPE_POSITIONS = 'plazas';

    public const TYPE_SALARIES = 'salarios';

    public const TYPE_NON_TEACHING_POSITIONS = 'plazas_no_docentes';

    public const TYPE_NON_TEACHING_SALARIES = 'salarios_no_docentes';

    /**
     * @var array<string, string>
     */
    public const TYPES = [
        self::TYPE_POSITIONS => 'Información de plazas docentes',
        self::TYPE_SALARIES => 'Información salarial docente',
        self::TYPE_NON_TEACHING_POSITIONS => 'Información de plazas no docentes',
        self::TYPE_NON_TEACHING_SALARIES => 'Información salarial no docente',
    ];

    protected $fillable = [
        'tipo',
        'publicado_por',
        'nombre_archivo',
        'ruta_archivo',
        'registros_importados',
        'es_actual',
    ];

    protected function casts(): array
    {
        return [
            'registros_importados' => 'integer',
            'es_actual' => 'boolean',
        ];
    }

    public function publicador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publicado_por');
    }
}
