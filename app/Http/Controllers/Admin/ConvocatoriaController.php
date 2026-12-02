<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CatalogoPlaza;
use App\Models\CatalogoSalario;
use App\Models\Convocatoria;
use App\Services\OneDriveDocumentStorage;
use App\Services\TeachingPlazaAvailability;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConvocatoriaController extends Controller
{
    public function index(): View
    {
        return view('admin.convocatorias.index', [
            'convocatorias' => Convocatoria::query()
                ->withCount([
                    'postulaciones',
                    'postulaciones as pendientes_count' => fn ($query) => $query
                        ->where('estatus', 'pendiente'),
                ])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(15),
        ]);
    }

    public function create(Request $request): View
    {
        $selectedTypes = null;

        if ($request->hasAny(['tipo_concurso', 'tipo_personal'])) {
            $selectedTypes = $request->validate([
                'tipo_concurso' => ['required', Rule::in(['Abierta', 'Cerrada'])],
                'tipo_personal' => ['required', Rule::in(['Docente', 'No docente'])],
            ]);
        }

        return view('admin.convocatorias.create', [
            'selectedTypes' => $selectedTypes,
        ]);
    }

    public function store(Request $request, TeachingPlazaAvailability $plazaAvailability): RedirectResponse
    {
        $data = $this->validatedData($request, $plazaAvailability);
        $actor = $request->user();

        DB::transaction(function () use ($data, $actor): void {
            $convocatoria = Convocatoria::create([
                ...$data,
                'created_by' => $actor->id,
            ]);

            AuditLog::record('convocatoria.created', $actor, null, [
                'convocatoria_id' => $convocatoria->id,
                'after' => $this->auditableAttributes($convocatoria),
            ]);
        });

        return redirect()->route('admin.convocatorias.index')
            ->with('status', 'La convocatoria fue creada.');
    }

    public function edit(Convocatoria $convocatoria): View
    {
        return view('admin.convocatorias.edit', [
            'convocatoria' => $convocatoria,
        ]);
    }

    public function update(
        Request $request,
        Convocatoria $convocatoria,
        TeachingPlazaAvailability $plazaAvailability,
    ): RedirectResponse {
        $data = $this->validatedData($request, $plazaAvailability, $convocatoria);
        $actor = $request->user();

        DB::transaction(function () use ($data, $convocatoria, $actor): void {
            $convocatoria = Convocatoria::query()->lockForUpdate()->findOrFail($convocatoria->id);
            $before = $this->auditableAttributes($convocatoria);
            $convocatoria->update($data);

            AuditLog::record('convocatoria.updated', $actor, null, [
                'convocatoria_id' => $convocatoria->id,
                'before' => $before,
                'after' => $this->auditableAttributes($convocatoria->refresh()),
            ]);
        });

        return redirect()->route('admin.convocatorias.index')
            ->with('status', 'La convocatoria fue actualizada.');
    }

    public function destroy(
        Request $request,
        Convocatoria $convocatoria,
        OneDriveDocumentStorage $documentStorage,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $convocatoria, $documentStorage): void {
            $convocatoria = Convocatoria::query()->lockForUpdate()->findOrFail($convocatoria->id);
            $postulaciones = $convocatoria->postulaciones()
                ->with(['documentos', 'inconformidad'])
                ->get();
            $postulantesCount = $postulaciones->count();
            $deletedFiles = [];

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
        ?Convocatoria $convocatoria = null,
    ): array {
        $classification = $request->validate([
            'tipo_concurso' => ['required', Rule::in(['Abierta', 'Cerrada'])],
            'tipo_personal' => ['required', Rule::in(['Docente', 'No docente'])],
        ]);
        $isNewConvocatoria = $convocatoria === null;
        $isAutomaticTeachingCreation = $isNewConvocatoria
            && $classification['tipo_personal'] === 'Docente'
            && $classification['tipo_concurso'] === 'Abierta'
            && array_key_exists(
                'horario_recepcion',
                (array) $request->input('detalles', []),
            );

        if ($isNewConvocatoria) {
            $this->preparePublicationDrivenCreation($request);
        }

        if ($isAutomaticTeachingCreation) {
            $this->prepareAutomaticTeachingCreation($request, $plazaAvailability);
        }

        $this->applyCatalogValues($request, $classification, $convocatoria, $plazaAvailability);
        $detailRules = $this->detailRules(
            $classification['tipo_personal'],
            $classification['tipo_concurso'],
            $plazaAvailability->unavailablePositionCodes($convocatoria),
            $plazaAvailability->unavailableBudgetKeys($classification['tipo_personal'], $convocatoria),
        );
        if ($isAutomaticTeachingCreation) {
            $detailRules['horario_recepcion'] = ['required', 'string', 'max:150'];
        }
        $allowedDetails = array_unique(array_map(
            static fn (string $attribute): string => explode('.', $attribute)[0],
            array_keys($detailRules),
        ));
        if (is_string($request->input('numero_convocatoria'))) {
            $request->merge([
                'numero_convocatoria' => mb_strtoupper(trim($request->input('numero_convocatoria'))),
            ]);
        }
        $numberUniqueRule = Rule::unique('convocatorias', 'numero_convocatoria')
            ->where('tipo_concurso', $classification['tipo_concurso']);
        if ($convocatoria !== null) {
            $numberUniqueRule->ignore($convocatoria->id);
        }

        $data = $request->validate(
            [
                ...($convocatoria === null ? [] : [
                    'titulo' => ['required', 'string', 'max:255'],
                ]),
                'numero_convocatoria' => ['required', 'string', 'max:50', $numberUniqueRule],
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
                'numero_convocatoria.required' => 'El número de convocatoria es obligatorio.',
                'numero_convocatoria.unique' => 'El número ya está registrado para otra convocatoria del mismo tipo.',
                'detalles.plazas_seleccionadas.max' => 'Cada convocatoria corresponde a un solo perfil de puesto y sus condiciones. Crea una convocatoria distinta para cada perfil o condición diferente.',
                'detalles.plazas_seleccionadas.*.not_in' => 'La plaza identificada por la clave presupuestal (:input) ya está asignada o está ocupada.',
                'detalles.clave_presupuestal.not_in' => 'La clave presupuestal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
            ],
        );
        $details = $data['detalles'];
        $details['numero_convocatoria'] = $data['numero_convocatoria'];
        $details['lugar_emision'] = trim($data['lugar']);
        $details['localidad_instituto'] = 'Matamoros, Tamaulipas';
        $details['instituto'] = trim($data['lugar']);
        $details['fecha_emision'] = $data['fecha_publicacion']
            ?? $details['fecha_emision']
            ?? $convocatoria?->fecha_publicacion?->toDateString()
            ?? today()->toDateString();
        if ($convocatoria === null) {
            $data['titulo'] = $this->generatedConvocatoriaTitle($details);
        }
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
        $minimumBusinessDayClosingDate = $fechaInicio->copy()->addWeekdays(10);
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

    /**
     * @param  array<string, mixed>  $details
     */
    private function generatedConvocatoriaTitle(array $details): string
    {
        $parts = array_filter([
            trim((string) ($details['clave_presupuestal'] ?? '')),
            trim((string) ($details['descripcion_plaza'] ?? '')),
        ], static fn (string $value): bool => $value !== '');

        return mb_substr(implode(' - ', $parts), 0, 255);
    }

    private function preparePublicationDrivenCreation(Request $request): void
    {
        $input = $request->validate([
            'lugar' => ['required', 'string', 'max:255'],
            'fecha_publicacion' => ['required', 'date'],
        ]);
        $publicationDate = Carbon::parse($input['fecha_publicacion'])->startOfDay();
        $closingDate = $publicationDate->copy()->addWeekdays(10);
        $reviewDeadline = $publicationDate->copy()->addDays(60);
        $details = (array) $request->input('detalles', []);

        $request->merge([
            'fecha_inicio' => $publicationDate->toDateString(),
            'fecha_fin' => $closingDate->toDateString(),
            'fecha_publicacion' => $publicationDate->toDateString(),
            'detalles' => array_replace($details, [
                'lugar_recepcion' => 'TecNM de Matamoros',
                'fecha_recepcion_inicio' => $publicationDate->toDateString(),
                'fecha_recepcion_fin' => $closingDate->toDateString(),
                'periodo_vigencia' => $publicationDate->format('d/m/Y').' al '.$closingDate->format('d/m/Y'),
                'fecha_fin_vigencia' => $reviewDeadline->toDateString(),
                'fecha_limite_dictamenes' => $reviewDeadline->toDateString(),
            ]),
        ]);
    }

    private function prepareAutomaticTeachingCreation(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
    ): void {
        $input = $request->validate([
            'detalles.clave_presupuestal' => ['required', 'string', 'max:100'],
        ]);
        $budgetKey = mb_strtoupper(trim($input['detalles']['clave_presupuestal']));
        $positionCode = $plazaAvailability->positionCodeFromBudgetKey($budgetKey);

        if ($positionCode === null) {
            throw ValidationException::withMessages([
                'detalles.clave_presupuestal' => 'La clave presupuestal debe identificar una plaza docente válida del catálogo.',
            ]);
        }

        if (in_array($positionCode, $plazaAvailability->unavailablePositionCodes(), true)) {
            throw ValidationException::withMessages([
                'detalles.clave_presupuestal' => 'La plaza ya está ocupada o asignada a otra convocatoria activa.',
            ]);
        }

        $plaza = CatalogoPlaza::query()
            ->where('tipo_personal', CatalogoPlaza::PERSONNEL_TEACHING)
            ->where('clave_presupuestal', $budgetKey)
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
    ): array {
        $catalogFieldRules = [
            'clave_presupuestal' => ['nullable', 'string', 'max:100'],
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
            'lugar_recepcion' => ['nullable', 'string', 'max:255'],
            'fecha_recepcion_inicio' => ['nullable', 'date'],
            'fecha_recepcion_fin' => ['nullable', 'date'],
            'horario_recepcion' => ['nullable', 'string', 'max:150'],
            'periodo_vigencia' => ['nullable', 'string', 'max:255'],
            'fecha_limite_dictamenes' => ['nullable', 'date'],
            'fecha_fin_vigencia' => ['nullable', 'date'],
            'salario' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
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
                'fecha_fin_vigencia' => ['required', 'date'],
                'fecha_limite_dictamenes' => ['required', 'date'],
            ],
            ['No docente', 'Abierta'] => [
                ...$catalogFieldRules,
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
            ],
            ['No docente', 'Cerrada'] => [
                ...$catalogFieldRules,
                'clave_presupuestal' => ['required', 'string', 'max:100', Rule::notIn($reservedBudgetKeys)],
                'descripcion_plaza' => ['required', 'string', 'max:500'],
                'grupo_puesto' => ['required', 'string', 'max:150'],
                'categoria_vacante' => ['required', 'string', 'max:150'],
                'salario' => ['required', 'numeric', 'min:0', 'max:9999999999'],
                'horas' => ['required', 'string', 'max:50'],
                'fecha_fin_vigencia' => ['required', 'date'],
                'fecha_limite_dictamenes' => ['required', 'date'],
                'factor_aptitud' => ['nullable', 'string', 'max:5000'],
                'factor_conocimientos' => ['nullable', 'string', 'max:5000'],
                'factor_disciplina' => ['nullable', 'string', 'max:5000'],
                'factor_puntualidad' => ['nullable', 'string', 'max:5000'],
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

        $budgetKey = $details['clave_presupuestal'] ?? null;

        if (! is_string($budgetKey) || trim($budgetKey) === '') {
            return;
        }

        $key = mb_strtoupper(trim($budgetKey));
        $personnelType = $classification['tipo_personal'];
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

        $plaza = CatalogoPlaza::query()
            ->where('tipo_personal', $personnelType)
            ->where('clave_presupuestal', $key)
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

        $categoryField = match ([$classification['tipo_personal'], $classification['tipo_concurso']]) {
            ['Docente', 'Cerrada'] => 'categoria_aspirada',
            ['No docente', 'Cerrada'] => 'categoria_vacante',
            default => 'categoria_nivel',
        };
        $catalogValues = [
            'clave_presupuestal' => $plaza->clave_presupuestal,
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
        ];
        $catalogValues = array_filter(
            $catalogValues,
            static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [],
        );

        if ($classification['tipo_personal'] === 'No docente' && $classification['tipo_concurso'] === 'Abierta') {
            $workSchedule = implode(' · ', array_filter([
                $plaza->horas_plaza ? $plaza->horas_plaza.' horas' : null,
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
            ->value('sueldo_mensual');

        if ($salary !== null) {
            $catalogValues['salario'] = $salary;
        }

        $isAutomaticTeachingCreation = $convocatoria === null
            && $classification['tipo_personal'] === 'Docente'
            && $classification['tipo_concurso'] === 'Abierta'
            && array_key_exists('horario_recepcion', $details);
        $allowsCatalogOverrides = $isAutomaticTeachingCreation || $classification['tipo_concurso'] === 'Cerrada';
        if ($allowsCatalogOverrides) {
            $catalogDetails = $catalogValues;

            foreach ($details as $field => $value) {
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
