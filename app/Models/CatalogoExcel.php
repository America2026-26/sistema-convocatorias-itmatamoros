<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registra cada archivo importado y distingue la version vigente del historial.
 */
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
        self::TYPE_POSITIONS => 'Información Personal Docente',
        self::TYPE_SALARIES => 'Información salarial docente',
        self::TYPE_NON_TEACHING_POSITIONS => 'Información Personal No Docente',
        self::TYPE_NON_TEACHING_SALARIES => 'Información salarial no docente',
    ];

    protected $fillable = [
        'tipo',
        'publicado_por',
        'nombre_archivo',
        'ruta_archivo',
        'storage_disk',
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
