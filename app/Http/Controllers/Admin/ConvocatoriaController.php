<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateConvocatoriaPdf;
use App\Models\AuditLog;
use App\Models\CatalogoPlaza;
use App\Models\CatalogoSalario;
use App\Models\Convocatoria;
use App\Services\BusinessDayCalendar;
use App\Services\ConvocatoriaDocxPdfGenerator;
use App\Services\OneDriveDocumentStorage;
use App\Services\TeachingPlazaAvailability;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ConvocatoriaController extends Controller
{
    private const CONVOCATORIA_PREFIXES = [
        'Abierta|Docente' => 'CAD',
        'Abierta|No docente' => 'CAND',
        'Cerrada|Docente' => 'CCD',
        'Cerrada|No docente' => 'CCND',
    ];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:255'],
            'tipo_concurso' => ['nullable', Rule::in(['Abierta', 'Cerrada'])],
            'tipo_personal' => ['nullable', Rule::in(['Docente', 'No docente'])],
            'estatus' => ['nullable', Rule::in(['Activa', 'Borrador', 'Cerrada'])],
            'orden' => ['nullable', Rule::in([
                'reciente',
                'antigua',
                'por_vencer',
                'publicacion',
                'cierre',
            ])],
        ]);
        $search = trim((string) ($filters['buscar'] ?? ''));
        $contestType = $filters['tipo_concurso'] ?? null;
        $personnelType = $filters['tipo_personal'] ?? null;
        $status = $filters['estatus'] ?? null;
        $order = $filters['orden'] ?? 'reciente';

        $query = Convocatoria::query()
            ->withCount([
                'postulaciones',
                'postulaciones as pendientes_count' => fn ($query) => $query
                    ->where('estatus', 'pendiente'),
            ])
            ->when($contestType !== null, fn ($query) => $query->where('tipo_concurso', $contestType))
            ->when($personnelType !== null, fn ($query) => $query->where('tipo_personal', $personnelType))
            ->when($status !== null, fn ($query) => $query->where('estatus', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->where(function ($query) use ($pattern): void {
                    $query->where('titulo', 'like', $pattern)
                        ->orWhere('numero_convocatoria', 'like', $pattern)
                        ->orWhere('detalles_especificos', 'like', $pattern);
                });
            });

        $query = match ($order) {
            'antigua' => $query->orderBy('created_at')->orderBy('id'),
            'por_vencer' => $query
                ->where('estatus', 'Activa')
                ->whereDate('fecha_fin', '>=', today())
                ->whereDate('fecha_fin', '<=', today()->addDays(7))
                ->orderBy('fecha_fin')
                ->orderBy('id'),
            'publicacion' => $query->orderByDesc('fecha_publicacion')->orderByDesc('id'),
            'cierre' => $query->orderBy('fecha_fin')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return view('admin.convocatorias.index', [
            'convocatorias' => $query->paginate(15)->withQueryString(),
            'filters' => [
                'buscar' => $search,
                'tipo_concurso' => $contestType,
                'tipo_personal' => $personnelType,
                'estatus' => $status,
                'orden' => $order,
            ],
        ]);
    }

    public function create(Request $request, BusinessDayCalendar $businessDays): View
    {
        $selectedTypes = null;

        if ($request->hasAny(['tipo_concurso', 'tipo_personal'])) {
            $selectedTypes = $request->validate([
                'tipo_concurso' => ['required', Rule::in(['Abierta', 'Cerrada'])],
                'tipo_personal' => ['required', Rule::in(['Docente', 'No docente'])],
            ]);
        }

        $publicationDate = Carbon::parse(old('fecha_publicacion', today()->toDateString()))->startOfDay();

        return view('admin.convocatorias.create', [
            'selectedTypes' => $selectedTypes,
            'automaticClosingDate' => $businessDays
                ->addBusinessDays($publicationDate, 10)
                ->toDateString(),
            'automaticReviewDeadline' => $businessDays
                ->naturalDeadline($publicationDate, Convocatoria::PUBLICATION_VALIDITY_DAYS),
            'nonWorkingDates' => $businessDays->nonWorkingDates(),
            'numeroConvocatoriaSugerido' => $selectedTypes === null
                ? null
                : $this->nextConvocatoriaNumber(
                    $selectedTypes['tipo_concurso'],
                    $selectedTypes['tipo_personal'],
                    today()->toDateString(),
                ),
        ]);
    }

    public function previewPdf(
        Convocatoria $convocatoria,
        ConvocatoriaDocxPdfGenerator $docxPdfGenerator,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless($docxPdfGenerator->hasTemplateAvailable($convocatoria), 404);

        return $documentStorage->response(
            OneDriveDocumentStorage::SYNC_DISK,
            $docxPdfGenerator->persistPdf($convocatoria),
            'convocatoria-'.$convocatoria->numero_convocatoria.'.pdf',
        );
    }

    public function numberSuggestion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tipo_concurso' => ['required', Rule::in(['Abierta', 'Cerrada'])],
            'tipo_personal' => ['required', Rule::in(['Docente', 'No docente'])],
            'fecha_publicacion' => ['required', 'date'],
        ]);

        return response()->json([
            'numero_convocatoria' => $this->nextConvocatoriaNumber(
                $data['tipo_concurso'],
                $data['tipo_personal'],
                Carbon::parse($data['fecha_publicacion'])->toDateString(),
            ),
        ]);
    }

    public function store(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
        BusinessDayCalendar $businessDays,
    ): RedirectResponse {
        $data = $this->validatedData($request, $plazaAvailability, $businessDays);
        $actor = $request->user();

        $convocatoria = DB::transaction(function () use ($data, $actor): Convocatoria {
            $this->lockConvocatoriaNumberSequence();
            $numeroConvocatoria = $data['numero_convocatoria']
                ?? $this->nextConvocatoriaNumber(
                    $data['tipo_concurso'],
                    $data['tipo_personal'],
                    $data['fecha_publicacion'],
                );
            $this->ensureConvocatoriaNumberIsAvailable(
                $numeroConvocatoria,
                $data['tipo_concurso'],
            );
            $data['numero_convocatoria'] = $numeroConvocatoria;
            $data['detalles_especificos']['numero_convocatoria'] = $numeroConvocatoria;
            $data['titulo'] = $this->generatedConvocatoriaTitle([
                'numero_convocatoria' => $numeroConvocatoria,
                'clave_presupuestal' => $data['detalles_especificos']['clave_presupuestal'] ?? '',
            ]);

            $convocatoria = Convocatoria::create([
                ...$data,
                'created_by' => $actor->id,
            ]);

            AuditLog::record('convocatoria.created', $actor, null, [
                'convocatoria_id' => $convocatoria->id,
                'after' => $this->auditableAttributes($convocatoria),
            ]);

            return $convocatoria;
        });

        GenerateConvocatoriaPdf::dispatch($convocatoria->id);

        return redirect()->route('admin.convocatorias.index')
            ->with('status', 'La convocatoria fue creada.');
    }

    public function edit(Convocatoria $convocatoria, BusinessDayCalendar $businessDays): View
    {
        return view('admin.convocatorias.edit', [
            'convocatoria' => $convocatoria,
            'automaticClosingDate' => $businessDays
                ->addBusinessDays(
                    $convocatoria->fecha_publicacion ?? $convocatoria->fecha_inicio,
                    10,
                )
                ->toDateString(),
            'automaticReviewDeadline' => $convocatoria->reviewerDeadline()
                ?? $businessDays->naturalDeadline(
                    $convocatoria->fecha_publicacion ?? $convocatoria->fecha_inicio,
                    Convocatoria::PUBLICATION_VALIDITY_DAYS,
                ),
            'nonWorkingDates' => $businessDays->nonWorkingDates(),
        ]);
    }

    public function update(
        Request $request,
        Convocatoria $convocatoria,
        TeachingPlazaAvailability $plazaAvailability,
        BusinessDayCalendar $businessDays,
    ): RedirectResponse {
        $data = $this->validatedData($request, $plazaAvailability, $businessDays, $convocatoria);
        $actor = $request->user();

        $convocatoria = DB::transaction(function () use ($data, $convocatoria, $actor): Convocatoria {
            $this->lockConvocatoriaNumberSequence();
            $convocatoria = Convocatoria::query()->lockForUpdate()->findOrFail($convocatoria->id);
            $before = $this->auditableAttributes($convocatoria);
            $numeroConvocatoria = $data['numero_convocatoria']
                ?? $this->nextConvocatoriaNumber(
                    $data['tipo_concurso'],
                    $data['tipo_personal'],
                    $convocatoria->fecha_publicacion?->toDateString()
                        ?? $data['fecha_publicacion']
                        ?? today()->toDateString(),
                );
            $this->ensureConvocatoriaNumberIsAvailable(
                $numeroConvocatoria,
                $data['tipo_concurso'],
                $convocatoria->id,
            );

            $data['numero_convocatoria'] = $numeroConvocatoria;
            $data['detalles_especificos']['numero_convocatoria'] = $numeroConvocatoria;
            $data['titulo'] = $this->generatedConvocatoriaTitle([
                'numero_convocatoria' => $numeroConvocatoria,
                'clave_presupuestal' => $data['detalles_especificos']['clave_presupuestal'] ?? '',
            ]);
            $convocatoria->update($data);
            $convocatoria->refresh();

            AuditLog::record('convocatoria.updated', $actor, null, [
                'convocatoria_id' => $convocatoria->id,
                'before' => $before,
                'after' => $this->auditableAttributes($convocatoria),
            ]);

            return $convocatoria;
        });

        GenerateConvocatoriaPdf::dispatch($convocatoria->id);

        return redirect()->route('admin.convocatorias.index')
            ->with('status', 'La convocatoria fue actualizada.');
    }

    public function destroy(
        Request $request,
        Convocatoria $convocatoria,
        OneDriveDocumentStorage $documentStorage,
        ConvocatoriaDocxPdfGenerator $docxPdfGenerator,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $convocatoria, $documentStorage, $docxPdfGenerator): void {
            $convocatoria = Convocatoria::query()->lockForUpdate()->findOrFail($convocatoria->id);
            $postulaciones = $convocatoria->postulaciones()
                ->with(['documentos', 'inconformidad'])
                ->get();
            $postulantesCount = $postulaciones->count();
            $deletedFiles = [];

            $this->deletePostulationFile(
                $documentStorage,
                $deletedFiles,
                OneDriveDocumentStorage::SYNC_DISK,
                $docxPdfGenerator->pdfStoragePath($convocatoria),
            );

            foreach ($postulaciones as $postulacion) {
                foreach ($postulacion->documentos as $documento) {
                    $this->deletePostulationFile(
                        $documentStorage,
                        $deletedFiles,
                        $documento->storage_disk,
                        $documento->path,
                    );
                }

                if ($postulacion->documento_path) {
                    $this->deletePostulationFile(
                        $documentStorage,
                        $deletedFiles,
                        $postulacion->documento_storage_disk,
                        $postulacion->documento_path,
                    );
                }

                if ($postulacion->documento_resultado_path) {
                    $this->deletePostulationFile(
                        $documentStorage,
                        $deletedFiles,
                        $postulacion->documento_resultado_storage_disk,
                        $postulacion->documento_resultado_path,
                    );
                }

                if ($postulacion->inconformidad) {
                    foreach ([
                        [
                            'disk' => $postulacion->inconformidad->documento_storage_disk,
                            'path' => $postulacion->inconformidad->documento_path,
                        ],
                        [
                            'disk' => $postulacion->inconformidad->documento_resultado_original_storage_disk,
                            'path' => $postulacion->inconformidad->documento_resultado_original_path,
                        ],
                        [
                            'disk' => $postulacion->inconformidad->documento_resolucion_storage_disk,
                            'path' => $postulacion->inconformidad->documento_resolucion_path,
                        ],
                    ] as $file) {
                        if ($file['path']) {
                            $this->deletePostulationFile(
                                $documentStorage,
                                $deletedFiles,
                                $file['disk'],
                                $file['path'],
                            );
                        }
                    }
                }
            }

            AuditLog::record('convocatoria.deleted', $request->user(), null, [
                'convocatoria_id' => $convocatoria->id,
                'postulantes_eliminados' => $postulantesCount,
                'deleted' => $this->auditableAttributes($convocatoria),
            ]);

            $convocatoria->postulaciones()->delete();
            $convocatoria->delete();
        });

        return redirect()->route('admin.convocatorias.index')
            ->with('status', 'La convocatoria fue eliminada.');
    }

    /**
     * @param  array<string, true>  $deletedFiles
     */
    private function deletePostulationFile(
        OneDriveDocumentStorage $documentStorage,
        array &$deletedFiles,
        ?string $disk,
        string $path,
    ): void {
        if (! $disk) {
            return;
        }

        $key = $disk.'|'.$path;

        if (isset($deletedFiles[$key])) {
            return;
        }

        $documentStorage->delete($disk, $path);
        $deletedFiles[$key] = true;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
        BusinessDayCalendar $businessDays,
        ?Convocatoria $convocatoria = null,
    ): array {
        $allowedPersonnelTypes = $convocatoria === null
            ? ['Docente', 'No docente']
            : [$convocatoria->tipo_personal];

        $classification = $request->validate([
            'tipo_concurso' => ['required', Rule::in(['Abierta', 'Cerrada'])],
            'tipo_personal' => ['required', Rule::in($allowedPersonnelTypes)],
        ], [
            'tipo_personal.in' => 'El tipo de personal no puede cambiarse después de crear la convocatoria.',
        ]);
        $isNewConvocatoria = $convocatoria === null;
        $defaultReceptionHours = $isNewConvocatoria && $classification['tipo_personal'] === 'No docente'
            ? [
                'hora_inicio_m' => '12:00',
                'hora_fin_m' => '13:00',
                'hora_inicio_v' => '17:00',
                'hora_fin_v' => '19:00',
            ]
            : [
                'hora_inicio_m' => '12:00',
                'hora_fin_m' => '14:00',
                'hora_inicio_v' => '16:00',
                'hora_fin_v' => '19:00',
            ];
        $requestedDetails = array_replace($defaultReceptionHours, (array) $request->input('detalles', []));
        $request->merge(['detalles' => $requestedDetails]);
        $requestedDiagonal = $requestedDetails['diagonal'] ?? null;
        $usesDiagonalLookup = is_string($requestedDiagonal) && trim($requestedDiagonal) !== '';
        $isAutomaticTeachingCreation = $isNewConvocatoria
            && $classification['tipo_personal'] === 'Docente'
            && $classification['tipo_concurso'] === 'Abierta';

        if ($isNewConvocatoria) {
            $this->preparePublicationDrivenCreation(
                $request,
                $classification['tipo_personal'],
                $businessDays,
            );
        }

        if ($isAutomaticTeachingCreation) {
            $this->prepareAutomaticTeachingCreation($request, $plazaAvailability);
        }

        $this->applyCatalogValues($request, $classification, $convocatoria, $plazaAvailability);
        $unavailableDiagonals = $plazaAvailability->unavailableDiagonals(
            $classification['tipo_personal'],
            $convocatoria,
        );
        $currentDiagonal = data_get($convocatoria?->detalles_especificos ?? [], 'diagonal');
        $requestedDiagonal = data_get($request->input('detalles', []), 'diagonal');
        $isPreservingCurrentDiagonal = $convocatoria !== null
            && $convocatoria->tipo_personal === $classification['tipo_personal']
            && is_string($currentDiagonal)
            && is_string($requestedDiagonal)
            && mb_strtoupper(trim($currentDiagonal)) === mb_strtoupper(trim($requestedDiagonal));

        if ($isPreservingCurrentDiagonal) {
            $normalizedCurrentDiagonal = mb_strtoupper(trim($currentDiagonal));
            $unavailableDiagonals = array_values(array_filter(
                $unavailableDiagonals,
                fn (string $diagonal): bool => mb_strtoupper(trim($diagonal)) !== $normalizedCurrentDiagonal,
            ));
        }

        $detailRules = $this->detailRules(
            $classification['tipo_personal'],
            $classification['tipo_concurso'],
            $usesDiagonalLookup ? [] : $plazaAvailability->unavailablePositionCodes($convocatoria),
            $usesDiagonalLookup ? [] : $plazaAvailability->unavailableBudgetKeys($classification['tipo_personal'], $convocatoria),
            $unavailableDiagonals,
            $isNewConvocatoria,
        );
        $numeroConvocatoriaRecibido = $request->input('numero_convocatoria');
        if ($numeroConvocatoriaRecibido !== null && ! is_string($numeroConvocatoriaRecibido)) {
            throw ValidationException::withMessages([
                'numero_convocatoria' => 'El número de convocatoria debe ser texto.',
            ]);
        }
        $numeroConvocatoriaSolicitado = mb_strtoupper(trim($numeroConvocatoriaRecibido ?? ''));
        $numeroConvocatoriaSugeridoRecibido = $request->input('numero_convocatoria_sugerido');
        $numeroConvocatoriaSugerido = is_string($numeroConvocatoriaSugeridoRecibido)
            ? mb_strtoupper(trim($numeroConvocatoriaSugeridoRecibido))
            : '';
        $request->merge([
            'numero_convocatoria' => $numeroConvocatoriaSolicitado === ''
                ? null
                : $numeroConvocatoriaSolicitado,
        ]);
        $clasificacionCambio = $convocatoria !== null
            && (
                $convocatoria->tipo_concurso !== $classification['tipo_concurso']
                || $convocatoria->tipo_personal !== $classification['tipo_personal']
            );
        $numeroNoModificado = $convocatoria !== null
            && $numeroConvocatoriaSolicitado !== ''
            && $numeroConvocatoriaSolicitado === mb_strtoupper(trim($convocatoria->numero_convocatoria ?? ''));
        $numeroDebeGenerarse = $numeroConvocatoriaSolicitado === ''
            || (
                $numeroConvocatoriaSugerido !== ''
                && $numeroConvocatoriaSolicitado === $numeroConvocatoriaSugerido
                && ($convocatoria === null || $clasificacionCambio)
            )
            || ($clasificacionCambio && $numeroNoModificado);
        $reglaNumeroUnico = Rule::unique('convocatorias', 'numero_convocatoria')
            ->where('tipo_concurso', $classification['tipo_concurso']);
        if ($convocatoria !== null) {
            $reglaNumeroUnico->ignore($convocatoria->id);
        }
        $reglasNumeroConvocatoria = ['nullable', 'string', 'max:50'];
        if (! $numeroDebeGenerarse) {
            $reglasNumeroConvocatoria[] = $reglaNumeroUnico;
        }
        $allowedDetails = array_unique(array_map(
            static fn (string $attribute): string => explode('.', $attribute)[0],
            array_keys($detailRules),
        ));
        $allowedDetails[] = 'cronograma';
        $data = $request->validate(
            [
                ...($convocatoria === null ? [] : [
                    'titulo' => ['required', 'string', 'max:255'],
                ]),
                'numero_convocatoria' => $reglasNumeroConvocatoria,
                'lugar' => ['required', 'string', 'max:255'],
                'fecha_inicio' => ['required', 'date'],
                'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
                ...($isNewConvocatoria ? [
                    'fecha_publicacion' => ['required', 'date'],
                ] : []),
                'estatus' => [
                    $convocatoria === null ? 'sometimes' : 'required',
                    Rule::in(['Activa', 'Borrador', 'Cerrada']),
                ],
                'requisitos_especificos' => ['nullable', 'string', 'max:10000'],
                'detalles' => ['required', 'array:'.implode(',', $allowedDetails)],
                ...array_combine(
                    array_map(static fn (string $attribute): string => 'detalles.'.$attribute, array_keys($detailRules)),
                    array_values($detailRules),
                ),
            ],
            [
                'numero_convocatoria.unique' => 'Ese número ya está asignado a otra convocatoria.',
                'detalles.plazas_seleccionadas.max' => 'Cada convocatoria corresponde a un solo perfil de puesto y sus condiciones. Crea una convocatoria distinta para cada perfil o condición diferente.',
                'detalles.plazas_seleccionadas.*.not_in' => 'La plaza identificada por la clave presupuestal (:input) ya está asignada o está ocupada.',
                'detalles.clave_presupuestal.not_in' => 'La clave presupuestal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
                'detalles.diagonal.not_in' => 'La diagonal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
            ],
        );
        $selectedAlternatives = (array) ($data['detalles']['alternativas_seleccionadas'] ?? []);

        foreach ([
            '1' => 'alternativa1',
            '2' => 'alternativa2',
        ] as $alternative => $field) {
            if (
                in_array($alternative, $selectedAlternatives, true)
                && trim((string) ($data['detalles'][$field] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'detalles.'.$field => 'El texto es obligatorio cuando se aplica esta alternativa.',
                ]);
            }
        }

        if (! $numeroDebeGenerarse && ! $numeroNoModificado) {
            $prefix = self::CONVOCATORIA_PREFIXES[$classification['tipo_concurso'].'|'.$classification['tipo_personal']];
            $publicationYear = Carbon::parse(
                $data['fecha_publicacion']
                    ?? $convocatoria?->fecha_publicacion?->toDateString()
                    ?? today()->toDateString(),
            )->format('Y');
            $expectedNumberPattern = '/^'.preg_quote($prefix, '/').'(?=\d*[1-9])\d{3,}\/'.$publicationYear.'$/';

            if (preg_match($expectedNumberPattern, $numeroConvocatoriaSolicitado) !== 1) {
                throw ValidationException::withMessages([
                    'numero_convocatoria' => "El número debe tener el formato {$prefix}001/{$publicationYear} y corresponder al tipo seleccionado.",
                ]);
            }
        }
        $data['numero_convocatoria'] = $numeroDebeGenerarse
            ? null
            : ($numeroNoModificado
                ? $convocatoria?->numero_convocatoria
                : $numeroConvocatoriaSolicitado);
        $details = $data['detalles'];
        if ($convocatoria !== null && $classification['tipo_personal'] === 'No docente') {
            foreach ([
                'dia_desierto',
                'fecha_inicio_dit',
                'fecha_fin_dit',
                'fecha_resultados_pre',
                'fecha_inconformidad',
                'hora_inicio_in',
                'hora_fin_in',
                'fecha_dictamen_def',
            ] as $scheduleField) {
                if (! array_key_exists($scheduleField, $details)
                    && array_key_exists($scheduleField, $convocatoria->detalles_especificos ?? [])) {
                    $details[$scheduleField] = $convocatoria->detalles_especificos[$scheduleField];
                }
            }
        }

        if ($convocatoria === null) {
            $publicationDate = Carbon::parse($data['fecha_publicacion'])->toDateString();
            $closingDate = Carbon::parse($data['fecha_fin'])->toDateString();
            $details['fecha_recepcion_inicio'] = $publicationDate;
            $details['fecha_recepcion_fin'] = $closingDate;
            $details['periodo_vigencia'] = Carbon::parse($publicationDate)->format('d/m/Y')
                .' al '.Carbon::parse($closingDate)->format('d/m/Y');
        }

        $publication = $convocatoria?->fecha_publicacion
            ?? (isset($data['fecha_publicacion']) ? Carbon::parse($data['fecha_publicacion']) : null);
        $publication = $publication?->copy()->startOfDay() ?? today()->startOfDay();
        $receptionStart = Carbon::parse(
            $data['fecha_inicio'] ?? $convocatoria?->fecha_inicio?->toDateString() ?? $publication->toDateString(),
        )->startOfDay();
        $receptionEnd = Carbon::parse(
            $data['fecha_fin'] ?? $convocatoria?->fecha_fin?->toDateString() ?? $receptionStart->toDateString(),
        )->startOfDay();
        $globalLimit = $businessDays->naturalDeadline(
            $publication,
            Convocatoria::PUBLICATION_VALIDITY_DAYS,
        );
        $reviewStart = $businessDays->nextBusinessDay($receptionEnd->copy()->addDay());
        $preliminaryMinimum = $businessDays->addBusinessDays(
            $receptionEnd,
            Convocatoria::REVIEW_MIN_BUSINESS_DAYS,
        );
        $preliminaryMaximum = $businessDays->addBusinessDays(
            $receptionEnd,
            Convocatoria::REVIEW_MAX_BUSINESS_DAYS,
        );
        $previousSchedule = is_array($convocatoria?->schedule()) ? $convocatoria->schedule() : [];
        $preliminaryReal = is_string($previousSchedule['fecha_preliminar_real'] ?? null)
            ? $previousSchedule['fecha_preliminar_real']
            : null;
        $definitiveReal = is_string($previousSchedule['fecha_definitivo_real'] ?? null)
            ? $previousSchedule['fecha_definitivo_real']
            : null;
        $inconformityEnd = null;
        $definitiveTarget = $globalLimit->copy();

        if ($preliminaryReal !== null) {
            $preliminaryRealDate = Carbon::parse($preliminaryReal)->startOfDay();
            $inconformityEnd = $businessDays->naturalDeadline(
                $preliminaryRealDate,
                Convocatoria::INCONFORMITY_NATURAL_DAYS,
            );
            $definitiveTarget = $globalLimit->lessThan($inconformityEnd)
                ? $globalLimit->copy()
                : $inconformityEnd->copy();
        }

        $details['cronograma'] = array_replace($previousSchedule, [
            'fecha_publicacion' => $publication->toDateString(),
            'fecha_recepcion_inicio' => $receptionStart->toDateString(),
            'fecha_recepcion_fin' => $receptionEnd->toDateString(),
            'fecha_inicio_revision' => $reviewStart->toDateString(),
            'fecha_preliminar_minima' => $preliminaryMinimum->toDateString(),
            'fecha_preliminar_maxima' => $preliminaryMaximum->toDateString(),
            'fecha_preliminar_real' => $preliminaryReal,
            'fecha_inconformidad_inicio' => $preliminaryReal,
            'fecha_inconformidad_fin' => $inconformityEnd?->toDateString(),
            'fecha_definitivo_objetivo' => $definitiveTarget->toDateString(),
            'fecha_definitivo_real' => $definitiveReal,
            'fecha_limite_global' => $globalLimit->toDateString(),
            'dias_totales_maximos' => Convocatoria::PUBLICATION_VALIDITY_DAYS,
            'unidad_revision' => 'días hábiles',
        ]);

        $configuredFinalLimit = isset($details['fecha_limite_dictamenes'])
            ? Carbon::parse((string) $details['fecha_limite_dictamenes'])->startOfDay()
            : $globalLimit;
        if ($configuredFinalLimit->greaterThan($globalLimit)) {
            throw ValidationException::withMessages([
                'detalles.fecha_limite_dictamenes' => 'La fecha definitiva no puede superar los 60 días naturales desde la publicación.',
            ]);
        }
        $details['lugar_emision'] = trim($data['lugar']);
        $details['localidad_instituto'] = 'Matamoros, Tamaulipas';
        $institute = trim((string) ($details['instituto'] ?? ''));
        $details['instituto'] = $classification['tipo_personal'] === 'No docente'
            ? ($institute !== '' ? $institute : 'Matamoros')
            : trim($data['lugar']);
        $details['fecha_emision'] = $data['fecha_publicacion']
            ?? $details['fecha_emision']
            ?? $convocatoria?->fecha_publicacion?->toDateString()
            ?? today()->toDateString();
        unset($data['detalles']);
        unset($data['lugar']);
        $details['plazas_disponibles'] = $convocatoria?->availablePositionsCount() ?? 1;
        if (
            $classification['tipo_personal'] === 'Docente'
            && $classification['tipo_concurso'] === 'Abierta'
            && ! array_key_exists('pruebas_evaluacion', $details)
        ) {
            $details['pruebas_evaluacion'] = Convocatoria::EVALUATION_TESTS;
        }

        if (! isset($data['estatus'])) {
            $data['estatus'] = 'Activa';
        }
        $fechaInicio = Carbon::parse($data['fecha_inicio'])->startOfDay();
        $minimumBusinessDayClosingDate = $businessDays->addBusinessDays($fechaInicio, 10);
        $fechaFin = isset($data['fecha_fin'])
            ? Carbon::parse($data['fecha_fin'])
            : $minimumBusinessDayClosingDate->copy();

        if (
            $classification['tipo_personal'] === 'Docente'
            && $fechaFin->greaterThan($minimumBusinessDayClosingDate)
        ) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La fecha de cierre de una convocatoria docente no puede ser posterior al '.$minimumBusinessDayClosingDate->format('d/m/Y').' (10 días hábiles después del inicio).',
            ]);
        }

        if (
            $classification['tipo_personal'] === 'No docente'
            && $fechaFin->lessThan($minimumBusinessDayClosingDate)
        ) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La fecha de cierre de una convocatoria no docente debe ser a partir del '.$minimumBusinessDayClosingDate->format('d/m/Y').' (10 días hábiles después del inicio).',
            ]);
        }

        return [
            ...$data,
            'fecha_fin' => $fechaFin->toDateString(),
            ...$classification,
            'categoria_nivel' => match ([$classification['tipo_personal'], $classification['tipo_concurso']]) {
                ['Docente', 'Abierta'], ['No docente', 'Abierta'] => $details['categoria_nivel'],
                ['Docente', 'Cerrada'] => $details['categoria_aspirada'],
                ['No docente', 'Cerrada'] => $details['categoria_vacante'],
            },
            'plaza_disponible' => (string) ($details['plazas_disponibles'] ?? 'No especificada'),
            'jornada_horario' => match ([$classification['tipo_personal'], $classification['tipo_concurso']]) {
                ['Docente', 'Abierta'] => 'Días: '.$details['jornada_dias'].'; horario: '.$details['horario_laboral'],
                ['Docente', 'Cerrada'] => $details['horas'].' horas',
                default => $details['jornada_horario'] ?? 'No especificada',
            },
            'salario' => $details['salario'] ?? null,
            'detalles_especificos' => $details,
        ];
    }

    private function nextConvocatoriaNumber(
        string $tipoConcurso,
        string $tipoPersonal,
        string $fechaPublicacion,
    ): string {
        $prefix = self::CONVOCATORIA_PREFIXES[$tipoConcurso.'|'.$tipoPersonal]
            ?? throw new InvalidArgumentException('La clasificación no tiene un prefijo de convocatoria asignado.');
        $year = Carbon::parse($fechaPublicacion)->format('Y');

        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)\/'.$year.'$/';
        $latestSequence = Convocatoria::query()
            ->where('tipo_concurso', $tipoConcurso)
            ->where('tipo_personal', $tipoPersonal)
            ->where('numero_convocatoria', 'like', $prefix.'%/'.$year)
            ->pluck('numero_convocatoria')
            ->reduce(function (int $latest, string $number) use ($pattern): int {
                if (preg_match($pattern, $number, $matches) !== 1) {
                    return $latest;
                }

                return max($latest, (int) $matches[1]);
            }, 0);

        return $prefix.str_pad((string) ($latestSequence + 1), 3, '0', STR_PAD_LEFT).'/'.$year;
    }

    private function lockConvocatoriaNumberSequence(): void
    {
        $lock = DB::table('convocatoria_numero_locks')
            ->where('id', 1)
            ->lockForUpdate()
            ->first();

        if ($lock === null) {
            throw new RuntimeException('No se encontró el bloqueo de numeración de convocatorias.');
        }
    }

    private function ensureConvocatoriaNumberIsAvailable(
        string $numeroConvocatoria,
        string $tipoConcurso,
        ?int $convocatoriaId = null,
    ): void {
        $query = Convocatoria::query()
            ->where('tipo_concurso', $tipoConcurso)
            ->where('numero_convocatoria', $numeroConvocatoria)
            ->when(
                $convocatoriaId !== null,
                fn ($query) => $query->where('id', '!=', $convocatoriaId),
            );

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'numero_convocatoria' => 'Ese número ya está asignado a otra convocatoria.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function generatedConvocatoriaTitle(array $details): string
    {
        $parts = array_filter([
            trim((string) ($details['numero_convocatoria'] ?? '')),
            trim((string) ($details['clave_presupuestal'] ?? '')),
        ], static fn (string $value): bool => $value !== '');

        return mb_substr(implode(' - ', $parts), 0, 255);
    }

    private function preparePublicationDrivenCreation(
        Request $request,
        string $tipoPersonal,
        BusinessDayCalendar $businessDays,
    ): void {
        $input = $request->validate([
            'lugar' => ['required', 'string', 'max:255'],
            'fecha_publicacion' => ['required', 'date'],
        ]);
        $publicationDate = Carbon::parse($input['fecha_publicacion'])->startOfDay();
        $closingDate = $businessDays->addBusinessDays($publicationDate, 10);
        $reviewDeadline = $businessDays->naturalDeadline(
            $publicationDate,
            Convocatoria::PUBLICATION_VALIDITY_DAYS,
        );
        $requestedClosingDate = $closingDate->toDateString();
        if ($tipoPersonal === 'No docente' && $request->filled('fecha_fin')) {
            $requestedClosingDate = $request->validate([
                'fecha_fin' => ['required', 'date'],
            ])['fecha_fin'];
        }
        $details = (array) $request->input('detalles', []);

        $reviewStart = $businessDays->nextBusinessDay(
            Carbon::parse($requestedClosingDate)->copy()->addDay(),
        );
        $preliminaryMinimum = $businessDays->addBusinessDays(
            Carbon::parse($requestedClosingDate)->startOfDay(),
            Convocatoria::REVIEW_MIN_BUSINESS_DAYS,
        );
        $preliminaryMaximum = $businessDays->addBusinessDays(
            Carbon::parse($requestedClosingDate)->startOfDay(),
            Convocatoria::REVIEW_MAX_BUSINESS_DAYS,
        );
        $inconformityDeadline = $businessDays->naturalDeadline(
            $preliminaryMaximum,
            Convocatoria::INCONFORMITY_NATURAL_DAYS,
        );
        $definitiveTarget = $reviewDeadline->lessThan($inconformityDeadline)
            ? $reviewDeadline
            : $inconformityDeadline;

        $schedule = [
            'fecha_publicacion' => $publicationDate->toDateString(),
            'fecha_recepcion_inicio' => $publicationDate->toDateString(),
            'fecha_recepcion_fin' => $requestedClosingDate,
            'fecha_inicio_revision' => $reviewStart->toDateString(),
            'fecha_preliminar_minima' => $preliminaryMinimum->toDateString(),
            'fecha_preliminar_maxima' => $preliminaryMaximum->toDateString(),
            'fecha_inconformidad_inicio' => $preliminaryMaximum->toDateString(),
            'fecha_inconformidad_fin' => $inconformityDeadline->toDateString(),
            'fecha_definitivo_objetivo' => $definitiveTarget->toDateString(),
            'fecha_limite_global' => $reviewDeadline->toDateString(),
            'dias_totales_maximos' => Convocatoria::PUBLICATION_VALIDITY_DAYS,
            'unidad_revision' => 'días hábiles',
        ];

        if ($tipoPersonal === 'No docente') {
            $scheduleBaseDate = Carbon::parse($requestedClosingDate)->startOfDay();
            $details = array_replace([
                'dia_desierto' => $scheduleBaseDate->copy()->addDay()->toDateString(),
                'fecha_inicio_dit' => $scheduleBaseDate->copy()->addDay()->toDateString(),
                'fecha_fin_dit' => $scheduleBaseDate->copy()->addDays(31)->toDateString(),
                'fecha_resultados_pre' => $scheduleBaseDate->copy()->addDays(32)->toDateString(),
                'fecha_inconformidad' => $scheduleBaseDate->copy()->addDays(32)->toDateString(),
                'hora_inicio_in' => '12:00',
                'hora_fin_in' => '13:00',
                'fecha_dictamen_def' => $scheduleBaseDate->copy()->addDays(49)->toDateString(),
            ], $details);
        }

        $request->merge([
            'fecha_inicio' => $publicationDate->toDateString(),
            'fecha_fin' => $requestedClosingDate,
            'fecha_publicacion' => $publicationDate->toDateString(),
            'detalles' => array_replace($details, [
                'lugar_recepcion' => 'TecNM de Matamoros',
                'fecha_recepcion_inicio' => $publicationDate->toDateString(),
                'fecha_recepcion_fin' => $requestedClosingDate,
                'periodo_vigencia' => $publicationDate->format('d/m/Y').' al '.$closingDate->format('d/m/Y'),
                'fecha_fin_vigencia' => $reviewDeadline->toDateString(),
                'fecha_limite_dictamenes' => $reviewDeadline->toDateString(),
                'cronograma' => $schedule,
            ]),
        ]);
    }

    private function prepareAutomaticTeachingCreation(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
    ): void {
        $input = $request->validate([
            'detalles.diagonal' => ['nullable', 'string', 'max:100'],
            'detalles.clave_presupuestal' => ['nullable', 'string', 'max:100'],
        ]);
        $diagonal = mb_strtoupper(trim($input['detalles']['diagonal'] ?? ''));
        $budgetKey = mb_strtoupper(trim($input['detalles']['clave_presupuestal'] ?? ''));
        $plaza = null;

        if ($diagonal !== '') {
            $plaza = CatalogoPlaza::query()
                ->where('tipo_personal', CatalogoPlaza::PERSONNEL_TEACHING)
                ->where('diagonal', $diagonal)
                ->first();

            if ($plaza === null) {
                throw ValidationException::withMessages([
                    'detalles.diagonal' => 'Selecciona una diagonal existente en el catálogo vigente.',
                ]);
            }

            $budgetKey = $plaza->clave_presupuestal;
        } elseif ($budgetKey === '') {
            throw ValidationException::withMessages([
                'detalles.clave_presupuestal' => 'Introduce una diagonal o una clave presupuestal.',
            ]);
        }

        $positionCode = $plazaAvailability->positionCodeFromBudgetKey($budgetKey);

        if ($positionCode === null) {
            throw ValidationException::withMessages([
                'detalles.clave_presupuestal' => 'La clave presupuestal debe identificar una plaza docente válida del catálogo.',
            ]);
        }

        if (
            $diagonal === ''
            && in_array($positionCode, $plazaAvailability->unavailablePositionCodes(), true)
        ) {
            throw ValidationException::withMessages([
                'detalles.clave_presupuestal' => 'La plaza ya está ocupada o asignada a otra convocatoria activa.',
            ]);
        }

        $plaza ??= CatalogoPlaza::query()
            ->where('tipo_personal', CatalogoPlaza::PERSONNEL_TEACHING)
            ->where('clave_presupuestal', $budgetKey)
            ->orderBy('id')
            ->first();

        if ($plaza === null) {
            throw ValidationException::withMessages([
                'detalles.clave_presupuestal' => 'Selecciona una clave presupuestal existente en el catálogo vigente.',
            ]);
        }

        $details = (array) $request->input('detalles', []);
        $documents = (new Convocatoria([
            'tipo_personal' => 'Docente',
            'tipo_concurso' => 'Abierta',
        ]))->applicantDocumentRequirements();

        $details = array_replace($details, [
            'clave_presupuestal' => $plaza->clave_presupuestal,
            'diagonal' => $plaza->diagonal,
            'plazas_seleccionadas' => [$positionCode],
            'horario_recepcion' => $details['horario_recepcion'] ?? 'Por definir',
            'pruebas_evaluacion' => Convocatoria::EVALUATION_TESTS,
            'documentacion_obligatoria' => implode("\n", array_column($documents, 'label')),
        ]);

        $request->merge([
            'detalles' => $details,
        ]);
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function detailRules(
        string $tipoPersonal,
        string $tipoConcurso,
        array $reservedPlazaCodes,
        array $reservedBudgetKeys,
        array $reservedDiagonals,
        bool $isNewConvocatoria,
    ): array {
        $catalogFieldRules = [
            'clave_presupuestal' => ['nullable', 'string', 'max:100'],
            'diagonal' => ['nullable', 'string', 'max:100', Rule::notIn($reservedDiagonals)],
            'ur' => ['nullable', 'string', 'max:100'],
            'jornada' => ['nullable', 'string', 'max:50'],
            'descripcion_plaza' => ['nullable', 'string', 'max:500'],
            'horas' => ['nullable', 'string', 'max:50'],
            'jornada_dias' => ['nullable', 'string', 'max:150'],
            'horario_laboral' => ['nullable', 'string', 'max:150'],
            'area_conocimiento' => ['nullable', 'string', 'max:255'],
            'area_materia' => ['nullable', 'string', 'max:255'],
            'asignaturas' => ['nullable', 'array', 'max:3'],
            'asignaturas.*' => ['required', 'string', 'max:255'],
            'adscripcion' => ['nullable', 'string', 'max:255'],
            'departamento_adscripcion' => ['nullable', 'string', 'max:255'],
            'perfil_academico' => ['nullable', 'string', 'max:5000'],
            'requisitos_reglamentarios' => ['nullable', 'string', 'max:5000'],
            'periodo_contratacion' => ['nullable', 'string', 'max:255'],
            'hora_inicio_m' => ['required', 'date_format:H:i'],
            'hora_fin_m' => ['required', 'date_format:H:i'],
            'hora_inicio_v' => ['required', 'date_format:H:i'],
            'hora_fin_v' => ['required', 'date_format:H:i'],
            'lugar_recepcion' => ['nullable', 'string', 'max:255'],
            'fecha_recepcion_inicio' => ['nullable', 'date'],
            'fecha_recepcion_fin' => ['nullable', 'date'],
            'horario_recepcion' => ['nullable', 'string', 'max:150'],
            'periodo_vigencia' => ['nullable', 'string', 'max:255'],
            'fecha_limite_dictamenes' => ['nullable', 'date'],
            'fecha_fin_vigencia' => ['nullable', 'date'],
            'salario' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ];
        $nonTeachingScheduleRules = [
            'dia_desierto' => [$isNewConvocatoria ? 'required' : 'nullable', 'date'],
            'fecha_inicio_dit' => [$isNewConvocatoria ? 'required' : 'nullable', 'date'],
            'fecha_fin_dit' => [$isNewConvocatoria ? 'required' : 'nullable', 'date'],
            'fecha_resultados_pre' => [$isNewConvocatoria ? 'required' : 'nullable', 'date'],
            'fecha_inconformidad' => [$isNewConvocatoria ? 'required' : 'nullable', 'date'],
            'hora_inicio_in' => [$isNewConvocatoria ? 'required' : 'nullable', 'date_format:H:i'],
            'hora_fin_in' => [$isNewConvocatoria ? 'required' : 'nullable', 'date_format:H:i'],
            'fecha_dictamen_def' => [$isNewConvocatoria ? 'required' : 'nullable', 'date'],
        ];

        return match ([$tipoPersonal, $tipoConcurso]) {
            ['Docente', 'Abierta'] => [
                ...$catalogFieldRules,
                'clave_presupuestal' => ['required', 'string', 'max:100', Rule::notIn($reservedBudgetKeys)],
                'descripcion_plaza' => ['required', 'string', 'max:500'],
                'categoria_nivel' => ['required', 'string', 'max:150'],
                'plazas_seleccionadas' => ['required', 'array', 'min:1', 'max:1'],
                'plazas_seleccionadas.*' => [
                    'required',
                    'string',
                    'distinct:strict',
                    Rule::in(array_keys(Convocatoria::TEACHING_POSITIONS)),
                    Rule::notIn($reservedPlazaCodes),
                ],
                'horas' => ['required', 'string', 'max:50'],
                'jornada_dias' => ['required', 'string', 'max:150'],
                'horario_laboral' => ['required', 'string', 'max:150'],
                'salario' => ['required', 'numeric', 'min:0', 'max:9999999999'],
                'area_conocimiento' => ['required', 'string', 'max:255'],
                'area_materia' => ['required', 'string', 'max:255'],
                'asignaturas' => ['required', 'array', 'min:1', 'max:3'],
                'asignaturas.*' => ['required', 'string', 'max:255'],
                'adscripcion' => ['required', 'string', 'max:255'],
                'departamento_adscripcion' => ['required', 'string', 'max:255'],
                'perfil_academico' => ['required', 'string', 'max:5000'],
                'requisitos_reglamentarios' => ['required', 'string', 'max:5000'],
                'generales' => ['nullable', 'string', 'max:5000'],
                'alternativas_seleccionadas' => ['nullable', 'array', 'min:1', 'max:2'],
                'alternativas_seleccionadas.*' => ['required', 'string', 'distinct:strict', Rule::in(['1', '2'])],
                'alternativa1' => ['nullable', 'string', 'max:5000'],
                'alternativa2' => ['nullable', 'string', 'max:5000'],
                'pruebas_evaluacion' => ['sometimes', 'array', 'min:1'],
                'pruebas_evaluacion.*' => ['required', Rule::in(Convocatoria::EVALUATION_TESTS)],
                'documentacion_obligatoria' => ['required', 'string', 'max:5000'],
            ],
            ['Docente', 'Cerrada'] => [
                ...$catalogFieldRules,
                'procesos_cerrados' => ['nullable', 'array', 'min:1'],
                'procesos_cerrados.*' => [
                    'required',
                    'string',
                    'distinct:strict',
                    Rule::in(array_keys(Convocatoria::CLOSED_PROCESS_TYPES)),
                ],
                'categoria_actual' => ['nullable', 'string', 'max:150'],
                'categoria_aspirada' => ['required', 'string', 'max:150'],
                'plazas_seleccionadas' => ['required', 'array', 'min:1', 'max:1'],
                'plazas_seleccionadas.*' => [
                    'required',
                    'string',
                    'distinct:strict',
                    Rule::in(array_keys(Convocatoria::TEACHING_POSITIONS)),
                    Rule::notIn($reservedPlazaCodes),
                ],
                'clave_presupuestal' => ['required', 'string', 'max:100', Rule::notIn($reservedBudgetKeys)],
                'descripcion_plaza' => ['required', 'string', 'max:500'],
                'salario' => ['required', 'numeric', 'min:0', 'max:9999999999'],
                'horas' => ['required', 'string', 'max:50'],
                'alternativas_seleccionadas' => ['nullable', 'array', 'min:1', 'max:2'],
                'alternativas_seleccionadas.*' => ['required', 'string', 'distinct:strict', Rule::in(['1', '2'])],
                'alternativa1' => ['nullable', 'string', 'max:5000'],
                'alternativa2' => ['nullable', 'string', 'max:5000'],
                'fecha_fin_vigencia' => ['required', 'date'],
                'fecha_limite_dictamenes' => ['required', 'date'],
            ],
            ['No docente', 'Abierta'] => [
                ...$catalogFieldRules,
                ...$nonTeachingScheduleRules,
                'instituto' => ['nullable', 'string', 'max:255'],
                'clave_presupuestal' => ['required', 'string', 'max:100', Rule::notIn($reservedBudgetKeys)],
                'descripcion_plaza' => ['required', 'string', 'max:500'],
                'grupo_puesto' => ['required', 'string', 'max:150'],
                'categoria_nivel' => ['required', 'string', 'max:150'],
                'salario' => ['required', 'numeric', 'min:0', 'max:9999999999'],
                'jornada_horario' => ['required', 'string', 'max:150'],
                'adscripcion' => ['required', 'string', 'max:255'],
                'escolaridad_minima' => ['required', 'string', 'max:2000'],
                'competencias' => ['required', 'string', 'max:5000'],
                'requisitos_ingreso' => ['required', 'string', 'max:5000'],
                'generales' => ['nullable', 'string', 'max:5000'],
                'despensa_mensual' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
                'alternativas_seleccionadas' => ['nullable', 'array', 'max:2'],
                'alternativas_seleccionadas.*' => ['required', 'string', 'distinct:strict', Rule::in(['1', '2'])],
                'alternativa1' => ['nullable', 'string', 'max:5000'],
                'alternativa2' => ['nullable', 'string', 'max:5000'],
            ],
            ['No docente', 'Cerrada'] => [
                ...$catalogFieldRules,
                ...$nonTeachingScheduleRules,
                'instituto' => ['nullable', 'string', 'max:255'],
                'clave_presupuestal' => ['required', 'string', 'max:100', Rule::notIn($reservedBudgetKeys)],
                'descripcion_plaza' => ['required', 'string', 'max:500'],
                'grupo_puesto' => ['required', 'string', 'max:150'],
                'categoria_vacante' => ['required', 'string', 'max:150'],
                'salario' => ['required', 'numeric', 'min:0', 'max:9999999999'],
                'horas' => ['required', 'string', 'max:50'],
                'escolaridad_minima' => ['required', 'string', 'max:2000'],
                'competencias' => ['required', 'string', 'max:5000'],
                'requisitos_ingreso' => ['required', 'string', 'max:5000'],
                'generales' => ['nullable', 'string', 'max:5000'],
                'despensa_mensual' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
                'fecha_fin_vigencia' => ['required', 'date'],
                'fecha_limite_dictamenes' => ['required', 'date'],
                'factor_aptitud' => ['nullable', 'string', 'max:5000'],
                'factor_conocimientos' => ['nullable', 'string', 'max:5000'],
                'factor_disciplina' => ['nullable', 'string', 'max:5000'],
                'factor_puntualidad' => ['nullable', 'string', 'max:5000'],
                'alternativas_seleccionadas' => ['nullable', 'array', 'max:2'],
                'alternativas_seleccionadas.*' => ['required', 'string', 'distinct:strict', Rule::in(['1', '2'])],
                'alternativa1' => ['nullable', 'string', 'max:5000'],
                'alternativa2' => ['nullable', 'string', 'max:5000'],
            ],
        };
    }

    /**
     * @param  array{tipo_concurso: string, tipo_personal: string}  $classification
     */
    private function applyCatalogValues(
        Request $request,
        array $classification,
        ?Convocatoria $convocatoria,
        TeachingPlazaAvailability $plazaAvailability,
    ): void {
        $details = $request->input('detalles', []);

        if (! is_array($details)) {
            return;
        }

        $diagonal = $details['diagonal'] ?? null;
        $usesDiagonalLookup = is_string($diagonal) && trim($diagonal) !== '';
        $budgetKey = $details['clave_presupuestal'] ?? null;

        if (! $usesDiagonalLookup && (! is_string($budgetKey) || trim($budgetKey) === '')) {
            return;
        }

        $personnelType = $classification['tipo_personal'];
        if ($usesDiagonalLookup) {
            $plaza = CatalogoPlaza::query()
                ->where('tipo_personal', $personnelType)
                ->where('diagonal', mb_strtoupper(trim($diagonal)))
                ->first();

            if ($plaza === null) {
                throw ValidationException::withMessages([
                    'detalles.diagonal' => 'Selecciona una diagonal existente en el catálogo vigente.',
                ]);
            }

            $key = mb_strtoupper(trim($plaza->clave_presupuestal));
        } else {
            $key = mb_strtoupper(trim($budgetKey));
            $plaza = null;
        }

        if ($classification['tipo_personal'] === 'Docente') {
            $positionCode = $plazaAvailability->positionCodeFromBudgetKey($key);
            $existingKey = data_get($convocatoria?->detalles_especificos, 'clave_presupuestal');
            $existingPositions = data_get($convocatoria?->detalles_especificos, 'plazas_seleccionadas', []);

            if (
                $positionCode === null
                && is_string($existingKey)
                && mb_strtoupper(trim($existingKey)) === $key
                && is_array($existingPositions)
                && is_string($existingPositions[0] ?? null)
                && array_key_exists($existingPositions[0], Convocatoria::TEACHING_POSITIONS)
            ) {
                $positionCode = $existingPositions[0];
            }

            if ($positionCode === null) {
                throw ValidationException::withMessages([
                    'detalles.clave_presupuestal' => 'La clave presupuestal debe identificar una plaza docente válida del catálogo.',
                ]);
            }

            $details['plazas_seleccionadas'] = [$positionCode];
            $request->merge([
                'detalles' => $details,
            ]);
        }

        $plaza ??= CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->where('clave_presupuestal', $key)
            ->orderBy('id')
            ->first();

        if ($plaza === null) {
            $existingKey = data_get($convocatoria?->detalles_especificos, 'clave_presupuestal');
            $isExistingKey = is_string($existingKey) && mb_strtoupper(trim($existingKey)) === $key;

            if (
                CatalogoPlaza::query()->where('tipo_personal', $personnelType)->exists()
                && ! $isExistingKey
            ) {
                throw ValidationException::withMessages([
                    'detalles.clave_presupuestal' => 'Selecciona una clave presupuestal existente en el catálogo vigente.',
                ]);
            }

            return;
        }

        $details['clave_presupuestal'] = $plaza->clave_presupuestal;
        $details['diagonal'] = $plaza->diagonal;
        $categoryField = match ([$classification['tipo_personal'], $classification['tipo_concurso']]) {
            ['Docente', 'Cerrada'] => 'categoria_aspirada',
            ['No docente', 'Cerrada'] => 'categoria_vacante',
            default => 'categoria_nivel',
        };
        $alternativeI = $plaza->alternativa_i;
        $alternativeII = $plaza->alternativa_ii;
        $legacyAlternativeType = (string) $plaza->tipo_alternativa;

        if (($alternativeI === null || trim($alternativeI) === '') && $legacyAlternativeType === '1') {
            $alternativeI = $plaza->alternativa;
        }

        if (($alternativeII === null || trim($alternativeII) === '') && $legacyAlternativeType === '2') {
            $alternativeII = $plaza->alternativa;
        }

        $availableAlternatives = array_filter([
            '1' => is_string($alternativeI) && trim($alternativeI) !== '' ? $alternativeI : null,
            '2' => is_string($alternativeII) && trim($alternativeII) !== '' ? $alternativeII : null,
        ]);
        $selectionWasSubmitted = $request->input('alternativas_seleccionadas_present') === '1';
        $selectionFieldWasSubmitted = array_key_exists('alternativas_seleccionadas', $details);
        $submittedSelections = $details['alternativas_seleccionadas'] ?? [];

        if ($submittedSelections !== null && $submittedSelections !== [] && ! is_array($submittedSelections)) {
            throw ValidationException::withMessages([
                'detalles.alternativas_seleccionadas' => 'Selecciona opciones válidas para las alternativas.',
            ]);
        }

        $selectedAlternatives = [];

        foreach ((array) $submittedSelections as $selection) {
            if (! is_string($selection) || ! in_array($selection, ['1', '2'], true)) {
                throw ValidationException::withMessages([
                    'detalles.alternativas_seleccionadas' => 'Selecciona opciones válidas para las alternativas.',
                ]);
            }

            $selectedAlternatives[] = $selection;
        }

        if (! $selectionWasSubmitted && ! $selectionFieldWasSubmitted) {
            $selectedAlternatives = array_keys($availableAlternatives);
        } elseif ($availableAlternatives !== []) {
            if (
                $selectedAlternatives === []
                && $personnelType !== CatalogoPlaza::PERSONNEL_NON_TEACHING
            ) {
                throw ValidationException::withMessages([
                    'detalles.alternativas_seleccionadas' => 'Selecciona al menos una alternativa disponible.',
                ]);
            }

            if (array_diff($selectedAlternatives, array_keys($availableAlternatives)) !== []) {
                throw ValidationException::withMessages([
                    'detalles.alternativas_seleccionadas' => 'Solo puedes seleccionar alternativas con texto disponible en el catálogo.',
                ]);
            }
        }

        if ($selectedAlternatives !== [] || $personnelType === CatalogoPlaza::PERSONNEL_NON_TEACHING) {
            $details['alternativas_seleccionadas'] = $selectedAlternatives;
        } else {
            unset($details['alternativas_seleccionadas']);
        }

        $catalogValues = [
            'clave_presupuestal' => $plaza->clave_presupuestal,
            'diagonal' => $plaza->diagonal,
            'ur' => $plaza->ur,
            $categoryField => $plaza->categoria,
            'descripcion_plaza' => $plaza->descripcion_plaza,
            'grupo_puesto' => $plaza->grupo_puesto,
            'horas' => $plaza->horas_plaza,
            'jornada_dias' => $plaza->dias_trabajo,
            'horario_laboral' => $plaza->horario_labores,
            'area_conocimiento' => $plaza->area_conocimiento,
            'area_materia' => $plaza->disciplina_area_conocimiento,
            'asignaturas' => $plaza->asignaturas,
            'adscripcion' => $plaza->adscripcion,
            'departamento_adscripcion' => $plaza->departamento_adscripcion,
            'perfil_academico' => $plaza->perfil_academico_requerido,
            'requisitos_reglamentarios' => $plaza->requisitos_reglamentarios,
            'periodo_contratacion' => $plaza->periodo_contratacion,
            'escolaridad_minima' => $plaza->escolaridad_minima,
            'competencias' => $plaza->competencias,
            'requisitos_ingreso' => $plaza->requisitos_ingreso,
            'generales' => $plaza->generales,
            'alternativa1' => $alternativeI ?? 'No aplica.',
            'alternativa2' => $alternativeII ?? 'No aplica.',
        ];
        $catalogValues = array_filter(
            $catalogValues,
            static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [],
        );

        if ($classification['tipo_personal'] === 'No docente' && $classification['tipo_concurso'] === 'Abierta') {
            $workSchedule = implode(' · ', array_filter([
                $plaza->horas_plaza ? $plaza->horas_plaza : null,
                $plaza->dias_trabajo,
                $plaza->horario_labores,
            ]));

            if ($workSchedule !== '') {
                $catalogValues['jornada_horario'] = $workSchedule;
            }
        }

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

        if ($salary !== null) {
            $catalogValues['salario'] = $salary->sueldo_mensual;

            if ($personnelType === CatalogoPlaza::PERSONNEL_NON_TEACHING) {
                $catalogValues['despensa_mensual'] = $salary->despensa_mensual;
            }
        }

        $isAutomaticTeachingCreation = $convocatoria === null
            && $classification['tipo_personal'] === 'Docente'
            && $classification['tipo_concurso'] === 'Abierta';
        $allowsCatalogOverrides = $convocatoria !== null
            || $isAutomaticTeachingCreation
            || $classification['tipo_concurso'] === 'Cerrada'
            || $classification['tipo_personal'] === 'No docente';
        if ($allowsCatalogOverrides) {
            $catalogDetails = $catalogValues;

            foreach ($details as $field => $value) {
                if (
                    $isAutomaticTeachingCreation
                    && array_key_exists($field, $catalogValues)
                    && is_string($value)
                    && mb_strtolower(trim($value)) === 'por definir'
                ) {
                    continue;
                }

                if (
                    $isAutomaticTeachingCreation
                    && $field === 'asignaturas'
                    && array_key_exists('asignaturas', $catalogValues)
                    && is_array($value)
                ) {
                    $value = array_values(array_filter(
                        $value,
                        static fn (mixed $subject): bool => ! is_string($subject)
                            || mb_strtolower(trim($subject)) !== 'por definir',
                    ));
                }

                if ($value !== null && $value !== '' && $value !== []) {
                    $catalogDetails[$field] = $value;
                }
            }
        } else {
            $catalogDetails = array_replace($details, $catalogValues);
        }
        if (
            $classification['tipo_personal'] === 'Docente'
            && $classification['tipo_concurso'] === 'Abierta'
            && $isAutomaticTeachingCreation
        ) {
            foreach ([
                'categoria_nivel',
                'descripcion_plaza',
                'horas',
                'jornada_dias',
                'horario_laboral',
                'area_conocimiento',
                'area_materia',
                'adscripcion',
                'departamento_adscripcion',
                'perfil_academico',
                'requisitos_reglamentarios',
                'periodo_contratacion',
            ] as $field) {
                if (! array_key_exists($field, $catalogDetails)) {
                    $catalogDetails[$field] = 'Por definir';
                }
            }

            if (! array_key_exists('asignaturas', $catalogDetails)) {
                $catalogDetails['asignaturas'] = ['Por definir'];
            }
        }
        if (
            $classification['tipo_personal'] === 'Docente'
            && $classification['tipo_concurso'] === 'Abierta'
            && $plaza !== null
        ) {
            $submittedUr = $details['ur'] ?? null;
            $catalogDetails['ur'] = is_string($submittedUr) && trim($submittedUr) !== ''
                ? $submittedUr
                : $plaza->ur;

            foreach (['generales'] as $field) {
                if ($plaza->{$field} !== null && $plaza->{$field} !== '') {
                    $catalogDetails[$field] = $plaza->{$field};
                }
            }
        }

        if ($classification['tipo_personal'] === 'Docente') {
            foreach ([
                'alternativa1' => $alternativeI,
                'alternativa2' => $alternativeII,
            ] as $field => $catalogValue) {
                $submittedValue = $details[$field] ?? null;
                $alternativeNumber = $field === 'alternativa1' ? '1' : '2';
                $isSelected = in_array($alternativeNumber, $selectedAlternatives, true);
                $isNoAplica = is_string($submittedValue)
                    && mb_strtolower(trim($submittedValue)) === 'no aplica.';

                $catalogDetails[$field] = is_string($submittedValue)
                    && trim($submittedValue) !== ''
                    && ! ($isSelected && $isNoAplica)
                    ? $submittedValue
                    : ($catalogValue ?? 'No aplica.');
            }

            if ($selectedAlternatives !== []) {
                $catalogDetails['alternativas_seleccionadas'] = $selectedAlternatives;
            }
        } else {
            foreach ([
                'alternativa1' => $alternativeI,
                'alternativa2' => $alternativeII,
            ] as $field => $catalogValue) {
                $alternativeNumber = $field === 'alternativa1' ? '1' : '2';
                $isSelected = in_array($alternativeNumber, $selectedAlternatives, true);
                $submittedValue = $details[$field] ?? null;

                $catalogDetails[$field] = $isSelected
                    ? (is_string($submittedValue) && trim($submittedValue) !== ''
                        ? $submittedValue
                        : ($catalogValue ?? ''))
                    : '';
            }

            $catalogDetails['alternativas_seleccionadas'] = $selectedAlternatives;
        }

        $request->merge([
            'detalles' => $catalogDetails,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function auditableAttributes(Convocatoria $convocatoria): array
    {
        return $convocatoria->only([
            'titulo',
            'numero_convocatoria',
            'tipo_concurso',
            'tipo_personal',
            'categoria_nivel',
            'plaza_disponible',
            'jornada_horario',
            'salario',
            'fecha_inicio',
            'fecha_fin',
            'fecha_publicacion',
            'estatus',
            'requisitos_especificos',
            'detalles_especificos',
        ]);
    }
}
