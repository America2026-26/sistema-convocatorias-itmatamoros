<?php

namespace App\Services;

use App\Models\Convocatoria;
use Carbon\Carbon;

class ConvocatoriaScheduleService
{
    public const REVIEW_MIN_BUSINESS_DAYS = 15;

    public const REVIEW_MAX_BUSINESS_DAYS = 30;

    public const INCONFORMITY_NATURAL_DAYS = 10;

    public function __construct(private BusinessDayCalendar $businessDays) {}

    public function calculate(
        Convocatoria $convocatoria,
        ?Carbon $preliminaryDate = null,
        ?Carbon $definitiveDate = null,
    ): array {
        $publication = $convocatoria->fecha_publicacion
            ?? $convocatoria->fecha_inicio;
        $publication = $publication->copy()->startOfDay();
        $receptionStart = $convocatoria->fecha_inicio->copy()->startOfDay();
        $receptionEnd = $convocatoria->fecha_fin->copy()->startOfDay();
        $globalLimit = $this->businessDays->naturalDeadline(
            $publication,
            Convocatoria::PUBLICATION_VALIDITY_DAYS,
        );
        $reviewStart = $this->businessDays->nextBusinessDay(
            $receptionEnd->copy()->addDay(),
        );
        $preliminaryMinimum = $this->businessDays->addBusinessDays(
            $receptionEnd,
            self::REVIEW_MIN_BUSINESS_DAYS,
        );
        $preliminaryMaximum = $this->businessDays->addBusinessDays(
            $receptionEnd,
            self::REVIEW_MAX_BUSINESS_DAYS,
        );
        $preliminaryMinimum = $preliminaryMinimum->lessThan($reviewStart)
            ? $reviewStart
            : $preliminaryMinimum;

        $preliminaryDate = $preliminaryDate?->copy()->startOfDay();
        $definitiveDate = $definitiveDate?->copy()->startOfDay();
        $inconformityStart = null;
        $inconformityEnd = null;
        $definitiveTarget = $globalLimit->copy();

        if ($preliminaryDate !== null) {
            $inconformityStart = $preliminaryDate->copy();
            $inconformityEnd = $this->businessDays->naturalDeadline(
                $preliminaryDate,
                self::INCONFORMITY_NATURAL_DAYS,
            );
            $definitiveTarget = $globalLimit->lessThan($inconformityEnd)
                ? $globalLimit->copy()
                : $inconformityEnd->copy();
        }

        $reviewDaysUsed = $preliminaryDate === null
            ? null
            : $this->businessDays->businessDaysBetween($reviewStart, $preliminaryDate);

        return [
            'fecha_publicacion' => $publication->toDateString(),
            'fecha_recepcion_inicio' => $receptionStart->toDateString(),
            'fecha_recepcion_fin' => $receptionEnd->toDateString(),
            'fecha_inicio_revision' => $reviewStart->toDateString(),
            'fecha_preliminar_minima' => $preliminaryMinimum->toDateString(),
            'fecha_preliminar_maxima' => $preliminaryMaximum->toDateString(),
            'fecha_preliminar_real' => $preliminaryDate?->toDateString(),
            'dias_revision_utilizados' => $reviewDaysUsed,
            'fecha_inconformidad_inicio' => $inconformityStart?->toDateString(),
            'fecha_inconformidad_fin' => $inconformityEnd?->toDateString(),
            'fecha_definitivo_objetivo' => $definitiveTarget->toDateString(),
            'fecha_definitivo_real' => $definitiveDate?->toDateString(),
            'fecha_limite_global' => $globalLimit->toDateString(),
            'dias_totales_maximos' => 60,
            'unidad_revision' => 'dias habiles',
        ];
    }

    public function reminders(Convocatoria $convocatoria): array
    {
        $schedule = $convocatoria->schedule();
        if ($schedule === []) {
            $schedule = $this->calculate($convocatoria);
        }
        $today = today()->startOfDay();
        $steps = [
            [
                'nombre' => 'Recepción de documentos',
                'fecha' => $schedule['fecha_recepcion_fin'] ?? null,
                'realizada' => $today->greaterThan(
                    Carbon::parse($schedule['fecha_recepcion_fin'] ?? $today->toDateString()),
                ),
            ],
            [
                'nombre' => 'Dictamen preliminar',
                'fecha' => $schedule['fecha_preliminar_real']
                    ?? $schedule['fecha_preliminar_maxima']
                    ?? null,
                'realizada' => is_string($schedule['fecha_preliminar_real'] ?? null),
            ],
            [
                'nombre' => 'Cierre de inconformidad',
                'fecha' => $schedule['fecha_inconformidad_fin'] ?? null,
                'realizada' => is_string($schedule['fecha_definitivo_real'] ?? null),
            ],
            [
                'nombre' => 'Dictamen definitivo',
                'fecha' => $schedule['fecha_definitivo_real']
                    ?? $schedule['fecha_definitivo_objetivo']
                    ?? $schedule['fecha_limite_global']
                    ?? null,
                'realizada' => is_string($schedule['fecha_definitivo_real'] ?? null),
            ],
        ];

        $reminders = [];
        foreach ($steps as $step) {
            if (! is_string($step['fecha']) || $step['realizada']) {
                continue;
            }

            $date = Carbon::parse($step['fecha'])->startOfDay();
            $daysRemaining = today()->diffInDays($date, false);
            $reminders[] = [
                'nombre' => $step['nombre'],
                'fecha' => $date,
                'dias_restantes' => (int) $daysRemaining,
                'vencido' => $daysRemaining < 0,
            ];
        }

        return $reminders;
    }
}
