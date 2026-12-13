<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CatalogoExcel;
use App\Models\CatalogoExcelTipo;
use App\Models\CatalogoPlaza;
use App\Models\CatalogoSalario;
use App\Models\Convocatoria;
use App\Services\CatalogoExcelExporter;
use App\Services\CatalogoExcelImporter;
use App\Services\OneDriveDocumentStorage;
use App\Services\OneDriveStoragePaths;
use App\Services\TeachingPlazaAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CatalogoExcelController extends Controller
{
    private const MAX_FILE_SIZE_KB = 20480;

    private const GUIDE_PATH = 'guias/catalogos-excel.pdf';

    /**
     * Prepara los conteos, versiones vigentes e historial para la pantalla de catálogos.
     */
    public function index(): View
    {
        return view('admin.catalogos-excel.index', [
            'archivosActuales' => CatalogoExcel::query()
                ->where('es_actual', true)
                ->with('publicador')
                ->get()
                ->keyBy('tipo'),
            'historial' => CatalogoExcel::query()
                ->with('publicador')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(5),
            'tipos' => CatalogoExcel::TYPES,
            'conteos' => [
                CatalogoExcel::TYPE_POSITIONS => CatalogoPlaza::query()
                    ->where('tipo_personal', CatalogoPlaza::PERSONNEL_TEACHING)
                    ->count(),
                CatalogoExcel::TYPE_SALARIES => CatalogoSalario::query()
                    ->where('tipo_personal', CatalogoPlaza::PERSONNEL_TEACHING)
                    ->count(),
                CatalogoExcel::TYPE_NON_TEACHING_POSITIONS => CatalogoPlaza::query()
                    ->where('tipo_personal', CatalogoPlaza::PERSONNEL_NON_TEACHING)
                    ->count(),
                CatalogoExcel::TYPE_NON_TEACHING_SALARIES => CatalogoSalario::query()
                    ->where('tipo_personal', CatalogoPlaza::PERSONNEL_NON_TEACHING)
                    ->count(),
            ],
            'guiaDisponible' => Storage::disk('local')->exists(self::GUIDE_PATH),
        ]);
    }

    public function store(
        Request $request,
        CatalogoExcelImporter $importer,
        OneDriveStoragePaths $storagePaths,
    ): RedirectResponse {
        $data = $request->validate([
            'archivo_plazas' => [
                'nullable',
                'file',
                'mimes:xls,xlsx',
                'extensions:xls,xlsx',
                'max:'.self::MAX_FILE_SIZE_KB,
            ],
            'archivo_salarios' => [
                'nullable',
                'file',
                'mimes:xls,xlsx',
                'extensions:xls,xlsx',
                'max:'.self::MAX_FILE_SIZE_KB,
            ],
            'archivo_plazas_no_docentes' => [
                'nullable',
                'file',
                'mimes:xls,xlsx',
                'extensions:xls,xlsx',
                'max:'.self::MAX_FILE_SIZE_KB,
            ],
            'archivo_salarios_no_docentes' => [
                'nullable',
                'file',
                'mimes:xls,xlsx',
                'extensions:xls,xlsx',
                'max:'.self::MAX_FILE_SIZE_KB,
            ],
        ], [
            'archivo_plazas.mimes' => 'El archivo de plazas debe ser un Excel .xls o .xlsx válido.',
            'archivo_plazas.extensions' => 'El archivo de plazas debe tener extensión .xls o .xlsx.',
            'archivo_plazas.max' => 'El archivo de plazas no puede superar los 20 MB.',
            'archivo_salarios.mimes' => 'El archivo salarial debe ser un Excel .xls o .xlsx válido.',
            'archivo_salarios.extensions' => 'El archivo salarial debe tener extensión .xls o .xlsx.',
            'archivo_salarios.max' => 'El archivo salarial no puede superar los 20 MB.',
            'archivo_plazas_no_docentes.mimes' => 'El archivo de plazas no docentes debe ser un Excel .xls o .xlsx válido.',
            'archivo_plazas_no_docentes.extensions' => 'El archivo de plazas no docentes debe tener extensión .xls o .xlsx.',
            'archivo_plazas_no_docentes.max' => 'El archivo de plazas no docentes no puede superar los 20 MB.',
            'archivo_salarios_no_docentes.mimes' => 'El archivo salarial no docente debe ser un Excel .xls o .xlsx válido.',
            'archivo_salarios_no_docentes.extensions' => 'El archivo salarial no docente debe tener extensión .xls o .xlsx.',
            'archivo_salarios_no_docentes.max' => 'El archivo salarial no docente no puede superar los 20 MB.',
        ]);

        // Lee todos los archivos antes de reemplazar datos para no mezclar versiones si alguno falla.
        $imports = [];

        if (isset($data['archivo_plazas'])) {
            $imports[CatalogoExcel::TYPE_POSITIONS] = [
                'file' => $data['archivo_plazas'],
                'rows' => $importer->parsePlazas($data['archivo_plazas']),
            ];
        }

        if (isset($data['archivo_salarios'])) {
            $imports[CatalogoExcel::TYPE_SALARIES] = [
                'file' => $data['archivo_salarios'],
                'rows' => $importer->parseSalarios($data['archivo_salarios']),
            ];
        }

        if (isset($data['archivo_plazas_no_docentes'])) {
            $imports[CatalogoExcel::TYPE_NON_TEACHING_POSITIONS] = [
                'file' => $data['archivo_plazas_no_docentes'],
                'rows' => $importer->parsePlazasNoDocentes($data['archivo_plazas_no_docentes']),
            ];
        }

        if (isset($data['archivo_salarios_no_docentes'])) {
            $imports[CatalogoExcel::TYPE_NON_TEACHING_SALARIES] = [
                'file' => $data['archivo_salarios_no_docentes'],
                'rows' => $importer->parseSalariosNoDocentes($data['archivo_salarios_no_docentes']),
            ];
        }

        if ($imports === []) {
            throw ValidationException::withMessages([
                'archivos' => 'Selecciona al menos un archivo Excel para importar.',
            ]);
        }

        $this->ensureDistinctIncomingDiagonals($imports);
        ksort($imports);
        $storedFiles = [];

        try {
            foreach ($imports as $type => $import) {
                $file = $import['file'];
                $extension = strtolower($file->getClientOriginalExtension());
                $path = $storagePaths->catalogoExcel($type, (string) Str::uuid(), $extension);
                $path = $file->storeAs(
                    dirname($path),
                    basename($path),
                    OneDriveDocumentStorage::SYNC_DISK,
                );

                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('No fue posible guardar uno de los archivos del catálogo.');
                }

                $storedFiles[$type] = [
                    'path' => $path,
                    'disk' => OneDriveDocumentStorage::SYNC_DISK,
                    'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'rows' => $import['rows'],
                ];
            }

            // La transacción mantiene sincronizados los datos del catálogo, su historial y la auditoría.
            DB::transaction(function () use ($storedFiles, $request): void {
                $catalogosPersonal = [
                    CatalogoExcel::TYPE_POSITIONS,
                    CatalogoExcel::TYPE_NON_TEACHING_POSITIONS,
                ];
                $bloqueaCatalogosPersonales = array_intersect(
                    array_keys($storedFiles),
                    $catalogosPersonal,
                ) !== [];

                if ($bloqueaCatalogosPersonales) {
                    CatalogoExcelTipo::query()
                        ->whereIn('tipo', $catalogosPersonal)
                        ->orderBy('tipo')
                        ->lockForUpdate()
                        ->get(['tipo']);
                }

                foreach ($storedFiles as $type => $file) {
                    if (! $bloqueaCatalogosPersonales || ! in_array($type, $catalogosPersonal, true)) {
                        CatalogoExcelTipo::query()->whereKey($type)->lockForUpdate()->firstOrFail();
                    }

                    if (in_array($type, [
                        CatalogoExcel::TYPE_POSITIONS,
                        CatalogoExcel::TYPE_NON_TEACHING_POSITIONS,
                    ], true)) {
                        $personnelType = $type === CatalogoExcel::TYPE_POSITIONS
                            ? CatalogoPlaza::PERSONNEL_TEACHING
                            : CatalogoPlaza::PERSONNEL_NON_TEACHING;

                        if (! isset($storedFiles[$this->otherPersonnelCatalogType($type)])) {
                            $this->ensureNoDiagonalConflictWithOtherCatalog($file['rows'], $personnelType, $type);
                        }

                        $this->replacePlazaCatalog($file['rows'], $personnelType);
                    } else {
                        $personnelType = $type === CatalogoExcel::TYPE_SALARIES
                            ? CatalogoPlaza::PERSONNEL_TEACHING
                            : CatalogoPlaza::PERSONNEL_NON_TEACHING;
                        $this->replaceSalaryCatalog($file['rows'], $personnelType);
                    }

                    CatalogoExcel::query()
                        ->where('tipo', $type)
                        ->where('es_actual', true)
                        ->update(['es_actual' => false]);

                    CatalogoExcel::create([
                        'tipo' => $type,
                        'publicado_por' => $request->user()->id,
                        'nombre_archivo' => $file['name'],
                        'ruta_archivo' => $file['path'],
                        'storage_disk' => $file['disk'],
                        'registros_importados' => count($file['rows']),
                        'es_actual' => true,
                    ]);

                    AuditLog::record('catalogo.excel_imported', $request->user(), null, [
                        'tipo' => $type,
                        'nombre_archivo' => $file['name'],
                        'registros_importados' => count($file['rows']),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            // La transacción no revierte operaciones del sistema de archivos.
            foreach ($storedFiles as $file) {
                if (! Storage::disk($file['disk'])->delete($file['path'])) {
                    Log::error('No se pudo limpiar un archivo de catálogo tras fallar su importación.', [
                        'path' => $file['path'],
                        'exception' => $exception->getMessage(),
                    ]);
                }
            }

            throw $exception;
        }

        return redirect()
            ->route('admin.catalogos-excel.index')
            ->with('status', 'El catálogo se importó correctamente; su versión anterior se conserva en el historial.');
    }

    /**
     * @param  array<string, array{file: UploadedFile, rows: list<array<string, mixed>>}>  $imports
     */
    private function ensureDistinctIncomingDiagonals(array $imports): void
    {
        $catalogInputs = [
            CatalogoExcel::TYPE_POSITIONS => 'archivo_plazas',
            CatalogoExcel::TYPE_NON_TEACHING_POSITIONS => 'archivo_plazas_no_docentes',
        ];
        $diagonales = [];

        foreach ($catalogInputs as $type => $input) {
            foreach ($imports[$type]['rows'] ?? [] as $row) {
                $diagonal = $row['diagonal'];

                if (isset($diagonales[$diagonal])) {
                    throw ValidationException::withMessages([
                        $input => 'La diagonal '.$diagonal.' no puede repetirse entre los catálogos de personal importados.',
                    ]);
                }

                $diagonales[$diagonal] = true;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function ensureNoDiagonalConflictWithOtherCatalog(
        array $rows,
        string $personnelType,
        string $catalogType,
    ): void {
        $otherPersonnelType = $personnelType === CatalogoPlaza::PERSONNEL_TEACHING
            ? CatalogoPlaza::PERSONNEL_NON_TEACHING
            : CatalogoPlaza::PERSONNEL_TEACHING;
        $diagonales = array_column($rows, 'diagonal');
        $existingDiagonal = CatalogoPlaza::query()
            ->where('tipo_personal', $otherPersonnelType)
            ->whereIn('diagonal', $diagonales)
            ->value('diagonal');

        if ($existingDiagonal !== null) {
            $input = $catalogType === CatalogoExcel::TYPE_POSITIONS
                ? 'archivo_plazas'
                : 'archivo_plazas_no_docentes';

            throw ValidationException::withMessages([
                $input => 'La diagonal '.$existingDiagonal.' ya aparece en el catálogo del otro tipo de personal.',
            ]);
        }
    }

    private function otherPersonnelCatalogType(string $catalogType): string
    {
        return $catalogType === CatalogoExcel::TYPE_POSITIONS
            ? CatalogoExcel::TYPE_NON_TEACHING_POSITIONS
            : CatalogoExcel::TYPE_POSITIONS;
    }

    public function destroy(Request $request, CatalogoExcel $archivo): RedirectResponse
    {
        abort_unless(array_key_exists($archivo->tipo, CatalogoExcel::TYPES), 404);

        $wasCurrent = false;

        DB::transaction(function () use ($request, $archivo, &$wasCurrent): void {
            CatalogoExcelTipo::query()
                ->whereKey($archivo->tipo)
                ->lockForUpdate()
                ->firstOrFail();
            $archivo = CatalogoExcel::query()->lockForUpdate()->findOrFail($archivo->id);
            $disk = Storage::disk($archivo->storage_disk ?: 'local');

            if ($disk->exists($archivo->ruta_archivo) && ! $disk->delete($archivo->ruta_archivo)) {
                throw new RuntimeException('No fue posible eliminar el archivo privado del catálogo.');
            }

            $wasCurrent = $archivo->es_actual;

            if ($wasCurrent && in_array($archivo->tipo, [
                CatalogoExcel::TYPE_POSITIONS,
                CatalogoExcel::TYPE_NON_TEACHING_POSITIONS,
            ], true)) {
                $personnelType = $archivo->tipo === CatalogoExcel::TYPE_POSITIONS
                    ? CatalogoPlaza::PERSONNEL_TEACHING
                    : CatalogoPlaza::PERSONNEL_NON_TEACHING;
                CatalogoPlaza::query()->where('tipo_personal', $personnelType)->delete();
            } elseif ($wasCurrent) {
                $personnelType = $archivo->tipo === CatalogoExcel::TYPE_SALARIES
                    ? CatalogoPlaza::PERSONNEL_TEACHING
                    : CatalogoPlaza::PERSONNEL_NON_TEACHING;
                CatalogoSalario::query()->where('tipo_personal', $personnelType)->delete();
            }

            AuditLog::record('catalogo.excel_deleted', $request->user(), null, [
                'catalogo_id' => $archivo->id,
                'tipo' => $archivo->tipo,
                'nombre_archivo' => $archivo->nombre_archivo,
                'catalogo_vigente_eliminado' => $wasCurrent,
            ]);

            $archivo->delete();
        });

        return redirect()
            ->route('admin.catalogos-excel.index')
            ->with(
                'status',
                $wasCurrent
                    ? 'Se eliminó la versión y se retiraron sus datos vigentes del catálogo.'
                    : 'Se eliminó la versión histórica del catálogo.',
            );
    }

    public function download(CatalogoExcel $archivo): StreamedResponse
    {
        $disk = Storage::disk($archivo->storage_disk ?: 'local');
        abort_unless($disk->exists($archivo->ruta_archivo), 404);

        $extension = strtolower(pathinfo($archivo->nombre_archivo, PATHINFO_EXTENSION));
        $downloadName = sprintf(
            'catalogo-%s-%s.%s',
            $archivo->tipo,
            $archivo->created_at->format('Y-m'),
            $extension,
        );
        $contentType = $extension === 'xls'
            ? 'application/vnd.ms-excel'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return $disk->download($archivo->ruta_archivo, $downloadName, [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function openInExcel(CatalogoExcel $archivo): RedirectResponse|BinaryFileResponse
    {
        abort_unless(array_key_exists($archivo->tipo, CatalogoExcel::TYPES), 404);
        $disk = Storage::disk($archivo->storage_disk ?: 'local');
        abort_unless($disk->exists($archivo->ruta_archivo), 404);

        $webBaseUrl = config('services.onedrive.web_base_url');
        if (is_string($webBaseUrl) && trim($webBaseUrl) !== '') {
            $segments = array_map(
                'rawurlencode',
                array_values(array_filter(
                    explode('/', str_replace('\\', '/', trim($archivo->ruta_archivo, '/'))),
                    static fn (string $segment): bool => $segment !== '',
                )),
            );

            return redirect()->away(rtrim(trim($webBaseUrl), '/').'/'.implode('/', $segments));
        }

        $absoluteFileUrl = route('admin.catalogos-excel.download', $archivo);
        $desktopProtocol = 'ms-excel:ofe|u|'.$absoluteFileUrl;

        if (str_starts_with(config('app.url', ''), 'http://localhost') === false) {
            return redirect()->away($desktopProtocol);
        }

        return response()->file($disk->path($archivo->ruta_archivo), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'inline; filename="'.Str::ascii($archivo->nombre_archivo).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ])->setPrivate();
    }

    public function preview(CatalogoExcel $archivo): JsonResponse
    {
        abort_unless(array_key_exists($archivo->tipo, CatalogoExcel::TYPES), 404);
        $disk = Storage::disk($archivo->storage_disk ?: 'local');
        abort_unless($disk->exists($archivo->ruta_archivo), 404);

        $spreadsheet = $this->loadCatalogSpreadsheet($archivo);

        try {
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = min($sheet->getHighestDataRow(), 500);
            $highestColumnIndex = Coordinate::columnIndexFromString(
                $sheet->getHighestDataColumn(),
            );
            $highestColumnIndex = min($highestColumnIndex, 50);
            $highestColumn = Coordinate::stringFromColumnIndex($highestColumnIndex);
            $rows = $highestRow > 0
                ? $sheet->rangeToArray("A1:{$highestColumn}{$highestRow}", null, true, false, false)
                : [];
            $rows = array_map(
                static fn (array $row): array => array_map(
                    static fn (mixed $value): mixed => $value instanceof RichText
                        ? $value->getPlainText()
                        : $value,
                    $row,
                ),
                $rows,
            );

            return response()->json([
                'hoja' => $sheet->getTitle(),
                'filas' => $rows,
                'limitado' => $sheet->getHighestDataRow() > 500
                    || $highestColumnIndex < Coordinate::columnIndexFromString(
                        $sheet->getHighestDataColumn(),
                    ),
                'archivo' => [
                    'id' => $archivo->id,
                    'nombre' => $archivo->nombre_archivo,
                    'tipo' => CatalogoExcel::TYPES[$archivo->tipo],
                    'vigente' => $archivo->es_actual,
                ],
            ]);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function updateSpreadsheet(
        Request $request,
        CatalogoExcel $archivo,
        CatalogoExcelImporter $importer,
        OneDriveStoragePaths $storagePaths,
    ): RedirectResponse|JsonResponse {
        abort_unless(array_key_exists($archivo->tipo, CatalogoExcel::TYPES), 404);

        $data = $request->validate([
            'celdas' => ['required', 'array', 'min:1', 'max:5000'],
            'celdas.*.fila' => ['required', 'integer', 'min:1', 'max:500'],
            'celdas.*.columna' => ['required', 'integer', 'min:1', 'max:50'],
            'celdas.*.valor' => ['nullable', 'string', 'max:10000'],
        ], [
            'celdas.required' => 'No se recibieron cambios para guardar.',
            'celdas.min' => 'No se recibieron cambios para guardar.',
            'celdas.max' => 'Solo puedes guardar hasta 5,000 celdas modificadas por edición.',
        ]);

        $disk = Storage::disk($archivo->storage_disk ?: 'local');
        abort_unless($disk->exists($archivo->ruta_archivo), 404);

        $spreadsheet = $this->loadCatalogSpreadsheet($archivo);
        $temporaryPath = tempnam(storage_path('app'), 'catalogo-editado-');

        if ($temporaryPath === false) {
            $spreadsheet->disconnectWorksheets();

            throw new RuntimeException('No fue posible preparar el Excel editado.');
        }

        try {
            $sheet = $spreadsheet->getActiveSheet();

            foreach ($data['celdas'] as $cell) {
                $column = Coordinate::stringFromColumnIndex((int) $cell['columna']);
                $sheet->setCellValue(
                    $column.(int) $cell['fila'],
                    $cell['valor'] ?? null,
                );
            }

            (new Xlsx($spreadsheet))->save($temporaryPath);
            $contents = file_get_contents($temporaryPath);

            if (! is_string($contents) || $contents === '') {
                throw new RuntimeException('No se pudo generar el Excel editado.');
            }

            $storedPath = $storagePaths->catalogoExcel(
                $archivo->tipo,
                (string) Str::uuid(),
                'xlsx',
            );
            if (! Storage::disk(OneDriveDocumentStorage::SYNC_DISK)->put($storedPath, $contents)) {
                throw new RuntimeException('No fue posible guardar la nueva versión del Excel.');
            }

            $editedFile = UploadedFile::fake()->createWithContent(
                pathinfo($archivo->nombre_archivo, PATHINFO_FILENAME).'-editado.xlsx',
                $contents,
            );
            $rows = match ($archivo->tipo) {
                CatalogoExcel::TYPE_POSITIONS => $importer->parsePlazas($editedFile),
                CatalogoExcel::TYPE_SALARIES => $importer->parseSalarios($editedFile),
                CatalogoExcel::TYPE_NON_TEACHING_POSITIONS => $importer->parsePlazasNoDocentes($editedFile),
                CatalogoExcel::TYPE_NON_TEACHING_SALARIES => $importer->parseSalariosNoDocentes($editedFile),
            };

            if (in_array($archivo->tipo, [
                CatalogoExcel::TYPE_POSITIONS,
                CatalogoExcel::TYPE_NON_TEACHING_POSITIONS,
            ], true)) {
                $personnelType = $archivo->tipo === CatalogoExcel::TYPE_POSITIONS
                    ? CatalogoPlaza::PERSONNEL_TEACHING
                    : CatalogoPlaza::PERSONNEL_NON_TEACHING;
                $this->ensureNoDiagonalConflictWithOtherCatalog(
                    $rows,
                    $personnelType,
                    $archivo->tipo,
                );
            }

            DB::transaction(function () use ($request, $archivo, $storedPath, $rows, $data): void {
                $archivo = CatalogoExcel::query()->lockForUpdate()->findOrFail($archivo->id);

                if (in_array($archivo->tipo, [
                    CatalogoExcel::TYPE_POSITIONS,
                    CatalogoExcel::TYPE_NON_TEACHING_POSITIONS,
                ], true)) {
                    $personnelType = $archivo->tipo === CatalogoExcel::TYPE_POSITIONS
                        ? CatalogoPlaza::PERSONNEL_TEACHING
                        : CatalogoPlaza::PERSONNEL_NON_TEACHING;
                    $this->replacePlazaCatalog($rows, $personnelType);
                } else {
                    $personnelType = $archivo->tipo === CatalogoExcel::TYPE_SALARIES
                        ? CatalogoPlaza::PERSONNEL_TEACHING
                        : CatalogoPlaza::PERSONNEL_NON_TEACHING;
                    $this->replaceSalaryCatalog($rows, $personnelType);
                }

                CatalogoExcel::query()
                    ->where('tipo', $archivo->tipo)
                    ->where('es_actual', true)
                    ->update(['es_actual' => false]);

                CatalogoExcel::create([
                    'tipo' => $archivo->tipo,
                    'publicado_por' => $request->user()->id,
                    'nombre_archivo' => pathinfo($archivo->nombre_archivo, PATHINFO_FILENAME).'-editado.xlsx',
                    'ruta_archivo' => $storedPath,
                    'storage_disk' => OneDriveDocumentStorage::SYNC_DISK,
                    'registros_importados' => count($rows),
                    'es_actual' => true,
                ]);

                AuditLog::record('catalogo.excel_edited', $request->user(), null, [
                    'catalogo_id' => $archivo->id,
                    'tipo' => $archivo->tipo,
                    'nombre_archivo' => pathinfo($archivo->nombre_archivo, PATHINFO_FILENAME).'-editado.xlsx',
                    'celdas_modificadas' => count($data['celdas']),
                ]);
            });
        } catch (Throwable $exception) {
            if (isset($storedPath)) {
                Storage::disk(OneDriveDocumentStorage::SYNC_DISK)->delete($storedPath);
            }

            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();

            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'El Excel fue editado y guardado como una nueva versión vigente.',
            ]);
        }

        return redirect()
            ->route('admin.catalogos-excel.index')
            ->with('status', 'El Excel fue editado y guardado como una nueva versión vigente.');
    }

    private function loadCatalogSpreadsheet(CatalogoExcel $archivo): Spreadsheet
    {
        $disk = Storage::disk($archivo->storage_disk ?: 'local');
        abort_unless($disk->exists($archivo->ruta_archivo), 404);

        $reader = IOFactory::createReaderForFile($disk->path($archivo->ruta_archivo));

        return $reader->load($disk->path($archivo->ruta_archivo));
    }

    public function downloadXlsx(CatalogoExcel $archivo, CatalogoExcelExporter $exporter): BinaryFileResponse|StreamedResponse
    {
        return $exporter->downloadXlsx($archivo);
    }

    public function downloadPdf(CatalogoExcel $archivo, CatalogoExcelExporter $exporter): Response
    {
        return $exporter->downloadPdf($archivo);
    }

    public function downloadGuide(): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists(self::GUIDE_PATH), 404);

        return $disk->download(self::GUIDE_PATH, 'guia-carga-catalogos-excel.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function lookup(
        Request $request,
        string $clave,
        TeachingPlazaAvailability $plazaAvailability,
    ): JsonResponse {
        $validated = $request->validate([
            'tipo_personal' => ['nullable', Rule::in([
                CatalogoPlaza::PERSONNEL_TEACHING,
                CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ])],
        ]);
        $personnelType = $validated['tipo_personal'] ?? CatalogoPlaza::PERSONNEL_TEACHING;
        $plaza = CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->where('clave_presupuestal', mb_strtoupper(trim($clave)))
            ->first();

        if ($plaza === null) {
            return response()->json([
                'message' => 'No se encontró esa clave presupuestal en el catálogo vigente.',
            ], 404);
        }

        if (
            $personnelType === CatalogoPlaza::PERSONNEL_TEACHING
            && $plazaAvailability->positionCodeFromBudgetKey($plaza->clave_presupuestal) === null
        ) {
            return response()->json([
                'message' => 'La clave presupuestal no identifica una plaza docente válida del catálogo vigente.',
            ], 404);
        }

        return response()->json([
            'data' => $this->plazaCatalogValues($plaza, $personnelType),
        ]);
    }

    public function lookupByDiagonal(
        Request $request,
        string $diagonal,
        TeachingPlazaAvailability $plazaAvailability,
    ): JsonResponse {
        $validated = $request->validate([
            'tipo_personal' => ['nullable', Rule::in([
                CatalogoPlaza::PERSONNEL_TEACHING,
                CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ])],
        ]);
        $personnelType = $validated['tipo_personal'] ?? CatalogoPlaza::PERSONNEL_TEACHING;
        $plaza = CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->where('diagonal', mb_strtoupper(trim($diagonal)))
            ->first();

        if ($plaza === null) {
            return response()->json([
                'message' => 'No se encontró esa diagonal en el catálogo vigente.',
            ], 404);
        }

        if (
            $personnelType === CatalogoPlaza::PERSONNEL_TEACHING
            && $plazaAvailability->positionCodeFromBudgetKey($plaza->clave_presupuestal) === null
        ) {
            return response()->json([
                'message' => 'La diagonal corresponde a una clave que no identifica una plaza docente válida del catálogo vigente.',
            ], 404);
        }

        return response()->json([
            'data' => $this->plazaCatalogValues($plaza, $personnelType),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function plazaCatalogValues(CatalogoPlaza $plaza, string $personnelType): array
    {
        $salary = CatalogoSalario::query()
            ->where('tipo_personal', $personnelType)
            ->where('clave_presupuestal', $plaza->clave_presupuestal)
            ->where('diagonal', $plaza->diagonal)
            ->first();

        if ($salary === null) {
            $salary = CatalogoSalario::query()
                ->where('tipo_personal', $personnelType)
                ->where('clave_presupuestal', $plaza->clave_presupuestal)
                ->whereNull('diagonal')
                ->first();
        }

        $employeeName = is_string($plaza->nombre) ? trim($plaza->nombre) : '';
        $hasEmployeeData = $employeeName !== ''
            || (is_string($plaza->rfc) && trim($plaza->rfc) !== '')
            || (is_string($plaza->curp) && trim($plaza->curp) !== '');

        return [
            'clave_presupuestal' => $plaza->clave_presupuestal,
            'diagonal' => $plaza->diagonal,
            'nombre' => $employeeName !== '' ? $employeeName : null,
            'has_employee_data' => $hasEmployeeData,
            'ur' => $plaza->ur,
            'categoria' => $plaza->categoria,
            'descripcion_plaza' => $plaza->descripcion_plaza,
            'grupo_puesto' => $plaza->grupo_puesto,
            'horas' => $plaza->horas_plaza,
            'jornada_dias' => $plaza->dias_trabajo,
            'horario_laboral' => $plaza->horario_labores,
            'area_conocimiento' => $plaza->area_conocimiento,
            'area_materia' => $plaza->disciplina_area_conocimiento,
            'asignaturas' => $plaza->asignaturas ?? [],
            'adscripcion' => $plaza->adscripcion,
            'departamento_adscripcion' => $plaza->departamento_adscripcion,
            'perfil_academico' => $plaza->perfil_academico_requerido,
            'requisitos_reglamentarios' => $plaza->requisitos_reglamentarios,
            'periodo_contratacion' => $plaza->periodo_contratacion,
            'escolaridad_minima' => $plaza->escolaridad_minima,
            'competencias' => $plaza->competencias,
            'requisitos_ingreso' => $plaza->requisitos_ingreso,
            'generales' => $plaza->generales,
            'alternativa1' => $plaza->alternativa_i,
            'alternativa2' => $plaza->alternativa_ii,
            'alternativa' => $plaza->alternativa,
            'tipo_alternativa' => $plaza->tipo_alternativa,
            'salario' => $salary?->sueldo_mensual,
            ...($personnelType === CatalogoPlaza::PERSONNEL_NON_TEACHING
                ? ['despensa_mensual' => $salary?->despensa_mensual]
                : []),
        ];
    }

    public function suggestions(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
    ): JsonResponse {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'min:1', 'max:100'],
            'tipo_personal' => ['nullable', Rule::in([
                CatalogoPlaza::PERSONNEL_TEACHING,
                CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ])],
        ]);
        $personnelType = $validated['tipo_personal'] ?? CatalogoPlaza::PERSONNEL_TEACHING;
        $searchTerm = $validated['q'] ?? null;
        $unavailableBudgetKeys = $plazaAvailability->unavailableBudgetKeys($personnelType);
        $availableCodes = $personnelType === CatalogoPlaza::PERSONNEL_TEACHING
            ? $plazaAvailability->availablePositionCodes()
            : [];
        $unavailableCodes = $plazaAvailability->unavailablePositionCodes();

        if ($personnelType === CatalogoPlaza::PERSONNEL_TEACHING && $availableCodes === []) {
            return response()->json(['data' => []]);
        }

        $plazasFiltradas = CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->when(is_string($searchTerm) && $searchTerm !== '', function ($query) use ($searchTerm): void {
                $search = '%'.mb_strtoupper($searchTerm).'%';
                $query->where(function ($query) use ($search): void {
                    $query->where('clave_presupuestal', 'like', $search)
                        ->orWhere('descripcion_plaza', 'like', $search)
                        ->orWhere('categoria', 'like', $search);
                });
            })
            ->when($personnelType === CatalogoPlaza::PERSONNEL_TEACHING, function ($query) use ($availableCodes): void {
                $query->where(function ($query) use ($availableCodes): void {
                    $query->where('clave_presupuestal', 'like', '%'.$availableCodes[0].'%');

                    foreach (array_slice($availableCodes, 1) as $code) {
                        $query->orWhere('clave_presupuestal', 'like', '%'.$code.'%');
                    }
                });
            })
            ->when($unavailableCodes !== [] && $personnelType === CatalogoPlaza::PERSONNEL_TEACHING, function ($query) use ($unavailableCodes): void {
                foreach ($unavailableCodes as $code) {
                    $query->where('clave_presupuestal', 'not like', '%'.$code.'%');
                }
            })
            ->when($unavailableBudgetKeys !== [], fn ($query) => $query->whereNotIn('clave_presupuestal', $unavailableBudgetKeys));
        $plazaIds = (clone $plazasFiltradas)
            ->selectRaw('MIN(id)')
            ->groupBy('clave_presupuestal');
        $plazas = CatalogoPlaza::query()
            ->whereIn('id', $plazaIds)
            ->orderBy('clave_presupuestal')
            ->limit(10)
            ->get([
                'clave_presupuestal',
                'categoria',
                'descripcion_plaza',
            ]);

        return response()->json([
            'data' => $plazas->map(static fn (CatalogoPlaza $plaza): array => [
                'clave_presupuestal' => $plaza->clave_presupuestal,
                'categoria' => $plaza->categoria,
                'descripcion_plaza' => $plaza->descripcion_plaza,
            ])->all(),
        ]);
    }

    public function diagonalSuggestions(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
    ): JsonResponse {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'min:1', 'max:100'],
            'tipo_personal' => ['nullable', Rule::in([
                CatalogoPlaza::PERSONNEL_TEACHING,
                CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ])],
        ]);
        $personnelType = $validated['tipo_personal'] ?? CatalogoPlaza::PERSONNEL_TEACHING;
        $searchTerm = $validated['q'] ?? null;
        $unavailableDiagonals = $plazaAvailability->unavailableDiagonals($personnelType);
        $supportedPositionCodes = array_keys(Convocatoria::TEACHING_POSITIONS);
        $plazas = CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->whereNotNull('diagonal')
            ->when($personnelType === CatalogoPlaza::PERSONNEL_TEACHING, function ($query) use ($supportedPositionCodes): void {
                $query->where(function ($query) use ($supportedPositionCodes): void {
                    $query->where('clave_presupuestal', 'like', '%'.$supportedPositionCodes[0].'%');

                    foreach (array_slice($supportedPositionCodes, 1) as $code) {
                        $query->orWhere('clave_presupuestal', 'like', '%'.$code.'%');
                    }
                });
            })
            ->when(
                $unavailableDiagonals !== [],
                fn ($query) => $query->whereNotIn('diagonal', $unavailableDiagonals),
            )
            ->when(is_string($searchTerm) && $searchTerm !== '', function ($query) use ($searchTerm): void {
                $search = '%'.mb_strtoupper($searchTerm).'%';
                $query->where(function ($query) use ($search): void {
                    $query->where('diagonal', 'like', $search)
                        ->orWhere('clave_presupuestal', 'like', $search)
                        ->orWhere('descripcion_plaza', 'like', $search)
                        ->orWhere('categoria', 'like', $search);
                });
            })
            ->orderBy('diagonal')
            ->limit(10)
            ->get([
                'diagonal',
                'clave_presupuestal',
                'categoria',
                'descripcion_plaza',
            ]);

        return response()->json([
            'data' => $plazas->map(static fn (CatalogoPlaza $plaza): array => [
                'diagonal' => $plaza->diagonal,
                'clave_presupuestal' => $plaza->clave_presupuestal,
                'categoria' => $plaza->categoria,
                'descripcion_plaza' => $plaza->descripcion_plaza,
            ])->all(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function replacePlazaCatalog(array $rows, string $personnelType): void
    {
        CatalogoPlaza::query()->where('tipo_personal', $personnelType)->delete();

        foreach (array_chunk($rows, 100) as $chunk) {
            CatalogoPlaza::query()->insert(array_map(
                static fn (array $row): array => [
                    ...$row,
                    'tipo_personal' => $personnelType,
                    'asignaturas' => json_encode($row['asignaturas'], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                $chunk,
            ));
        }
    }

    /**
     * @param  list<array{diagonal: string, clave_presupuestal: string, sueldo_mensual: string, despensa_mensual?: ?string}>  $rows
     */
    private function replaceSalaryCatalog(array $rows, string $personnelType): void
    {
        CatalogoSalario::query()->where('tipo_personal', $personnelType)->delete();

        foreach (array_chunk($rows, 500) as $chunk) {
            CatalogoSalario::query()->insert(array_map(
                static fn (array $row): array => [
                    ...$row,
                    'tipo_personal' => $personnelType,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                $chunk,
            ));
        }
    }
}
