<?php

namespace App\Services;

use App\Models\CatalogoPlaza;
use App\Models\Convocatoria;
use App\Models\User;

class TeachingPlazaAvailability
{
    /**
     * @return list<string>
     */
    public function unavailablePositionCodes(?Convocatoria $excludingConvocatoria = null): array
    {
        $reservedCodes = Convocatoria::query()
            ->where('tipo_personal', 'Docente')
            ->where('estatus', 'Activa')
            ->whereDate('fecha_fin', '>=', today())
            ->when(
                $excludingConvocatoria !== null,
                fn ($query) => $query->where('id', '<>', $excludingConvocatoria->getKey()),
            )
            ->get(['detalles_especificos'])
            ->flatMap(static function (Convocatoria $convocatoria): array {
                $codes = $convocatoria->detalles_especificos['plazas_seleccionadas'] ?? [];

                return is_array($codes) ? $codes : [];
            })
            ->filter(static fn (mixed $code): bool => is_string($code)
                && array_key_exists($code, Convocatoria::TEACHING_POSITIONS)
            );

        $occupiedCodes = User::query()
            ->where('role', User::ROLE_USER)
            ->where('tipo_usuario', 'aspirante_docente')
            ->whereNotNull('plaza_jornada')
            ->pluck('plaza_jornada')
            ->map(fn (mixed $value): ?string => is_string($value)
                ? $this->positionCodeFromBudgetKey($value)
                : null
            )
            ->filter();

        return $reservedCodes
            ->merge($occupiedCodes)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function availablePositionCodes(?Convocatoria $excludingConvocatoria = null): array
    {
        return array_values(array_diff(
            array_keys(Convocatoria::TEACHING_POSITIONS),
            $this->unavailablePositionCodes($excludingConvocatoria),
        ));
    }

    /**
     * @return list<string>
     */
    public function unavailableBudgetKeys(
        string $personnelType,
        ?Convocatoria $excludingConvocatoria = null,
    ): array {
        $reservedKeys = Convocatoria::query()
            ->where('tipo_personal', $personnelType)
            ->where('estatus', 'Activa')
            ->whereDate('fecha_fin', '>=', today())
            ->when(
                $excludingConvocatoria !== null,
                fn ($query) => $query->where('id', '<>', $excludingConvocatoria->getKey()),
            )
            ->get(['detalles_especificos'])
            ->flatMap(static function (Convocatoria $convocatoria) use ($personnelType): array {
                $details = $convocatoria->detalles_especificos ?? [];
                $keys = [$details['clave_presupuestal'] ?? null];

                if ($personnelType === CatalogoPlaza::PERSONNEL_TEACHING) {
                    $keys = [...$keys, ...((array) ($details['plazas_seleccionadas'] ?? []))];
                }

                return $keys;
            });

        $userBudgetKeyColumn = $personnelType === CatalogoPlaza::PERSONNEL_TEACHING
            ? 'plaza_jornada'
            : 'clave_presupuestal';
        $userType = $personnelType === CatalogoPlaza::PERSONNEL_TEACHING
            ? 'aspirante_docente'
            : 'aspirante_no_docente';
        $reservedKeys = $reservedKeys
            ->merge(
                User::query()
                    ->where('role', User::ROLE_USER)
                    ->where('tipo_usuario', $userType)
                    ->whereNotNull($userBudgetKeyColumn)
                    ->pluck($userBudgetKeyColumn),
            )
            ->filter(static fn (mixed $key): bool => is_string($key) && trim($key) !== '')
            ->map(static fn (string $key): string => mb_strtoupper(trim($key)))
            ->unique()
            ->values();

        if ($personnelType === CatalogoPlaza::PERSONNEL_NON_TEACHING) {
            return $reservedKeys->all();
        }

        return CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->get(['clave_presupuestal'])
            ->filter(function (CatalogoPlaza $plaza) use ($personnelType, $reservedKeys): bool {
                $key = mb_strtoupper($plaza->clave_presupuestal);
                $positionCode = $personnelType === CatalogoPlaza::PERSONNEL_TEACHING
                    ? $this->positionCodeFromBudgetKey($key)
                    : null;

                return $reservedKeys->contains($key)
                    || ($positionCode !== null && $reservedKeys->contains($positionCode));
            })
            ->pluck('clave_presupuestal')
            ->merge($reservedKeys)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function availableBudgetKeys(
        string $personnelType,
        ?Convocatoria $excludingConvocatoria = null,
    ): array {
        $unavailableKeys = array_map(
            static fn (string $key): string => mb_strtoupper($key),
            $this->unavailableBudgetKeys($personnelType, $excludingConvocatoria),
        );

        return CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->orderBy('clave_presupuestal')
            ->pluck('clave_presupuestal')
            ->reject(static fn (string $key): bool => in_array(mb_strtoupper($key), $unavailableKeys, true))
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function teachingPositionOptions(): array
    {
        $options = [];

        foreach (
            CatalogoPlaza::query()
                ->where('tipo_personal', CatalogoPlaza::PERSONNEL_TEACHING)
                ->orderBy('clave_presupuestal')
                ->get(['clave_presupuestal', 'descripcion_plaza']) as $plaza
        ) {
            $positionCode = $this->positionCodeFromBudgetKey($plaza->clave_presupuestal);

            if ($positionCode !== null && ! isset($options[$positionCode])) {
                $options[$positionCode] = $plaza->descripcion_plaza
                    ?: Convocatoria::TEACHING_POSITIONS[$positionCode];
            }
        }

        return $options;
    }

    public function positionCodeFromBudgetKey(string $budgetKey): ?string
    {
        if (preg_match('/E\d{4}/i', $budgetKey, $matches) !== 1) {
            return null;
        }

        $positionCode = mb_strtoupper($matches[0]);

        return array_key_exists($positionCode, Convocatoria::TEACHING_POSITIONS)
            ? $positionCode
            : null;
    }
}
