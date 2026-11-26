<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inconformidad extends Model
{
    public const STATUS_PENDING = 'pendiente';

    public const STATUS_PROCEDENTE = 'procedente';

    public const STATUS_NO_PROCEDENTE = 'no_procedente';

    public const OPEN_RESOLUTION_PERIOD_DAYS = 10;

    public const CLOSED_RESOLUTION_PERIOD_DAYS = 60;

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

    public function resolutionDeadline(Convocatoria $convocatoria): ?Carbon
    {
        return match ($convocatoria->tipo_concurso) {
            'Abierta' => $this->openResolutionDeadline(),
            'Cerrada' => $convocatoria->fecha_publicacion?->copy()
                ->startOfDay()
                ->addDays(self::CLOSED_RESOLUTION_PERIOD_DAYS)
                ->endOfDay(),
            default => null,
        };
    }

    public function resolutionDeadlineRule(Convocatoria $convocatoria): ?string
    {
        return match ($convocatoria->tipo_concurso) {
            'Abierta' => 'La Comisión dispone de 10 días naturales después del cierre del periodo de inconformidad.',
            'Cerrada' => 'La resolución debe emitirse dentro de los 60 días naturales siguientes a la publicación inicial de la convocatoria.',
            default => null,
        };
    }

    public function isResolutionOverdue(Convocatoria $convocatoria): bool
    {
        $deadline = $this->resolutionDeadline($convocatoria);

        return $this->estatus === self::STATUS_PENDING
            && $deadline !== null
            && now()->greaterThan($deadline);
    }

    private function openResolutionDeadline(): ?Carbon
    {
        $appealPeriodEnd = $this->resultado_original_revisado_en?->copy()
            ->startOfDay()
            ->addDays(Postulacion::INCONFORMITY_PERIOD_DAYS)
            ->endOfDay();

        return $appealPeriodEnd?->copy()
            ->startOfDay()
            ->addDays(self::OPEN_RESOLUTION_PERIOD_DAYS)
            ->endOfDay();
    }
}
