<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inconformidad extends Model
{
    public const STATUS_PENDING = 'pendiente';

    public const STATUS_PROCEDENTE = 'procedente';

    public const STATUS_NO_PROCEDENTE = 'no_procedente';

    protected $table = 'inconformidades';

    protected $fillable = [
        'postulacion_id',
        'motivo',
        'documento_path',
        'documento_storage_disk',
        'estatus',
        'resultado_original',
        'documento_resultado_original_path',
        'documento_resultado_original_storage_disk',
        'resultado_original_revisado_por',
        'resultado_original_revisado_en',
        'comentarios_resolucion',
        'revisado_por',
        'revisado_en',
        'documento_resolucion_path',
        'documento_resolucion_storage_disk',
    ];

    protected function casts(): array
    {
        return [
            'resultado_original_revisado_en' => 'datetime',
            'revisado_en' => 'datetime',
        ];
    }

    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por')->withTrashed();
    }

    public function revisorResultadoOriginal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resultado_original_revisado_por')->withTrashed();
    }
}
