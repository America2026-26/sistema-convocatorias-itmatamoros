<?php

namespace App\Services;

use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AdminActivityReport
{
    /**
     * @return array{
     *     usersRegisteredCount: int,
     *     openConvocatoriasCount: int,
     *     closedConvocatoriasCount: int,
     *     applicationsCount: int,
     *     applicationsByUser: list<array{userName: string, totalConvocatorias: int, convocatorias: list<string>}>,
     *     applicationsByConvocatoria: list<array{
     *         titulo: string,
     *         tipoConcurso: string,
     *         clavePresupuestal: ?string,
     *         descripcionPlaza: ?string,
     *         salario: ?string,
     *         totalPostulantes: int,
     *         hombres: int,
     *         mujeres: int,
     *         sinDato: int
     *     }>
     * }
     */
    public function forPeriod(CarbonInterface $start, CarbonInterface $end): array
    {
        $periodApplications = Postulacion::query()
            ->with([
                'user:id,name,sexo',
                'convocatoria:id,titulo,tipo_concurso',
            ])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('convocatoria_id')
            ->orderBy('user_id')
            ->get(['id', 'user_id', 'convocatoria_id', 'created_at']);

        $applicationUserIds = $periodApplications->pluck('user_id')->unique()->all();
        $users = User::withTrashed()
            ->where(function (Builder $query) use ($applicationUserIds, $start, $end): void {
                $query->where(function (Builder $query) use ($start, $end): void {
                    $query->where('role', User::ROLE_USER)
                        ->whereBetween('created_at', [$start, $end]);
                });

                if ($applicationUserIds !== []) {
                    $query->orWhereIn('id', $applicationUserIds);
                }
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $applicationsByUser = $periodApplications->groupBy('user_id');
        $applicationsByConvocatoria = $periodApplications->groupBy('convocatoria_id');
        $convocatorias = Convocatoria::query()
            ->where(function (Builder $query) use ($start, $end): void {
                $query->whereBetween('created_at', [$start, $end])
                    ->orWhereHas('postulaciones', fn (Builder $query) => $query
                        ->whereBetween('created_at', [$start, $end]));
            })
            ->orderBy('titulo')
            ->orderBy('id')
            ->get(['id', 'titulo', 'tipo_concurso', 'salario', 'detalles_especificos']);

        return [
            'usersRegisteredCount' => User::withTrashed()
                ->whereBetween('created_at', [$start, $end])
                ->count(),
            'openConvocatoriasCount' => Convocatoria::query()
                ->where('tipo_concurso', 'Abierta')
                ->whereBetween('created_at', [$start, $end])
                ->count(),
            'closedConvocatoriasCount' => Convocatoria::query()
                ->where('tipo_concurso', 'Cerrada')
                ->whereBetween('created_at', [$start, $end])
                ->count(),
            'applicationsCount' => $periodApplications->count(),
            'applicationsByUser' => $users
                ->map(function (User $user) use ($applicationsByUser): array {
                    /** @var Collection<int, Postulacion> $userApplications */
                    $userApplications = $applicationsByUser->get($user->id, collect());
                    $convocatoriaTitles = $userApplications
                        ->map(fn (Postulacion $application): ?string => $application->convocatoria?->titulo)
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();

                    return [
                        'userName' => $user->name,
                        'totalConvocatorias' => $userApplications
                            ->pluck('convocatoria_id')
                            ->unique()
                            ->count(),
                        'convocatorias' => $convocatoriaTitles,
                    ];
                })
                ->all(),
            'applicationsByConvocatoria' => $convocatorias
                ->map(function (Convocatoria $convocatoria) use ($applicationsByConvocatoria): array {
                    /** @var Collection<int, Postulacion> $convocatoriaApplications */
                    $convocatoriaApplications = $applicationsByConvocatoria
                        ->get($convocatoria->id, collect())
                        ->unique('user_id');

                    return [
                        'titulo' => $convocatoria->titulo,
                        'tipoConcurso' => $convocatoria->tipo_concurso,
                        'clavePresupuestal' => data_get($convocatoria->detalles_especificos, 'clave_presupuestal'),
                        'descripcionPlaza' => data_get($convocatoria->detalles_especificos, 'descripcion_plaza'),
                        'salario' => $convocatoria->salario,
                        'totalPostulantes' => $convocatoriaApplications->count(),
                        'hombres' => $convocatoriaApplications
                            ->filter(fn (Postulacion $application): bool => $application->user?->sexo === User::SEX_MAN)
                            ->count(),
                        'mujeres' => $convocatoriaApplications
                            ->filter(fn (Postulacion $application): bool => $application->user?->sexo === User::SEX_WOMAN)
                            ->count(),
                        'sinDato' => $convocatoriaApplications
                            ->filter(fn (Postulacion $application): bool => ! in_array(
                                $application->user?->sexo,
                                User::SEXES,
                                true,
                            ))
                            ->count(),
                    ];
                })
                ->all(),
        ];
    }
}
