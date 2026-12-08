<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

class CatalogoExcelImporter
{
    /**
     * @return list<array<string, mixed>>
     */
    public function parsePlazas(UploadedFile $file): array
    {
        $columns = [
            'ur' => 'ur',
            'clave_presupuestal' => 'clave_presupuestal',
            'diagonales' => 'diagonal',
            'descripcion_de_la_plaza' => 'descripcion_plaza',
            'categoria' => 'categoria',
            'horas_de_la_plaza' => 'horas_plaza',
            'adscripcion' => 'adscripcion',
            'departamento_de_adscripcion' => 'departamento_adscripcion',
            'area_de_conocimiento' => 'area_conocimiento',
            'disciplina_del_area_de_conocimiento' => 'disciplina_area_conocimiento',
            'asignaturas' => 'asignaturas',
            'dias_de_trabajo' => 'dias_trabajo',
            'horario_de_labores' => 'horario_labores',
            'periodo_de_contratacion' => 'periodo_contratacion',
            'perfil_academico_requerido' => 'perfil_academico_requerido',
            'requisitos_reglamentarios_aplicables' => 'requisitos_reglamentarios',
            'generales' => 'generales',
            'alternativai' => 'alternativa_i',
            'alternativaii' => 'alternativa_ii',
            'tipoalternativa' => 'tipo_alternativa',
            'nombre' => 'nombre',
            'rfc' => 'rfc',
            'curp' => 'curp',
        ];

        $rows = $this->readRows($file, 'archivo_plazas', $columns, ['periodo_de_contratacion'], true);
        $diagonales = [];

        return array_map(function (array $row, int $index) use (&$diagonales): array {
            $datosPersonales = $this->personalData($row, 'archivo_plazas', $index + 2);
            $tipoAlternativa = preg_replace('/\s+/', '', trim($row['tipo_alternativa'] ?? ''));
            $alternativaI = $this->nullableText($row['alternativa_i'] ?? '');
            $alternativaII = $this->nullableText($row['alternativa_ii'] ?? '');

            if (! in_array($tipoAlternativa, ['1', '2', '1,2'], true)) {
                throw ValidationException::withMessages([
                    'archivo_plazas' => 'La columna TipoAlternativa de la fila '.($index + 2).' debe contener 1, 2 o 1,2.',
                ]);
            }

            $requiereAlternativaI = in_array($tipoAlternativa, ['1', '1,2'], true);
            $requiereAlternativaII = in_array($tipoAlternativa, ['2', '1,2'], true);

            if (
                ($requiereAlternativaI !== ($alternativaI !== null))
                || ($requiereAlternativaII !== ($alternativaII !== null))
            ) {
                throw ValidationException::withMessages([
                    'archivo_plazas' => 'Las columnas AlternativaI y alternativaII de la fila '.($index + 2).' deben coincidir con TipoAlternativa.',
                ]);
            }

            if (isset($diagonales[$datosPersonales['diagonal']])) {
                throw ValidationException::withMessages([
                    'archivo_plazas' => 'La diagonal '.$datosPersonales['diagonal'].' está duplicada en la fila '.($index + 2).'.',
                ]);
            }

            $diagonales[$datosPersonales['diagonal']] = true;
            $assignments = array_values(array_filter(
                array_map('trim', preg_split('/(?:\r\n|\r|\n|;|,|\|)+/u', $row['asignaturas'] ?? '') ?: []),
                static fn (string $assignment): bool => $assignment !== '',
            ));

            if (count($assignments) > 3) {
                $assignments = [
                    ...array_slice($assignments, 0, 2),
                    implode('; ', array_slice($assignments, 2)),
                ];
            }

            return [
                ...$datosPersonales,
                'ur' => $this->nullableText($row['ur'] ?? ''),
                'clave_presupuestal' => $this->normalizeKey($row['clave_presupuestal'] ?? ''),
                'categoria' => $this->nullableText($row['categoria'] ?? ''),
                'descripcion_plaza' => $this->nullableText($row['descripcion_plaza'] ?? ''),
                'horas_plaza' => $this->nullableText($row['horas_plaza'] ?? ''),
                'dias_trabajo' => $this->nullableText($row['dias_trabajo'] ?? ''),
                'horario_labores' => $this->nullableText($row['horario_labores'] ?? ''),
                'area_conocimiento' => $this->nullableText($row['area_conocimiento'] ?? ''),
                'disciplina_area_conocimiento' => $this->nullableText($row['disciplina_area_conocimiento'] ?? ''),
                'asignaturas' => $assignments,
                'adscripcion' => $this->nullableText($row['adscripcion'] ?? ''),
                'departamento_adscripcion' => $this->nullableText($row['departamento_adscripcion'] ?? ''),
                'perfil_academico_requerido' => $this->nullableText($row['perfil_academico_requerido'] ?? ''),
                'requisitos_reglamentarios' => $this->nullableText($row['requisitos_reglamentarios'] ?? ''),
                'periodo_contratacion' => $this->nullableText($row['periodo_contratacion'] ?? ''),
                'generales' => $this->nullableText($row['generales'] ?? ''),
                'alternativa_i' => $alternativaI,
                'alternativa_ii' => $alternativaII,
                'tipo_alternativa' => $tipoAlternativa,
            ];
        }, $rows, array_keys($rows));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function parsePlazasNoDocentes(UploadedFile $file): array
    {
        $columns = [
            'categoria' => 'categoria',
            'clave_presupuestal' => 'clave_presupuestal',
            'nombre' => 'nombre',
            'rfc' => 'rfc',
            'curp' => 'curp',
            'diagonales' => 'diagonal',
            'descripcion_de_la_plaza' => 'descripcion_plaza',
            'grupo_del_puesto' => 'grupo_puesto',
            'horas_de_la_plaza' => 'horas_plaza',
            'dias_de_trabajo' => 'dias_trabajo',
            'horario_de_labores' => 'horario_labores',
            'adscripcion' => 'adscripcion',
            'departamento_de_adscripcion' => 'departamento_adscripcion',
            'escolaridad_minima' => 'escolaridad_minima',
            'competencias' => 'competencias',
            'requisitos_de_ingreso' => 'requisitos_ingreso',
            'periodo_de_contratacion' => 'periodo_contratacion',
        ];
        $rows = $this->readRows(
            $file,
            'archivo_plazas_no_docentes',
            $columns,
            ['periodo_de_contratacion'],
            true,
        );
        $diagonales = [];

        return array_map(function (array $row, int $index) use (&$diagonales): array {
            $datosPersonales = $this->personalData($row, 'archivo_plazas_no_docentes', $index + 2);

            if (isset($diagonales[$datosPersonales['diagonal']])) {
                throw ValidationException::withMessages([
                    'archivo_plazas_no_docentes' => 'La diagonal '.$datosPersonales['diagonal'].' está duplicada en la fila '.($index + 2).'.',
                ]);
            }

            $diagonales[$datosPersonales['diagonal']] = true;

            return [
                ...$datosPersonales,
                'clave_presupuestal' => $this->normalizeKey($row['clave_presupuestal'] ?? ''),
                'categoria' => $this->nullableText($row['categoria'] ?? ''),
                'descripcion_plaza' => $this->nullableText($row['descripcion_plaza'] ?? ''),
                'grupo_puesto' => $this->nullableText($row['grupo_puesto'] ?? ''),
                'horas_plaza' => $this->nullableText($row['horas_plaza'] ?? ''),
                'dias_trabajo' => $this->nullableText($row['dias_trabajo'] ?? ''),
                'horario_labores' => $this->nullableText($row['horario_labores'] ?? ''),
                'area_conocimiento' => null,
                'disciplina_area_conocimiento' => null,
                'asignaturas' => [],
                'adscripcion' => $this->nullableText($row['adscripcion'] ?? ''),
                'departamento_adscripcion' => $this->nullableText($row['departamento_adscripcion'] ?? ''),
                'perfil_academico_requerido' => null,
                'requisitos_reglamentarios' => null,
                'periodo_contratacion' => $this->nullableText($row['periodo_contratacion'] ?? ''),
                'escolaridad_minima' => $this->nullableText($row['escolaridad_minima'] ?? ''),
                'competencias' => $this->nullableText($row['competencias'] ?? ''),
                'requisitos_ingreso' => $this->nullableText($row['requisitos_ingreso'] ?? ''),
            ];
        }, $rows, array_keys($rows));
    }

    /**
     * @return list<array{clave_presupuestal: string, sueldo_mensual: string}>
     */
    public function parseSalarios(UploadedFile $file): array
    {
        return $this->parseSalaryRows($file, 'archivo_salarios');
    }

    /**
     * @return list<array{clave_presupuestal: string, sueldo_mensual: string}>
     */
    public function parseSalariosNoDocentes(UploadedFile $file): array
    {
        return $this->parseSalaryRows($file, 'archivo_salarios_no_docentes');
    }

    /**
     * @return list<array{clave_presupuestal: string, sueldo_mensual: string}>
     */
    private function parseSalaryRows(UploadedFile $file, string $input): array
    {
        $rows = $this->readRows($file, $input, [
            'clave_presupuestal' => 'clave_presupuestal',
            'sueldo_mensual' => 'sueldo_mensual',
        ]);

        return array_map(function (array $row, int $index) use ($input): array {
            $salary = str_replace([',', '$', ' '], '', trim((string) ($row['sueldo_mensual'] ?? '')));

            if ($salary === '' || ! is_numeric($salary) || (float) $salary < 0) {
                throw ValidationException::withMessages([
                    $input => 'El sueldo mensual de la fila '.($index + 2).' debe ser un importe numérico igual o mayor a cero.',
                ]);
            }

            return [
                'clave_presupuestal' => $this->normalizeKey($row['clave_presupuestal'] ?? ''),
                'sueldo_mensual' => number_format((float) $salary, 2, '.', ''),
            ];
        }, $rows, array_keys($rows));
    }

    /**
     * @param  array<string, string>  $columns
     * @return list<array<string, string>>
     */
    private function readRows(
        UploadedFile $file,
        string $input,
        array $columns,
        array $optionalHeaders = [],
        bool $allowDuplicateBudgetKeys = false,
    ): array {
        $spreadsheet = null;

        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $highestColumn = $sheet->getHighestDataColumn(1);
            $highestRow = $sheet->getHighestDataRow();

            if ($highestRow > 50001) {
                throw ValidationException::withMessages([
                    $input => 'El archivo no puede contener más de 50,000 filas de datos.',
                ]);
            }

            $headers = $sheet->rangeToArray('A1:'.$highestColumn.'1', null, true, false)[0] ?? [];
            $columnIndexes = [];

            foreach ($headers as $index => $header) {
                if (! is_string($header) || trim($header) === '') {
                    continue;
                }

                $normalizedHeader = $this->normalizeHeader($header);

                if (isset($columnIndexes[$normalizedHeader])) {
                    throw ValidationException::withMessages([
                        $input => 'El Excel contiene encabezados duplicados: '.$header.'.',
                    ]);
                }

                $columnIndexes[$normalizedHeader] = $index + 1;
            }

            $missingHeaders = array_values(array_filter(
                array_keys($columns),
                static fn (string $header): bool => ! isset($columnIndexes[$header])
                    && ! in_array($header, $optionalHeaders, true),
            ));

            if ($missingHeaders !== []) {
                throw ValidationException::withMessages([
                    $input => 'Faltan encabezados requeridos: '.implode(', ', $missingHeaders).'.',
                ]);
            }

            $rows = [];
            $keys = [];

            for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
                $row = [];

                foreach ($columns as $header => $field) {
                    if (! isset($columnIndexes[$header])) {
                        $row[$field] = '';

                        continue;
                    }

                    $column = Coordinate::stringFromColumnIndex($columnIndexes[$header]);
                    $row[$field] = trim($sheet->getCell($column.$rowNumber)->getFormattedValue());
                }

                if (count(array_filter($row, static fn (string $value): bool => $value !== '')) === 0) {
                    continue;
                }

                $key = $this->normalizeKey($row['clave_presupuestal'] ?? '');

                if ($key === '') {
                    throw ValidationException::withMessages([
                        $input => 'La fila '.$rowNumber.' no contiene CLAVE PRESUPUESTAL.',
                    ]);
                }

                $normalizedKey = mb_strtoupper($key);
                if (! $allowDuplicateBudgetKeys && isset($keys[$normalizedKey])) {
                    throw ValidationException::withMessages([
                        $input => 'La clave presupuestal '.$key.' está duplicada en la fila '.$rowNumber.'.',
                    ]);
                }

                if (! $allowDuplicateBudgetKeys) {
                    $keys[$normalizedKey] = true;
                }
                $row['clave_presupuestal'] = $key;
                $rows[] = $row;
            }

            if ($rows === []) {
                throw ValidationException::withMessages([
                    $input => 'El archivo no contiene filas de datos para importar.',
                ]);
            }

            return $rows;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('No se pudo leer un archivo del catálogo Excel.', [
                'field' => $input,
                'exception' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                $input => 'No fue posible leer el Excel. Verifica que sea un archivo .xls o .xlsx válido.',
            ]);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    private function normalizeHeader(string $header): string
    {
        $normalized = preg_replace(
            '/[^a-z0-9]+/',
            '_',
            Str::lower(Str::ascii(trim($header))),
        );

        return trim((string) preg_replace('/_+/', '_', $normalized ?? ''), '_');
    }

    private function normalizeKey(string $key): string
    {
        return mb_strtoupper(trim($key));
    }

    /**
     * @param  array<string, string>  $row
     * @return array{nombre: ?string, rfc: ?string, curp: ?string, diagonal: string}
     */
    private function personalData(array $row, string $input, int $rowNumber): array
    {
        $nombre = $this->nullableText($row['nombre'] ?? '');
        $rfc = $this->normalizeKey($row['rfc'] ?? '');
        $curp = $this->normalizeKey($row['curp'] ?? '');
        $diagonal = $this->normalizeKey($row['diagonal'] ?? '');
        $sinPersonaAsignada = $nombre === null && $rfc === '' && $curp === '';
        $datosPersonalesCompletos = $nombre !== null
            && mb_strlen($nombre) <= 200
            && preg_match('/^[A-Z0-9]{12,13}$/D', $rfc) === 1
            && preg_match('/^[A-Z0-9]{18}$/D', $curp) === 1;

        if (
            (! $sinPersonaAsignada && ! $datosPersonalesCompletos)
            || $diagonal === ''
            || mb_strlen($diagonal) > 100
        ) {
            throw ValidationException::withMessages([
                $input => 'La fila '.$rowNumber.' debe tener NOMBRE, RFC y CURP completos, o dejar los tres vacíos para indicar una plaza vacante; la DIAGONAL es obligatoria y debe ser válida.',
            ]);
        }

        return [
            'nombre' => $nombre,
            'rfc' => $rfc === '' ? null : $rfc,
            'curp' => $curp === '' ? null : $curp,
            'diagonal' => $diagonal,
        ];
    }

    private function nullableText(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
