<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminActivityReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function annual(Request $request, AdminActivityReport $activityReport): Response
    {
        $year = $this->validatedYear($request);
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = $start->copy()->endOfYear()->endOfDay();

        return $this->download(
            $activityReport,
            'Anual',
            "Enero a diciembre de {$year}",
            $start,
            $end,
            "reporte-anual-{$year}.pdf",
        );
    }

    public function semester(Request $request, AdminActivityReport $activityReport): Response
    {
        $validated = $request->validate([
            'year' => ['sometimes', 'integer', 'min:2000', 'max:'.now()->year],
            'semester' => ['sometimes', 'integer', Rule::in([1, 2])],
        ]);
        $year = (int) ($validated['year'] ?? now()->year);
        $semester = (int) ($validated['semester'] ?? (now()->month <= 7 ? 1 : 2));
        $startMonth = $semester === 1 ? 1 : 8;
        $endMonth = $semester === 1 ? 7 : 12;
        $start = Carbon::create($year, $startMonth, 1)->startOfDay();
        $end = Carbon::create($year, $endMonth, 1)->endOfMonth()->endOfDay();
        $semesterLabel = $semester === 1 ? 'enero a julio' : 'agosto a diciembre';

        return $this->download(
            $activityReport,
            'Semestral',
            ucfirst($semesterLabel)." de {$year}",
            $start,
            $end,
            "reporte-semestral-{$semester}-{$year}.pdf",
        );
    }

    private function validatedYear(Request $request): int
    {
        $validated = $request->validate([
            'year' => ['sometimes', 'integer', 'min:2000', 'max:'.now()->year],
        ]);

        return (int) ($validated['year'] ?? now()->year);
    }

    private function download(
        AdminActivityReport $activityReport,
        string $periodType,
        string $periodLabel,
        Carbon $start,
        Carbon $end,
        string $filename,
    ): Response {
        return Pdf::loadView('admin.reports.pdf', [
            'periodType' => $periodType,
            'periodLabel' => $periodLabel,
            'periodStart' => $start,
            'periodEnd' => $end,
            ...$activityReport->forPeriod($start, $end),
        ])
            ->setPaper('letter', 'landscape')
            ->download($filename);
    }
}
