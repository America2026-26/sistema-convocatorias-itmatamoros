<?php

namespace App\Services;

use App\Models\CalendarioEvento;
use Carbon\Carbon;
use InvalidArgumentException;

class BusinessDayCalendar
{
    /**
     * @var array<string, true>|null
     */
    private ?array $nonWorkingDateSet = null;

    public function addBusinessDays(Carbon $date, int $days): Carbon
    {
        if ($days < 0) {
            throw new InvalidArgumentException('El número de días hábiles no puede ser negativo.');
        }

        $result = $date->copy()->startOfDay();
        $remainingDays = $days;

        while ($remainingDays > 0) {
            $result->addDay();

            if ($this->isBusinessDay($result)) {
                $remainingDays--;
            }
        }

        return $result;
    }

    public function naturalDeadline(Carbon $startDate, int $days): Carbon
    {
        if ($days < 1) {
            throw new InvalidArgumentException('El plazo en días naturales debe ser mayor que cero.');
        }

        return $this->nextBusinessDay(
            $startDate->copy()->startOfDay()->addDays($days - 1),
        );
    }

    public function nextBusinessDay(Carbon $date): Carbon
    {
        return $this->nextBusinessDayForDate($date);
    }

    public function businessDaysBetween(Carbon $startDate, Carbon $endDate): int
    {
        $cursor = $startDate->copy()->startOfDay();
        $end = $endDate->copy()->startOfDay();
        $days = 0;

        if ($cursor->greaterThan($end)) {
            return 0;
        }

        while ($cursor->lessThan($end)) {
            $cursor->addDay();

            if ($this->isBusinessDay($cursor)) {
                $days++;
            }
        }

        return $days;
    }

    /**
     * @return list<string>
     */
    public function nonWorkingDates(): array
    {
        return array_keys($this->nonWorkingDateSet());
    }

    private function nextBusinessDayForDate(Carbon $date): Carbon
    {
        $result = $date->copy()->startOfDay();

        while (! $this->isBusinessDay($result)) {
            $result->addDay();
        }

        return $result;
    }

    private function isBusinessDay(Carbon $date): bool
    {
        return ! $date->isWeekend()
            && ! isset($this->nonWorkingDateSet()[$date->toDateString()]);
    }

    /**
     * @return array<string, true>
     */
    private function nonWorkingDateSet(): array
    {
        if ($this->nonWorkingDateSet === null) {
            $this->nonWorkingDateSet = CalendarioEvento::query()
                ->where('es_no_laborable', true)
                ->pluck('fecha')
                ->map(static fn (mixed $date): string => Carbon::parse((string) $date)->toDateString())
                ->mapWithKeys(static fn (string $date): array => [$date => true])
                ->all();
        }

        return $this->nonWorkingDateSet;
    }
}
