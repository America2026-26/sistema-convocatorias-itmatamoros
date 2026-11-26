@php
    $details = $convocatoria->detalles_especificos ?? [];
    $compact = $compact ?? false;
    $printLike = $printLike ?? false;

    $categoryLabel = match ([$convocatoria->tipo_personal, $convocatoria->tipo_concurso]) {
        ['Docente', 'Cerrada'] => 'Categoría aspirada',
        ['No docente', 'Cerrada'] => 'Categoría de la vacante',
        default => 'Categoría o nivel',
    };

    $categoryValue = match ([$convocatoria->tipo_personal, $convocatoria->tipo_concurso]) {
        ['Docente', 'Cerrada'] => $details['categoria_aspirada'] ?? $convocatoria->categoria_nivel,
        ['No docente', 'Cerrada'] => $details['categoria_vacante'] ?? $convocatoria->categoria_nivel,
        default => $convocatoria->categoria_nivel,
    };

    $positionFields = [
        $categoryLabel => $categoryValue,
        'Plazas disponibles' => $convocatoria->plaza_disponible,
        'Jornada y horario' => $convocatoria->jornada_horario,
        'Salario mensual' => $convocatoria->salario !== null
            ? '$'.number_format((float) $convocatoria->salario, 2).' MXN'
            : 'No especificado',
    ];

    $processFields = [
        'Inicio de convocatoria o registro' => $convocatoria->fecha_inicio->format('d/m/Y'),
        'Cierre de convocatoria o registro' => $convocatoria->fecha_fin->format('d/m/Y'),
    ];
    $fields = [...$positionFields, ...$processFields];
    $publicationFields = [];

    $occupiedKeys = array_map(
        'strval',
        (array) ($plazasOcupadas ?? $convocatoria->occupiedTeachingPositions()),
    );

    $greenPositions = [];
    $disabledOccupiedPositions = [];

    if ($convocatoria->tipo_personal === 'Docente') {
        $selectedPositions = (array) ($details['plazas_seleccionadas'] ?? []);

        foreach ($selectedPositions as $selectedPosition) {
            if (!is_string($selectedPosition) || !isset(\App\Models\Convocatoria::TEACHING_POSITIONS[$selectedPosition])) {
                continue;
            }

            $label = $selectedPosition.' — '.\App\Models\Convocatoria::TEACHING_POSITIONS[$selectedPosition];

            if (in_array($selectedPosition, $occupiedKeys, true)) {
                $disabledOccupiedPositions[] = $label;
            } else {
                $greenPositions[] = $label;
            }
        }

        foreach ($occupiedKeys as $occupiedKey) {
            if (isset(\App\Models\Convocatoria::TEACHING_POSITIONS[$occupiedKey])) {
                $label = $occupiedKey.' — '.\App\Models\Convocatoria::TEACHING_POSITIONS[$occupiedKey];
                if (!in_array($label, $disabledOccupiedPositions, true) && !in_array($label, $greenPositions, true)) {
                    $disabledOccupiedPositions[] = $label;
                }
            }
        }
    }

    if (!$compact) {
        if ($convocatoria->tipo_personal === 'Docente') {
            $publicationFields = [
                'Número de convocatoria' => $details['numero_convocatoria'] ?? null,
                'Lugar de emisión' => $details['lugar_emision'] ?? null,
                'Fecha de emisión' => isset($details['fecha_emision'])
                    ? \Carbon\Carbon::parse($details['fecha_emision'])->format('d/m/Y')
                    : null,
                'Instituto Tecnológico o centro' => $details['instituto'] ?? null,
            ];
        }

        $variantFields = match ([$convocatoria->tipo_personal, $convocatoria->tipo_concurso]) {
            ['Docente', 'Abierta'] => [
                'Área de conocimiento' => $details['area_conocimiento'] ?? null,
                'Disciplina del área de conocimiento' => $details['area_materia'] ?? null,
                'Asignaturas' => $details['asignaturas'] ?? [],
                'Días de trabajo' => $details['jornada_dias'] ?? null,
                'Horario de labores' => $details['horario_laboral'] ?? null,
                'Adscripción' => $details['adscripcion'] ?? null,
                'Departamento de adscripción' => $details['departamento_adscripcion'] ?? null,
                'Perfil académico requerido' => $details['perfil_academico'] ?? null,
                'Requisitos reglamentarios' => $details['requisitos_reglamentarios'] ?? null,
                'Fecha de evaluación' => isset($details['fecha_evaluacion'])
                    ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y')
                    : null,
                'Hora de evaluación' => $details['hora_evaluacion'] ?? null,
                'Lugar de evaluación' => $details['lugar_evaluacion'] ?? null,
                'Pruebas de evaluación' => $details['pruebas_evaluacion'] ?? [],
                'Documentación obligatoria adicional' => $details['documentacion_obligatoria'] ?? null,
            ],
            ['Docente', 'Cerrada'] => [
                'Procesos disponibles' => array_map(
                    static fn (string $process): string => \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process],
                    $convocatoria->availableClosedProcesses(),
                ),
                'Categoría actual' => $details['categoria_actual'] ?? null,
                'Fecha de evaluación' => isset($details['fecha_evaluacion'])
                    ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y')
                    : null,
                'Hora de evaluación' => $details['hora_evaluacion'] ?? null,
                'Lugar de evaluación' => $details['lugar_evaluacion'] ?? null,
                'Clave presupuestal' => $details['clave_presupuestal'] ?? null,
                'Descripción de la plaza' => $details['descripcion_plaza'] ?? null,
                'Horas de la plaza' => isset($details['horas']) ? $details['horas'].' horas' : null,
                'Antigüedad mínima' => isset($details['antiguedad_minima_meses'])
                    ? $details['antiguedad_minima_meses'].' meses'
                    : null,
                'Constancias de mérito' => $details['constancias_merito'] ?? null,
                'Comisión dictaminadora' => $details['comision_dictaminadora'] ?? null,
            ],
            ['No docente', 'Abierta'] => [
                'Grupo del puesto' => $details['grupo_puesto'] ?? null,
                'Adscripción' => $details['adscripcion'] ?? null,
                'Escolaridad mínima' => $details['escolaridad_minima'] ?? null,
                'Competencias requeridas' => $details['competencias'] ?? null,
                'Requisitos institucionales de ingreso' => $details['requisitos_ingreso'] ?? null,
            ],
            ['No docente', 'Cerrada'] => [
                'Grupo del puesto' => $details['grupo_puesto'] ?? null,
                'Fecha de aplicación de factores' => isset($details['fecha_aplicacion_factores'])
                    ? \Carbon\Carbon::parse($details['fecha_aplicacion_factores'])->format('d/m/Y')
                    : null,
                'Antigüedad mínima' => isset($details['antiguedad_minima_meses'])
                    ? $details['antiguedad_minima_meses'].' meses'
                    : null,
                'Factor de aptitud' => $details['factor_aptitud'] ?? null,
                'Factor de conocimientos' => $details['factor_conocimientos'] ?? null,
                'Factor de disciplina' => $details['factor_disciplina'] ?? null,
                'Factor de puntualidad' => $details['factor_puntualidad'] ?? null,
            ],
        };

        $sections = [
            [
                'title' => 'Condiciones principales',
                'description' => 'Perfil, disponibilidad, jornada y remuneración.',
                'type' => 'summary',
                'fields' => $positionFields,
            ],
            [
                'title' => 'Vigencia de la convocatoria',
                'description' => 'Periodo establecido para participar en el proceso.',
                'type' => 'dates',
                'fields' => $processFields,
            ],
            [
                'title' => 'Perfil y evaluación',
                'description' => 'Requisitos y condiciones específicas de esta convocatoria.',
                'type' => 'details',
                'fields' => $variantFields,
            ],
        ];

        if ($publicationFields !== [] && ! $printLike) {
            $sections[] = [
                'title' => 'Datos de publicación',
                'description' => 'Referencia y datos de emisión de las bases.',
                'type' => 'publication',
                'fields' => $publicationFields,
            ];
        }

        if ($printLike) {
            $sections = array_values(array_filter(
                $sections,
                static fn (array $section): bool => $section['type'] !== 'dates',
            ));
        }
    }

    $documentRequirements = $convocatoria->applicantDocumentRequirements();
@endphp

<div class="{{ $compact ? 'space-y-3' : 'space-y-6' }}">
    @if ($compact)
        <section class="rounded-lg bg-rose-50 p-4 text-sm">
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($fields as $label => $value)
                    <div>
                        <dt class="text-xs font-semibold text-gray-500">{{ $label }}</dt>
                        <dd class="mt-1 whitespace-pre-line text-gray-900">
                            @if (is_array($value))
                                @if ($value !== [])
                                    <ul class="list-inside list-disc space-y-1">
                                        @foreach ($value as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    No especificado
                                @endif
                            @else
                                {{ filled($value) ? $value : 'No especificado' }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>

            @if ($convocatoria->tipo_personal === 'Docente' && ($greenPositions !== [] || $disabledOccupiedPositions !== []))
                <div class="mt-4 border-t border-rose-200/70 pt-3">
                    <p class="text-xs font-semibold text-gray-600">Plazas de la convocatoria</p>

                    @if ($greenPositions !== [])
                        <ul class="mt-2 space-y-1.5">
                            @foreach ($greenPositions as $position)
                                <li class="flex items-center justify-between rounded border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-900">
                                    <span>{{ $position }}</span>
                                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">Disponible</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($disabledOccupiedPositions !== [])
                        <ul class="mt-2 space-y-1.5">
                            @foreach ($disabledOccupiedPositions as $occupiedPosition)
                                <li aria-disabled="true" class="flex cursor-not-allowed items-center justify-between rounded border border-gray-200 bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-400 opacity-70">
                                    <span>{{ $occupiedPosition }}</span>
                                    <span class="rounded bg-gray-200 px-2 py-0.5 text-[11px] font-semibold text-gray-500">Ocupada</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </section>
    @else
        <section aria-labelledby="convocatoria-details-heading">
            <h2 id="convocatoria-details-heading" class="sr-only">Información de la convocatoria</h2>
            <div class="space-y-5">
                @foreach ($sections as $section)
                    <section class="min-w-0 overflow-hidden border border-slate-300">
                        <header class="bg-rose-900 px-4 py-2.5 text-white">
                            <h3 class="text-sm font-bold uppercase tracking-wide sm:text-base">
                                {{ $section['type'] === 'summary' ? 'Plaza convocada' : $section['title'] }}
                            </h3>
                        </header>

                        <dl class="grid grid-cols-1 sm:grid-cols-2">
                            @foreach ($section['fields'] as $label => $value)
                                <div class="grid min-w-0 grid-cols-1 gap-1 border-b border-slate-200 px-4 py-3 last:border-b-0 sm:grid-cols-[minmax(8rem,0.38fr)_minmax(0,1fr)] sm:gap-3 sm:even:bg-slate-50">
                                    <dt class="break-words text-xs font-bold text-slate-700 sm:text-sm">{{ $label }}</dt>
                                    <dd class="min-w-0 whitespace-pre-line break-words text-sm leading-6 text-slate-800">
                                        @if (is_array($value))
                                            @if ($value !== [])
                                                <ul class="list-inside list-disc space-y-1">
                                                    @foreach ($value as $item)
                                                        <li>{{ $item }}</li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                No especificado
                                            @endif
                                        @else
                                            {{ filled($value) ? $value : 'No especificado' }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>

                        @if ($loop->first && $convocatoria->tipo_personal === 'Docente' && ($greenPositions !== [] || $disabledOccupiedPositions !== []))
                            <section class="border-t border-slate-300 p-4" aria-labelledby="convocatoria-positions-heading">
                                <h4 id="convocatoria-positions-heading" class="text-sm font-bold text-slate-800">Plazas de la convocatoria</h4>

                                @if ($greenPositions !== [])
                                    <ul class="mt-3 grid grid-cols-1 gap-2 md:grid-cols-2">
                                        @foreach ($greenPositions as $position)
                                            <li class="flex min-w-0 items-center justify-between gap-2 border border-emerald-200 bg-emerald-50 px-3 py-3 text-sm font-medium text-emerald-950">
                                                <span class="min-w-0 break-words">{{ $position }}</span>
                                                <span class="shrink-0 bg-emerald-100 px-2.5 py-1 text-[11px] font-semibold text-emerald-800">Disponible</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                @if ($disabledOccupiedPositions !== [])
                                    <ul class="mt-3 grid grid-cols-1 gap-2 md:grid-cols-2">
                                        @foreach ($disabledOccupiedPositions as $occupiedPosition)
                                            <li aria-disabled="true" class="flex min-w-0 cursor-not-allowed items-center justify-between gap-2 border border-slate-200 bg-slate-100 px-3 py-3 text-sm font-medium text-slate-500">
                                                <span class="min-w-0 break-words">{{ $occupiedPosition }}</span>
                                                <span class="shrink-0 bg-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-600">Ocupada</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </section>
                        @endif
                    </section>
                @endforeach
            </div>
        </section>
    @endif

    @if (!$compact)
        <div class="space-y-5">
            <section class="overflow-hidden border border-slate-300">
                <h3 class="bg-rose-900 px-4 py-2.5 text-sm font-bold uppercase tracking-wide text-white sm:text-base">
                    Requisitos e información adicional
                </h3>
                <p class="min-h-20 whitespace-pre-line px-4 py-4 text-sm leading-7 text-slate-700">
                    {{ $convocatoria->requisitos_especificos ?: 'Consulta las bases con el área correspondiente.' }}
                </p>
            </section>

            <section class="overflow-hidden border border-slate-300">
                <h3 class="bg-rose-900 px-4 py-2.5 text-sm font-bold uppercase tracking-wide text-white sm:text-base">
                    Documentación para postular
                </h3>
                <ul class="divide-y divide-slate-200 px-4">
                    @foreach ($documentRequirements as $document)
                        <li class="py-3">
                            <p class="text-sm font-bold text-slate-800">{{ $document['label'] }}</p>
                            <p class="mt-1 text-sm leading-6 text-slate-600">{{ $document['description'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    @else
        <section>
            <h3 class="font-bold text-gray-900">Requisitos e información adicional</h3>
            <p class="mt-2 whitespace-pre-line text-sm leading-6 text-gray-700">
                {{ $convocatoria->requisitos_especificos ?: 'Consulta las bases con el área correspondiente.' }}
            </p>
        </section>

        <section>
            <h3 class="font-bold text-gray-900">Documentos solicitados para postular</h3>
            <ul class="mt-2 space-y-2">
                @foreach ($documentRequirements as $document)
                    <li class="rounded-lg border border-gray-100 p-3">
                        <p class="text-sm font-semibold text-gray-900">{{ $document['label'] }}</p>
                        <p class="mt-1 text-sm text-gray-600">{{ $document['description'] }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>