<?php

namespace App\Http\Controllers;

use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\ConvocatoriaScheduleService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DashboardController extends Controller
{
    public function show(ConvocatoriaScheduleService $scheduleService): View
    {
        $user = request()->user();

        if ($user->hasAdministrativeAccess()) {
            return view('admin.dashboard', [
                'convocatoriasCount' => Convocatoria::count(),
                'usersCount' => User::count(),
                'pendingCount' => Postulacion::where('estatus', Postulacion::STATUS_PENDING)->count(),
                'inconformidadesPendientesCount' => Inconformidad::query()
                    ->where('estatus', Inconformidad::STATUS_PENDING)
                    ->count(),
                'isHumanResources' => $user->isHumanResources(),
                'scheduleReminders' => $this->scheduleReminders(
                    $scheduleService,
                    Convocatoria::query()
                        ->where('estatus', '!=', 'Borrador')
                        ->orderBy('fecha_fin')
                        ->limit(10)
                        ->get(),
                ),
            ]);
        }

        if ($user->role === User::ROLE_REVIEWER) {
            return view('dictaminador.dashboard', [
                'convocatoriasCount' => Convocatoria::query()
                    ->visibleToReviewer()
                    ->count(),
                'convocatoriasActivasCount' => Convocatoria::query()
                    ->visibleToReviewer()
                    ->where('estatus', 'Activa')
                    ->whereDate('fecha_inicio', '<=', today())
                    ->whereDate('fecha_fin', '>=', today())
                    ->count(),
                'postulantesCount' => Postulacion::query()
                    ->whereHas('convocatoria', fn (Builder $query) => $query->visibleToReviewer())
                    ->distinct()
                    ->count('user_id'),
                'primerFiltroPendientesCount' => Postulacion::query()
                    ->where('estatus', Postulacion::STATUS_ADMIN_APPROVED)
                    ->whereHas('convocatoria', fn (Builder $query) => $query
                        ->visibleToReviewer()
                        ->where(fn (Builder $query) => $query
                            ->where('estatus', 'Cerrada')
                            ->orWhereDate('fecha_fin', '<', today())))
                    ->count(),
                'segundoFiltroPendientesCount' => Postulacion::query()
                    ->where('estatus', Postulacion::STATUS_APPROVED)
                    ->whereNull('resultado_final')
                    ->whereHas('convocatoria', fn (Builder $query) => $query
                        ->visibleToReviewer()
                        ->where(fn (Builder $query) => $query
                            ->where('estatus', 'Cerrada')
                            ->orWhereDate('fecha_fin', '<', today())))
                    ->count(),
                'inconformidadesPendientesCount' => Inconformidad::query()
                    ->where('estatus', Inconformidad::STATUS_PENDING)
                    ->whereHas('postulacion.convocatoria', fn (Builder $query) => $query->visibleToReviewer())
                    ->count(),
                'nuevas' => Convocatoria::query()
                    ->visibleToReviewer()
                    ->where('created_at', '>=', now()->subDays(7))
                    ->withCount('postulaciones')
                    ->latest()
                    ->limit(5)
                    ->get(),
                'porVencer' => Convocatoria::query()
                    ->visibleToReviewer()
                    ->withCount('postulaciones')
                    ->where('estatus', 'Activa')
                    ->whereDate('fecha_inicio', '<=', today())
                    ->whereBetween('fecha_fin', [today(), today()->addDays(7)])
                    ->orderBy('fecha_fin')
                    ->limit(5)
                    ->get(),
                'reviewerEvaluationHistory' => $this->reviewerEvaluationHistory($user->id),
                'scheduleReminders' => $this->scheduleReminders(
                    $scheduleService,
                    Convocatoria::query()
                        ->visibleToReviewer()
                        ->orderBy('fecha_fin')
                        ->limit(10)
                        ->get(),
                ),
            ]);
        }

        $postulaciones = Postulacion::query()
            ->with('convocatoria:id,titulo,tipo_personal,categoria_nivel')
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        return view('dashboard', [
            'postulaciones' => $postulaciones,
            'unreadNotificationsCount' => $user->unreadNotifications()->count(),
            'plazaStatuses' => $this->teachingPlazaStatuses(),
        ]);
    }

    /**
     * @param  Collection<int, Convocatoria>  $convocatorias
     * @return list<array<string, mixed>>
     */
    private function scheduleReminders(
        ConvocatoriaScheduleService $scheduleService,
        Collection $convocatorias,
    ): array {
        $reminders = [];

        foreach ($convocatorias as $convocatoria) {
            foreach ($scheduleService->reminders($convocatoria) as $reminder) {
                $reminders[] = [
                    'convocatoria' => $convocatoria,
                    ...$reminder,
                ];
            }
        }

        usort(
            $reminders,
            static fn (array $left, array $right): int => $left['fecha']->timestamp
                <=> $right['fecha']->timestamp,
        );

        return array_slice($reminders, 0, 12);
    }

    private function reviewerEvaluationHistory(int $reviewerId): Collection
    {
        $evaluatedByReviewer = static fn (Builder $query) => $query->where(function (Builder $query) use ($reviewerId): void {
            $query->where('revisado_por', $reviewerId)
                ->orWhere('resultado_revisado_por', $reviewerId)
                ->orWhereHas('inconformidad', fn (Builder $query) => $query
                    ->where('revisado_por', $reviewerId)
                    ->orWhere('resultado_original_revisado_por', $reviewerId));
        });
        $finalResultByReviewer = static function (Builder $query, string $status) use ($reviewerId): void {
            $query->where(function (Builder $query) use ($reviewerId, $status): void {
                $query->where(function (Builder $query) use ($reviewerId, $status): void {
                    $query->where('resultado_revisado_por', $reviewerId)
                        ->where('resultado_final', $status);
                })->orWhereHas('inconformidad', fn (Builder $query) => $query
                    ->where('resultado_original_revisado_por', $reviewerId)
                    ->where('resultado_original', $status));
            });
        };

        return Convocatoria::query()
            ->whereHas('postulaciones', $evaluatedByReviewer)
            ->withCount([
                'postulaciones as postulantes_count' => fn (Builder $query) => $query
                    ->selectRaw('COUNT(DISTINCT postulaciones.user_id)'),
                'postulaciones as evaluados_count' => $evaluatedByReviewer,
                'postulaciones as primer_filtro_aprobados_count' => fn (Builder $query) => $query
                    ->where('revisado_por', $reviewerId)
                    ->where('estatus', Postulacion::STATUS_APPROVED),
                'postulaciones as primer_filtro_no_aprobados_count' => fn (Builder $query) => $query
                    ->where('revisado_por', $reviewerId)
                    ->where('estatus', Postulacion::STATUS_REJECTED),
                'postulaciones as segundo_filtro_aprobados_count' => fn (Builder $query) => $finalResultByReviewer(
                    $query,
                    Postulacion::FINAL_STATUS_APPROVED,
                ),
                'postulaciones as segundo_filtro_no_aprobados_count' => fn (Builder $query) => $finalResultByReviewer(
                    $query,
                    Postulacion::FINAL_STATUS_NOT_APPROVED,
                ),
                'postulaciones as inconformidades_resueltas_count' => fn (Builder $query) => $query
                    ->whereHas('inconformidad', fn (Builder $query) => $query
                        ->where('revisado_por', $reviewerId)
                        ->whereIn('estatus', [
                            Inconformidad::STATUS_PROCEDENTE,
                            Inconformidad::STATUS_NO_PROCEDENTE,
                        ])),
            ])
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    private function teachingPlazaStatuses(): array
    {
        $occupiedPlazaCodes = User::query()
            ->where('role', User::ROLE_USER)
            ->where('tipo_usuario', 'aspirante_docente')
            ->whereNotNull('plaza_jornada')
            ->pluck('plaza_jornada')
            ->all();

        $offeredPlazaCodes = Convocatoria::query()
            ->where('tipo_personal', 'Docente')
            ->where('estatus', 'Activa')
            ->whereDate('fecha_inicio', '<=', today())
            ->whereDate('fecha_fin', '>=', today())
            ->get(['detalles_especificos'])
            ->flatMap(static function (Convocatoria $convocatoria): array {
                $selectedPlazaCodes = $convocatoria->detalles_especificos['plazas_seleccionadas'] ?? [];

                return is_array($selectedPlazaCodes) ? $selectedPlazaCodes : [$selectedPlazaCodes];
            })
            ->filter(static fn (mixed $code): bool => is_string($code)
                && array_key_exists($code, Convocatoria::TEACHING_POSITIONS))
            ->unique()
            ->all();

        $occupiedPlazaCodes = array_fill_keys($occupiedPlazaCodes, true);
        $offeredPlazaCodes = array_fill_keys($offeredPlazaCodes, true);
        $plazaStatuses = [];

        foreach (array_keys(Convocatoria::TEACHING_POSITIONS) as $code) {
            $plazaStatuses[$code] = match (true) {
                isset($occupiedPlazaCodes[$code]) => 'occupied',
                isset($offeredPlazaCodes[$code]) => 'offered',
                default => 'none',
            };
        }

        return $plazaStatuses;
    }
}
