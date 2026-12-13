@php
    $details = $convocatoria?->detalles_especificos ?? [];
    $isEditing = $convocatoria !== null;
    $tipoPersonal = $isEditing
        ? $convocatoria->tipo_personal
        : old('tipo_personal', $tipoPersonal);
    $tipoConcurso = old('tipo_concurso', $tipoConcurso);
    $controlClasses = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-rose-900';
    $isEdit = isset($convocatoria) && $convocatoria?->exists;
    $numberValue = old(
        'numero_convocatoria',
        $convocatoria?->numero_convocatoria ?? $details['numero_convocatoria'] ?? $numeroConvocatoriaSugerido ?? '',
    );
    $numberSuggestionValue = old(
        'numero_convocatoria_sugerido',
        $isEditing ? '' : ($numeroConvocatoriaSugerido ?? ''),
    );
    $defaultPlace = $isEditing
        ? ($details['lugar_emision'] ?? 'Instituto Tecnológico de Matamoros')
        : 'Heroica Matamoros, Tamaulipas';
    $placeValue = old('lugar', $defaultPlace);
    $defaultStart = $convocatoria?->fecha_inicio?->format('Y-m-d') ?? now()->format('Y-m-d');
    $defaultEnd = old('fecha_fin', $convocatoria?->fecha_fin?->format('Y-m-d') ?? '');
    $publicationDate = $convocatoria?->fecha_publicacion?->format('Y-m-d') ?? now()->format('Y-m-d');
    $publicationValidityDays = \App\Models\Convocatoria::PUBLICATION_VALIDITY_DAYS;
    $globalDeadline = $convocatoria?->reviewerDeadline()
        ?? $automaticReviewDeadline;
    $isAutomaticTeachingCreation = ! $isEditing
        && $tipoPersonal === 'Docente'
        && $tipoConcurso === 'Abierta';
    $automaticClosingDate = old('fecha_fin', $automaticClosingDate);
    $nonTeachingScheduleBaseDate = \Carbon\Carbon::parse(old('fecha_fin', $automaticClosingDate))
        ->startOfDay();
    $nonTeachingScheduleDateFields = [
        'dia_desierto' => ['Fecha para declarar desierto el concurso', 1],
        'fecha_inicio_dit' => ['Inicio de evaluación de expedientes', 1],
        'fecha_fin_dit' => ['Fin de evaluación de expedientes', 31],
        'fecha_resultados_pre' => ['Publicación de resultados preliminares', 32],
        'fecha_inconformidad' => ['Fecha de recepción de inconformidades', 32],
        'fecha_dictamen_def' => ['Publicación de resultados definitivos', 49],
    ];
    $isEditableAutomaticClosingDate = ! $isEditing && $tipoPersonal === 'No docente';
    $initialReceptionStart = old(
        'fecha_inicio',
        $isEditing ? $defaultStart : old('fecha_publicacion', $publicationDate),
    );
    $initialReceptionEnd = old('fecha_fin', $isEditing ? $defaultEnd : $automaticClosingDate);
    $initialFinalizationDate = $isEditing ? $globalDeadline : $automaticReviewDeadline;
@endphp

<form action="{{ $action }}" method="POST" data-convocatoria-form
    data-plaza-lookup-url="{{ route('admin.catalogos-excel.plazas.lookup', ['clave' => '__clave__']) }}"
    data-plaza-suggestions-url="{{ route('admin.catalogos-excel.plazas.suggestions') }}"
    data-diagonal-lookup-url="{{ route('admin.catalogos-excel.plazas.diagonal.lookup', ['diagonal' => '__diagonal__']) }}"
    data-diagonal-suggestions-url="{{ route('admin.catalogos-excel.plazas.diagonal.suggestions') }}"
    data-number-suggestion-url="{{ route('admin.convocatorias.number-suggestion') }}"
    data-number-initial-suggestion="{{ $convocatoria?->numero_convocatoria ?? $numberSuggestionValue }}"
    data-publication-date="{{ $publicationDate }}"
    data-publication-validity-days="{{ $publicationValidityDays }}"
    data-non-working-dates="{{ json_encode($nonWorkingDates) }}"
    @if (! $isEdit) data-auto-close-end @endif
    @if (! $isEditing) data-publication-driven-creation @endif
    @if ($isEdit) data-editing-convocatoria @endif
    @if ($isEditableAutomaticClosingDate) data-editable-auto-close-end @endif
    @if ($isEdit) data-preserve-catalog-values @endif
    @if ($isAutomaticTeachingCreation) data-automatic-teaching-creation @endif
    class="space-y-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <h2 class="border-b border-gray-100 pb-2 text-sm font-bold text-gray-900">Datos principales</h2>

    @if ($isEditing)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="tipo_personal" class="mb-1 block text-sm font-semibold text-gray-700">Tipo de personal</label>
                <select id="tipo_personal" disabled class="{{ $controlClasses }} cursor-not-allowed bg-gray-100 text-gray-600">
                    <option value="{{ $tipoPersonal }}" selected>{{ $tipoPersonal }}</option>
                </select>
                <input type="hidden" name="tipo_personal" value="{{ $tipoPersonal }}">
                <p class="mt-1 text-xs text-gray-500">El tipo de personal no puede cambiarse después de crear la convocatoria.</p>
            </div>
            <div>
                <label for="tipo_concurso" class="mb-1 block text-sm font-semibold text-gray-700">Tipo de convocatoria</label>
                <select id="tipo_concurso" name="tipo_concurso" data-convocatoria-type required class="{{ $controlClasses }}">
                    @foreach (['Abierta', 'Cerrada'] as $type)
                        <option value="{{ $type }}" @selected($tipoConcurso === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    @else
        <input type="hidden" name="tipo_personal" value="{{ $tipoPersonal }}">
        <input type="hidden" name="tipo_concurso" value="{{ $tipoConcurso }}">
    @endif

    @if ($isEdit)
        <div>
            <label for="titulo" class="mb-1 block text-sm font-semibold text-gray-700">Título</label>
            <input id="titulo" name="titulo" value="{{ old('titulo', $convocatoria?->titulo ?? '') }}" required maxlength="255"
                class="{{ $controlClasses }}">
        </div>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="numero_convocatoria" class="mb-1 block text-sm font-semibold text-gray-700">Número de convocatoria</label>
            <input id="numero_convocatoria" name="numero_convocatoria" value="{{ $numberValue }}"
                placeholder="Ejemplo: CAD001/2026" maxlength="50" autocomplete="off"
                class="{{ $controlClasses }}">
                    <input type="hidden" name="numero_convocatoria_sugerido"
                        value="{{ $numberSuggestionValue }}" data-number-suggestion-value>
            <p class="mt-1 text-xs leading-5 text-gray-600">Se sugiere automáticamente y puedes editarlo. Conserva el prefijo y año indicados; el número debe ser único.</p>
            <p data-number-suggestion-status role="status" hidden class="mt-1 text-xs text-red-700" aria-live="polite"></p>
        </div>
        <div>
            <label for="lugar" class="mb-1 block text-sm font-semibold text-gray-700">Lugar</label>
            <input id="lugar" name="lugar" value="{{ $placeValue }}" required maxlength="255"
                class="{{ $controlClasses }}">
        </div>
        @if (! $isEditing)
            <div>
                <label for="fecha_publicacion" class="mb-1 block text-sm font-semibold text-gray-700">Fecha de publicación</label>
                <input id="fecha_publicacion" type="date" name="fecha_publicacion"
                    value="{{ old('fecha_publicacion', $publicationDate) }}" required
                    class="{{ $controlClasses }}">
                <input type="hidden" name="fecha_inicio"
                    value="{{ \Carbon\Carbon::parse(old('fecha_publicacion', $publicationDate))->format('Y-m-d') }}"
                    data-auto-publication-start>
                @if ($isEditableAutomaticClosingDate)
                    <div>
                        <label for="fecha_fin" class="mb-1 block text-sm font-semibold text-gray-700">Fecha de cierre</label>
                        <input id="fecha_fin" type="date" name="fecha_fin"
                            value="{{ $automaticClosingDate }}"
                            min="{{ $automaticClosingDate }}"
                            required data-auto-publication-end
                            class="{{ $controlClasses }}">
                        <p class="mt-1 text-xs leading-5 text-gray-600">Se calcula automáticamente a 10 días hábiles de la publicación, pero puedes modificarla.</p>
                    </div>
                @else
                    <input type="hidden" name="fecha_fin" value="{{ $automaticClosingDate }}" data-auto-publication-end>
                @endif
            </div>
        @endif
    </div>

    @if (! $isEditing)
        <p data-automatic-schedule class="rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm leading-6 text-sky-950">
            @if ($tipoPersonal === 'No docente')
                La fecha de cierre se calcula inicialmente a 10 días hábiles de la publicación y puede modificarse. El límite general de dictámenes y trámites será de 60 días naturales.
            @else
                La recepción de documentos quedará abierta durante 10 días hábiles a partir de la fecha de publicación. El límite general de dictámenes y trámites será de 60 días naturales.
            @endif
        </p>
    @endif
    @if ($isEditing)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="fecha_inicio" class="mb-1 block text-sm font-semibold text-gray-700">Inicio de convocatoria o registro</label>
                <input id="fecha_inicio" type="date" name="fecha_inicio"
                    value="{{ old('fecha_inicio', $defaultStart) }}" required
                    class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="fecha_fin" class="mb-1 block text-sm font-semibold text-gray-700">Cierre de convocatoria o registro</label>
                <input id="fecha_fin" type="date" name="fecha_fin"
                    value="{{ old('fecha_fin', $defaultEnd) }}"
                    min="{{ old('fecha_inicio', $defaultStart) }}"
                    class="{{ $controlClasses }}">
                <p data-convocatoria-closing-guidance class="mt-1 text-xs leading-5 text-gray-600">
                    @if ($tipoPersonal === 'Docente')
                        En convocatorias docentes, la fecha de cierre no puede ser posterior a 10 días hábiles desde el inicio.
                    @else
                        En convocatorias no docentes, la fecha de cierre debe ser al menos 10 días hábiles después del inicio.
                    @endif
                </p>
                <p data-global-deadline-label class="mt-1 text-xs leading-5 text-gray-600">
                    Límite general para todo el proceso: {{ $globalDeadline->format('d/m/Y') }}
                    (60 días naturales desde la publicación).
                </p>
                <p data-global-deadline-warning role="alert" hidden
                    class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900">
                    El cierre previsto rebasa el límite general; el cronograma corre riesgo de vencer antes de concluir.
                </p>
            </div>
        </div>
    @endif
    <div class="grid gap-3 sm:grid-cols-2">
        <p class="rounded-lg border border-gray-200 p-3 text-sm text-gray-700">
            <span class="font-semibold">Periodo de recepción:</span>
            <span data-automatic-closing-date>{{ \Carbon\Carbon::parse($initialReceptionStart)->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($initialReceptionEnd)->format('d/m/Y') }}</span>
        </p>
        <p class="rounded-lg border border-gray-200 p-3 text-sm text-gray-700">
            <span class="font-semibold">Fecha límite de dictámenes y trámites:</span>
            <span data-automatic-review-deadline>{{ $initialFinalizationDate->format('d/m/Y') }}</span>
        </p>
    </div>

    <section class="rounded-xl border border-sky-200 bg-sky-50 p-4" aria-labelledby="process-schedule-heading">
        <h2 id="process-schedule-heading" class="font-bold text-sky-950">Cronograma obligatorio del proceso</h2>
        <p class="mt-1 text-sm text-sky-900">
            Recepción, revisión y resultados deben finalizar dentro de los 60 días naturales desde la publicación.
        </p>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-lg bg-white p-3">
                <dt class="text-xs font-semibold text-gray-500">Recepción</dt>
                <dd class="mt-1 font-semibold text-gray-900" data-schedule-reception>
                    {{ $initialReceptionStart ? \Carbon\Carbon::parse($initialReceptionStart)->format('d/m/Y') : '' }}
                    al {{ \Carbon\Carbon::parse($initialReceptionEnd)->format('d/m/Y') }}
                </dd>
            </div>
            <div class="rounded-lg bg-white p-3">
                <dt class="text-xs font-semibold text-gray-500">Inicio de revisión</dt>
                <dd class="mt-1 font-semibold text-gray-900" data-schedule-review-start>
                    {{ \Carbon\Carbon::parse($initialReceptionEnd)->copy()->addDay()->isWeekend()
                        ? \Carbon\Carbon::parse($initialReceptionEnd)->copy()->addWeekday()->format('d/m/Y')
                        : \Carbon\Carbon::parse($initialReceptionEnd)->copy()->addDay()->format('d/m/Y') }}
                </dd>
            </div>
            <div class="rounded-lg bg-white p-3">
                <dt class="text-xs font-semibold text-gray-500">Dictamen preliminar</dt>
                <dd class="mt-1 font-semibold text-gray-900" data-schedule-preliminary>
                    Ventana de 15 a 30 días hábiles
                </dd>
            </div>
            <div class="rounded-lg bg-white p-3">
                <dt class="text-xs font-semibold text-gray-500">Inconformidad</dt>
                <dd class="mt-1 font-semibold text-gray-900" data-schedule-inconformity>10 días naturales después del preliminar</dd>
            </div>
            <div class="rounded-lg bg-white p-3 sm:col-span-2">
                <dt class="text-xs font-semibold text-gray-500">Fecha límite global</dt>
                <dd class="mt-1 font-bold text-gray-950" data-schedule-global>
                    {{ $initialFinalizationDate->format('d/m/Y') }}
                    <span class="font-normal text-gray-600">(60 días naturales desde la publicación)</span>
                </dd>
            </div>
        </dl>
    </section>

    <fieldset class="space-y-3 rounded-lg border border-gray-200 p-4">
        <legend class="px-2 text-base font-semibold text-gray-900">Horarios de recepción de documentos</legend>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach ([
                'hora_inicio_m' => ['Inicio matutino', '12:00'],
                'hora_fin_m' => ['Fin matutino', ! $isEditing && $tipoPersonal === 'No docente' ? '13:00' : '14:00'],
                'hora_inicio_v' => ['Inicio vespertino', ! $isEditing && $tipoPersonal === 'No docente' ? '17:00' : '16:00'],
                'hora_fin_v' => ['Fin vespertino', '19:00'],
            ] as $field => [$label, $defaultValue])
                <div>
                    <label for="detalles_{{ $field }}" class="mb-1 block text-sm font-semibold text-gray-700">{{ $label }}</label>
                    <input id="detalles_{{ $field }}" type="time" name="detalles[{{ $field }}]"
                        value="{{ old('detalles.'.$field, $details[$field] ?? $defaultValue) }}"
                        required class="{{ $controlClasses }}">
                </div>
            @endforeach
        </div>
    </fieldset>

    <div role="note" class="rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm leading-6 text-rose-950">
        <p class="font-semibold">La diagonal es la forma prioritaria de localizar una plaza; también puedes buscar por clave presupuestal.</p>
        <p class="mt-1">Al escribir se muestran sugerencias disponibles. Si borras o cambias la diagonal o la clave, también se limpiarán los datos asociados; vuelve a seleccionar la plaza para cargarlos desde Información Personal y el catálogo de salarios.</p>
    </div>
    <p data-plaza-lookup-message role="status" hidden class="text-sm text-emerald-700" aria-live="polite"></p>

    <fieldset data-convocatoria-details data-tipo-personal="Docente" data-tipo-concurso="Abierta"
        @if ($tipoPersonal !== 'Docente' || $tipoConcurso !== 'Abierta') disabled hidden @endif
        class="space-y-4 rounded-lg border border-gray-200 p-4">
        @if ($isAutomaticTeachingCreation)
            <legend class="px-2 text-base font-semibold text-gray-900">Datos de la plaza docente</legend>
            @include('admin.convocatorias._diagonal-selector', [
                'diagonalInputId' => 'detalles_diagonal_docente_abierta_automatic',
                'diagonalSuggestionsId' => 'diagonal-suggestions-docente-abierta-automatic',
            ])
            <div>
                <label for="detalles_clave_presupuestal_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Clave presupuestal</label>
                <div class="relative">
                    <input id="detalles_clave_presupuestal_abierta" name="detalles[clave_presupuestal]"
                        value="{{ old('detalles.clave_presupuestal', '') }}" required maxlength="100"
                        role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                        aria-controls="plaza-suggestions-docente-abierta-automatic" autocomplete="off"
                        data-plaza-catalog-key data-plaza-suggestions class="{{ $controlClasses }}">
                    <div id="plaza-suggestions-docente-abierta-automatic" data-plaza-suggestions-panel
                        role="listbox" aria-label="Sugerencias de plazas disponibles"
                        class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
                        hidden></div>
                </div>
                <p class="mt-1 text-xs text-gray-500">Selecciona una plaza disponible o escribe para filtrar las sugerencias.</p>
            </div>
            <div class="space-y-3 rounded-lg bg-gray-50 p-4" aria-live="polite">
                <h3 class="text-sm font-semibold text-gray-900">Información de la plaza (puedes modificarla)</h3>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    @foreach ([
                        'descripcion_plaza' => ['Descripción de la plaza', 'descripcion_plaza', 'text', 500],
                        'salario' => ['Salario mensual', 'salario', 'number', null],
                        'categoria' => ['Categoría y nivel', 'categoria_nivel', 'text', 150],
                        'horas' => ['Horas', 'horas', 'text', 50],
                        'ur' => ['UR', 'ur', 'text', 100],
                        'jornada' => ['Jornada', 'jornada', 'text', 50],
                        'area_conocimiento' => ['Área de conocimiento', 'area_conocimiento', 'text', 255],
                        'area_materia' => ['Disciplina del área de conocimiento', 'area_materia', 'text', 255],
                        'jornada_dias' => ['Jornada de trabajo', 'jornada_dias', 'text', 150],
                        'horario_laboral' => ['Horario de labores', 'horario_laboral', 'text', 150],
                        'periodo_contratacion' => ['Periodo de contratación', 'periodo_contratacion', 'text', 255],
                        'adscripcion' => ['Adscripción', 'adscripcion', 'text', 255],
                        'departamento_adscripcion' => ['Departamento de adscripción', 'departamento_adscripcion', 'text', 255],
                        'perfil_academico' => ['Perfil académico requerido', 'perfil_academico', 'textarea', 5000],
                        'requisitos_reglamentarios' => ['Requisitos reglamentarios', 'requisitos_reglamentarios', 'textarea', 5000],
                        'generales' => ['Generales', 'generales', 'textarea', 5000],
                    ] as $field => [$label, $detailField, $type, $maxLength])
                        <div>
                            <label for="automatic_{{ $field }}" class="mb-1 block font-medium text-gray-600">{{ $label }}</label>
                            @if ($type === 'textarea')
                                <textarea id="automatic_{{ $field }}" name="detalles[{{ $detailField }}]" rows="3"
                                    maxlength="{{ $maxLength }}" @if ($detailField !== 'generales') required @endif
                                    data-catalog-preview="{{ $field }}"
                                    class="{{ $controlClasses }}">{{ old('detalles.'.$detailField, $details[$detailField] ?? 'Por definir') }}</textarea>
                            @else
                                <input id="automatic_{{ $field }}" type="{{ $type }}" name="detalles[{{ $detailField }}]"
                                    value="{{ old('detalles.'.$detailField, $details[$detailField] ?? (in_array($field, ['ur', 'jornada'], true) || $type === 'number' ? '' : 'Por definir')) }}"
                                    @if ($maxLength) maxlength="{{ $maxLength }}" @endif
                                    @if ($type === 'number') min="0" step="0.01" @endif
                                    @if (! in_array($field, ['ur', 'jornada'], true)) required @endif
                                    data-catalog-preview="{{ $field }}" class="{{ $controlClasses }}">
                            @endif
                        </div>
                    @endforeach
                    <fieldset class="space-y-2">
                        <legend class="mb-1 font-medium text-gray-600">Asignaturas (máximo 3)</legend>
                        @foreach (range(0, 2) as $index)
                            <label for="automatic_asignatura_{{ $index }}" class="sr-only">Asignatura {{ $index + 1 }}</label>
                            <input id="automatic_asignatura_{{ $index }}" name="detalles[asignaturas][]"
                                value="{{ old('detalles.asignaturas.'.$index, $details['asignaturas'][$index] ?? ($index === 0 ? 'Por definir' : '')) }}"
                                maxlength="255" @if ($index === 0) required @endif data-plaza-assignment
                                placeholder="Asignatura {{ $index + 1 }}" class="{{ $controlClasses }}">
                        @endforeach
                    </fieldset>
                </dl>
                @include('admin.convocatorias._teaching-alternatives', ['fieldPrefix' => 'automatic'])
            </div>
        @else
            <legend class="px-2 text-base font-semibold text-gray-900">Bases para concurso docente abierto</legend>
        @include('admin.convocatorias._diagonal-selector', [
            'diagonalInputId' => 'detalles_diagonal_docente_abierta',
            'diagonalSuggestionsId' => 'diagonal-suggestions-docente-abierta',
        ])
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="detalles_categoria_nivel_docente_abierto" class="mb-1 block text-sm font-semibold text-gray-700">Categoría o nivel</label>
                <input id="detalles_categoria_nivel_docente_abierto" name="detalles[categoria_nivel]" value="{{ old('detalles.categoria_nivel', $details['categoria_nivel'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_clave_presupuestal_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Clave presupuestal de la plaza</label>
                <div class="relative">
                    <input id="detalles_clave_presupuestal_abierta" name="detalles[clave_presupuestal]" value="{{ old('detalles.clave_presupuestal', $details['clave_presupuestal'] ?? '') }}"
                        required maxlength="100" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                        aria-controls="plaza-suggestions-docente-abierta" autocomplete="off" data-plaza-catalog-key data-plaza-suggestions class="{{ $controlClasses }}">
                    <div id="plaza-suggestions-docente-abierta" data-plaza-suggestions-panel role="listbox"
                        aria-label="Sugerencias de plazas disponibles"
                        class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
                        hidden></div>
                </div>
                <p class="mt-1 text-xs text-gray-500">Al seleccionar una sugerencia, se cargarán los datos del catálogo general.</p>
            </div>
            <div>
                <label for="detalles_descripcion_plaza_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Descripción de la plaza</label>
                <input id="detalles_descripcion_plaza_abierta" name="detalles[descripcion_plaza]" value="{{ old('detalles.descripcion_plaza', $details['descripcion_plaza'] ?? '') }}" required maxlength="500" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_horas_docente_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Horas de la plaza</label>
                <input id="detalles_horas_docente_abierta" name="detalles[horas]" value="{{ old('detalles.horas', $details['horas'] ?? '') }}" required maxlength="50" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_ur_docente_abierta" class="mb-1 block text-sm font-semibold text-gray-700">UR</label>
                <input id="detalles_ur_docente_abierta" name="detalles[ur]"
                    value="{{ old('detalles.ur', $details['ur'] ?? '') }}" maxlength="100"
                    data-catalog-preview="ur" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_jornada_docente_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Jornada</label>
                <input id="detalles_jornada_docente_abierta" name="detalles[jornada]"
                    value="{{ old('detalles.jornada', $details['jornada'] ?? '') }}" maxlength="50"
                    data-catalog-preview="jornada" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_jornada_dias_docente" class="mb-1 block text-sm font-semibold text-gray-700">Días de trabajo</label>
                <input id="detalles_jornada_dias_docente" name="detalles[jornada_dias]" value="{{ old('detalles.jornada_dias', $details['jornada_dias'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_horario_laboral_docente" class="mb-1 block text-sm font-semibold text-gray-700">Horario de labores</label>
                <input id="detalles_horario_laboral_docente" name="detalles[horario_laboral]" value="{{ old('detalles.horario_laboral', $details['horario_laboral'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_salario_docente_abierto" class="mb-1 block text-sm font-semibold text-gray-700">Salario mensual (MXN)</label>
                <input id="detalles_salario_docente_abierto" type="number" name="detalles[salario]" value="{{ old('detalles.salario', $details['salario'] ?? '') }}" min="0" step="0.01" required class="{{ $controlClasses }}">
            </div>
        </div>
        <div>
            <label for="detalles_area_conocimiento" class="mb-1 block text-sm font-semibold text-gray-700">Área de conocimiento</label>
            <input id="detalles_area_conocimiento" name="detalles[area_conocimiento]"
                value="{{ old('detalles.area_conocimiento', $details['area_conocimiento'] ?? '') }}"
                required maxlength="255" class="{{ $controlClasses }}">
        </div>
        <div>
            <label for="detalles_area_materia" class="mb-1 block text-sm font-semibold text-gray-700">Disciplina del área de conocimiento</label>
            <input id="detalles_area_materia" name="detalles[area_materia]" value="{{ old('detalles.area_materia', $details['area_materia'] ?? '') }}" required maxlength="255" class="{{ $controlClasses }}">
        </div>
        <fieldset class="space-y-2">
            <legend class="mb-1 text-sm font-semibold text-gray-700">Asignaturas (máximo 3)</legend>
            @foreach (range(0, 2) as $index)
                <label for="detalles_asignatura_{{ $index }}" class="sr-only">Asignatura {{ $index + 1 }}</label>
                <input id="detalles_asignatura_{{ $index }}" name="detalles[asignaturas][]"
                    value="{{ old('detalles.asignaturas.'.$index, $details['asignaturas'][$index] ?? '') }}"
                    maxlength="255" @if ($index === 0) required @endif
                    placeholder="Asignatura {{ $index + 1 }}" class="{{ $controlClasses }}">
            @endforeach
        </fieldset>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="detalles_adscripcion_docente" class="mb-1 block text-sm font-semibold text-gray-700">Adscripción</label>
                <input id="detalles_adscripcion_docente" name="detalles[adscripcion]" value="{{ old('detalles.adscripcion', $details['adscripcion'] ?? '') }}" required maxlength="255" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_departamento_adscripcion" class="mb-1 block text-sm font-semibold text-gray-700">Departamento de adscripción</label>
                <input id="detalles_departamento_adscripcion" name="detalles[departamento_adscripcion]" value="{{ old('detalles.departamento_adscripcion', $details['departamento_adscripcion'] ?? '') }}" required maxlength="255" class="{{ $controlClasses }}">
            </div>
        </div>
        <div>
            <label for="detalles_perfil_academico" class="mb-1 block text-sm font-semibold text-gray-700">Perfil académico requerido</label>
            <textarea id="detalles_perfil_academico" name="detalles[perfil_academico]" rows="3" maxlength="5000" required class="{{ $controlClasses }}">{{ old('detalles.perfil_academico', $details['perfil_academico'] ?? '') }}</textarea>
        </div>
        <div>
            <label for="detalles_requisitos_reglamentarios" class="mb-1 block text-sm font-semibold text-gray-700">Requisitos reglamentarios aplicables</label>
            <textarea id="detalles_requisitos_reglamentarios" name="detalles[requisitos_reglamentarios]" rows="3" maxlength="5000" required class="{{ $controlClasses }}">{{ old('detalles.requisitos_reglamentarios', $details['requisitos_reglamentarios'] ?? '') }}</textarea>
        </div>
        <div>
            <label for="detalles_generales_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Generales</label>
            <textarea id="detalles_generales_abierta" name="detalles[generales]" rows="3" maxlength="5000"
                data-catalog-preview="generales" class="{{ $controlClasses }}">{{ old('detalles.generales', $details['generales'] ?? '') }}</textarea>
        </div>
        @include('admin.convocatorias._teaching-alternatives', ['fieldPrefix' => 'abierta'])
        <fieldset class="space-y-2">
            <legend class="mb-1 text-sm font-semibold text-gray-700">Pruebas de evaluación</legend>
            @foreach (\App\Models\Convocatoria::EVALUATION_TESTS as $evaluation)
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="detalles[pruebas_evaluacion][]" value="{{ $evaluation }}"
                        @checked(in_array($evaluation, (array) old('detalles.pruebas_evaluacion', $details['pruebas_evaluacion'] ?? \App\Models\Convocatoria::EVALUATION_TESTS), true))>
                    <span>{{ $evaluation }}</span>
                </label>
            @endforeach
        </fieldset>
        <div>
            <label for="detalles_documentacion_obligatoria" class="mb-1 block text-sm font-semibold text-gray-700">Documentación obligatoria</label>
            <textarea id="detalles_documentacion_obligatoria" name="detalles[documentacion_obligatoria]" rows="3" maxlength="5000" required class="{{ $controlClasses }}">{{ old('detalles.documentacion_obligatoria', $details['documentacion_obligatoria'] ?? '') }}</textarea>
        </div>
        <p class="text-sm text-gray-600">El plazo para recibir documentos no debe exceder 10 días hábiles, conforme al reglamento aplicable.</p>
        @endif
    </fieldset>

    <fieldset data-convocatoria-details data-tipo-personal="Docente" data-tipo-concurso="Cerrada"
        @if ($tipoPersonal !== 'Docente' || $tipoConcurso !== 'Cerrada') disabled hidden @endif
        class="space-y-4 rounded-lg border border-gray-200 p-4">
        <legend class="px-2 text-base font-semibold text-gray-900">Bases para concurso docente cerrado</legend>
        @include('admin.convocatorias._diagonal-selector', [
            'diagonalInputId' => 'detalles_diagonal_docente_cerrada',
            'diagonalSuggestionsId' => 'diagonal-suggestions-docente-cerrada',
        ])
        @if ($isEdit)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="detalles_fecha_fin_vigencia_docente" class="mb-1 block text-sm font-semibold text-gray-700">Fecha fin de vigencia</label>
                <input id="detalles_fecha_fin_vigencia_docente" type="date" name="detalles[fecha_fin_vigencia]"
                    value="{{ old('detalles.fecha_fin_vigencia', $details['fecha_fin_vigencia'] ?? $automaticReviewDeadline->format('Y-m-d')) }}"
                    required class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_fecha_limite_dictamenes_docente" class="mb-1 block text-sm font-semibold text-gray-700">Fecha límite de entrega de dictámenes definitivos</label>
                <input id="detalles_fecha_limite_dictamenes_docente" type="date" name="detalles[fecha_limite_dictamenes]"
                    value="{{ old('detalles.fecha_limite_dictamenes', $details['fecha_limite_dictamenes'] ?? $globalDeadline->format('Y-m-d')) }}"
                    required class="{{ $controlClasses }}">
            </div>
        </div>
        @endif
        <input type="hidden" name="detalles[categoria_aspirada]"
            value="{{ old('detalles.categoria_aspirada', $details['categoria_aspirada'] ?? $convocatoria?->categoria_nivel ?? '') }}">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="detalles_clave_presupuestal" class="mb-1 block text-sm font-semibold text-gray-700">Clave presupuestal</label>
                <div class="relative">
                    <input id="detalles_clave_presupuestal" name="detalles[clave_presupuestal]" value="{{ old('detalles.clave_presupuestal', $details['clave_presupuestal'] ?? '') }}"
                        required maxlength="100" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                        aria-controls="plaza-suggestions-docente-cerrada" autocomplete="off" data-plaza-catalog-key data-plaza-suggestions class="{{ $controlClasses }}">
                    <div id="plaza-suggestions-docente-cerrada" data-plaza-suggestions-panel role="listbox"
                        aria-label="Sugerencias de plazas disponibles"
                        class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
                        hidden></div>
                </div>
            </div>
            <div>
                <label for="detalles_descripcion_plaza" class="mb-1 block text-sm font-semibold text-gray-700">Descripción de la plaza</label>
                <input id="detalles_descripcion_plaza" name="detalles[descripcion_plaza]" value="{{ old('detalles.descripcion_plaza', $details['descripcion_plaza'] ?? '') }}" required maxlength="500" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_salario_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Salario mensual (MXN)</label>
                <input id="detalles_salario_docente_cerrada" type="number" name="detalles[salario]" value="{{ old('detalles.salario', $details['salario'] ?? '') }}" min="0" step="0.01" required class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_horas_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Horas de la plaza</label>
                <input id="detalles_horas_cerrada" name="detalles[horas]" value="{{ old('detalles.horas', $details['horas'] ?? '') }}" required maxlength="50" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_ur_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">UR</label>
                <input id="detalles_ur_docente_cerrada" name="detalles[ur]"
                    value="{{ old('detalles.ur', $details['ur'] ?? '') }}" maxlength="100"
                    data-catalog-preview="ur" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_jornada_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Jornada</label>
                <input id="detalles_jornada_docente_cerrada" name="detalles[jornada]"
                    value="{{ old('detalles.jornada', $details['jornada'] ?? '') }}" maxlength="50"
                    data-catalog-preview="jornada" class="{{ $controlClasses }}">
            </div>
        </div>
        @include('admin.convocatorias._teaching-alternatives', ['fieldPrefix' => 'cerrada'])
    </fieldset>

    <fieldset data-convocatoria-details data-tipo-personal="No docente" data-tipo-concurso="Abierta"
        @if ($tipoPersonal !== 'No docente' || $tipoConcurso !== 'Abierta') disabled hidden @endif
        class="space-y-4 rounded-lg border border-gray-200 p-4">
        <legend class="px-2 text-base font-semibold text-gray-900">Bases para concurso abierto de personal no docente</legend>
        @include('admin.convocatorias._diagonal-selector', [
            'diagonalInputId' => 'detalles_diagonal_no_docente_abierta',
            'diagonalSuggestionsId' => 'diagonal-suggestions-no-docente-abierta',
        ])
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="detalles_instituto_no_docente_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Instituto Tecnológico de:</label>
                <input id="detalles_instituto_no_docente_abierta" name="detalles[instituto]"
                    value="{{ old('detalles.instituto', $details['instituto'] ?? 'Matamoros') }}"
                    maxlength="255" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_clave_presupuestal_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Clave presupuestal</label>
                <div class="relative">
                    <input id="detalles_clave_presupuestal_no_docente" name="detalles[clave_presupuestal]"
                        value="{{ old('detalles.clave_presupuestal', $details['clave_presupuestal'] ?? '') }}"
                        maxlength="100" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                        aria-controls="plaza-suggestions-no-docente-abierta" autocomplete="off" data-plaza-catalog-key data-plaza-suggestions class="{{ $controlClasses }}">
                    <div id="plaza-suggestions-no-docente-abierta" data-plaza-suggestions-panel role="listbox"
                        aria-label="Sugerencias de plazas disponibles"
                        class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
                        hidden></div>
                </div>
            </div>
            <div>
                <label for="detalles_descripcion_plaza_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Descripción de la plaza</label>
                <input id="detalles_descripcion_plaza_no_docente" name="detalles[descripcion_plaza]"
                    value="{{ old('detalles.descripcion_plaza', $details['descripcion_plaza'] ?? '') }}"
                    required maxlength="500" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_grupo_puesto_abierto" class="mb-1 block text-sm font-semibold text-gray-700">Grupo del puesto</label>
                <input id="detalles_grupo_puesto_abierto" name="detalles[grupo_puesto]" value="{{ old('detalles.grupo_puesto', $details['grupo_puesto'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_categoria_nivel_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Categoría o nivel</label>
                <input id="detalles_categoria_nivel_no_docente" name="detalles[categoria_nivel]" value="{{ old('detalles.categoria_nivel', $details['categoria_nivel'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_ur_no_docente_abierta" class="mb-1 block text-sm font-semibold text-gray-700">UR</label>
                <input id="detalles_ur_no_docente_abierta" name="detalles[ur]"
                    value="{{ old('detalles.ur', $details['ur'] ?? '') }}" maxlength="100"
                    data-catalog-preview="ur" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_jornada_no_docente_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Jornada</label>
                <input id="detalles_jornada_no_docente_abierta" name="detalles[jornada]"
                    value="{{ old('detalles.jornada', $details['jornada'] ?? '') }}" maxlength="50"
                    data-catalog-preview="jornada" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_salario_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Salario mensual (MXN)</label>
                <input id="detalles_salario_no_docente" type="number" name="detalles[salario]" value="{{ old('detalles.salario', $details['salario'] ?? '') }}" min="0" step="0.01" required class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_despensa_mensual_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Despensa mensual (MXN)</label>
                <input id="detalles_despensa_mensual_no_docente" type="number" name="detalles[despensa_mensual]"
                    value="{{ old('detalles.despensa_mensual', $details['despensa_mensual'] ?? '') }}"
                    min="0" step="0.01" data-catalog-preview="despensa_mensual" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_jornada_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Jornada y horario</label>
                <input id="detalles_jornada_no_docente" name="detalles[jornada_horario]" value="{{ old('detalles.jornada_horario', $details['jornada_horario'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_adscripcion" class="mb-1 block text-sm font-semibold text-gray-700">Adscripción</label>
                <input id="detalles_adscripcion" name="detalles[adscripcion]" value="{{ old('detalles.adscripcion', $details['adscripcion'] ?? '') }}" required maxlength="255" class="{{ $controlClasses }}">
            </div>
        </div>
        @foreach ([
            'escolaridad_minima' => 'Escolaridad mínima',
            'competencias' => 'Competencias requeridas',
            'requisitos_ingreso' => 'Requisitos institucionales de ingreso',
        ] as $field => $label)
            <div>
                <label for="detalles_{{ $field }}" class="mb-1 block text-sm font-semibold text-gray-700">{{ $label }}</label>
                <textarea id="detalles_{{ $field }}" name="detalles[{{ $field }}]" rows="3" maxlength="5000" required class="{{ $controlClasses }}">{{ old('detalles.'.$field, $details[$field] ?? '') }}</textarea>
            </div>
        @endforeach
        <div>
            <label for="detalles_generales_no_docente_abierta" class="mb-1 block text-sm font-semibold text-gray-700">Generales</label>
            <textarea id="detalles_generales_no_docente_abierta" name="detalles[generales]" rows="3"
                maxlength="5000" data-catalog-preview="generales"
                class="{{ $controlClasses }}">{{ old('detalles.generales', $details['generales'] ?? '') }}</textarea>
        </div>
        @include('admin.convocatorias._teaching-alternatives', ['fieldPrefix' => 'no_docente_abierta'])
    </fieldset>

    <fieldset data-convocatoria-details data-tipo-personal="No docente" data-tipo-concurso="Cerrada"
        @if ($tipoPersonal !== 'No docente' || $tipoConcurso !== 'Cerrada') disabled hidden @endif
        class="space-y-4 rounded-lg border border-gray-200 p-4">
        <legend class="px-2 text-base font-semibold text-gray-900">Bases para concurso cerrado de personal no docente</legend>
        @include('admin.convocatorias._diagonal-selector', [
            'diagonalInputId' => 'detalles_diagonal_no_docente_cerrada',
            'diagonalSuggestionsId' => 'diagonal-suggestions-no-docente-cerrada',
        ])
        @if ($isEdit)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="detalles_fecha_fin_vigencia_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Fecha fin de vigencia</label>
                <input id="detalles_fecha_fin_vigencia_no_docente" type="date" name="detalles[fecha_fin_vigencia]"
                    value="{{ old('detalles.fecha_fin_vigencia', $details['fecha_fin_vigencia'] ?? $automaticReviewDeadline->format('Y-m-d')) }}"
                    required class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_fecha_limite_dictamenes_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Fecha límite de entrega de dictámenes definitivos</label>
                <input id="detalles_fecha_limite_dictamenes_no_docente" type="date" name="detalles[fecha_limite_dictamenes]"
                    value="{{ old('detalles.fecha_limite_dictamenes', $details['fecha_limite_dictamenes'] ?? $globalDeadline->format('Y-m-d')) }}"
                    required class="{{ $controlClasses }}">
            </div>
        </div>
        @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="detalles_instituto_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Instituto Tecnológico de:</label>
                <input id="detalles_instituto_no_docente_cerrada" name="detalles[instituto]"
                    value="{{ old('detalles.instituto', $details['instituto'] ?? 'Matamoros') }}"
                    maxlength="255" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_clave_presupuestal_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Clave presupuestal</label>
                <div class="relative">
                    <input id="detalles_clave_presupuestal_no_docente_cerrada" name="detalles[clave_presupuestal]"
                        value="{{ old('detalles.clave_presupuestal', $details['clave_presupuestal'] ?? '') }}"
                        maxlength="100" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                        aria-controls="plaza-suggestions-no-docente-cerrada" autocomplete="off" data-plaza-catalog-key data-plaza-suggestions class="{{ $controlClasses }}">
                    <div id="plaza-suggestions-no-docente-cerrada" data-plaza-suggestions-panel role="listbox"
                        aria-label="Sugerencias de plazas disponibles"
                        class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
                        hidden></div>
                </div>
            </div>
            <div>
                <label for="detalles_descripcion_plaza_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Descripción de la plaza</label>
                <input id="detalles_descripcion_plaza_no_docente_cerrada" name="detalles[descripcion_plaza]"
                    value="{{ old('detalles.descripcion_plaza', $details['descripcion_plaza'] ?? '') }}"
                    required maxlength="500" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_grupo_puesto_cerrado" class="mb-1 block text-sm font-semibold text-gray-700">Grupo del puesto</label>
                <input id="detalles_grupo_puesto_cerrado" name="detalles[grupo_puesto]" value="{{ old('detalles.grupo_puesto', $details['grupo_puesto'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_categoria_vacante" class="mb-1 block text-sm font-semibold text-gray-700">Categoría de la vacante</label>
                <input id="detalles_categoria_vacante" name="detalles[categoria_vacante]" value="{{ old('detalles.categoria_vacante', $details['categoria_vacante'] ?? '') }}" required maxlength="150" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_horas_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Horas de la plaza</label>
                <input id="detalles_horas_no_docente_cerrada" name="detalles[horas]"
                    value="{{ old('detalles.horas', $details['horas'] ?? '') }}"
                    required maxlength="50" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_ur_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">UR</label>
                <input id="detalles_ur_no_docente_cerrada" name="detalles[ur]"
                    value="{{ old('detalles.ur', $details['ur'] ?? '') }}" maxlength="100"
                    data-catalog-preview="ur" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_jornada_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Jornada</label>
                <input id="detalles_jornada_no_docente_cerrada" name="detalles[jornada]"
                    value="{{ old('detalles.jornada', $details['jornada'] ?? '') }}" maxlength="50"
                    data-catalog-preview="jornada" class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_salario_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Salario mensual (MXN)</label>
                <input id="detalles_salario_no_docente_cerrada" type="number" name="detalles[salario]"
                    value="{{ old('detalles.salario', $details['salario'] ?? '') }}"
                    min="0" step="0.01" required class="{{ $controlClasses }}">
            </div>
            <div>
                <label for="detalles_despensa_mensual_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Despensa mensual (MXN)</label>
                <input id="detalles_despensa_mensual_no_docente_cerrada" type="number" name="detalles[despensa_mensual]"
                    value="{{ old('detalles.despensa_mensual', $details['despensa_mensual'] ?? '') }}"
                    min="0" step="0.01" data-catalog-preview="despensa_mensual" class="{{ $controlClasses }}">
            </div>
        </div>
        @foreach ([
            'escolaridad_minima' => 'Escolaridad mínima',
            'competencias' => 'Competencias requeridas',
            'requisitos_ingreso' => 'Requisitos institucionales de ingreso',
        ] as $field => $label)
            <div>
                <label for="detalles_{{ $field }}_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">{{ $label }}</label>
                <textarea id="detalles_{{ $field }}_no_docente_cerrada" name="detalles[{{ $field }}]" rows="3"
                    maxlength="5000" required data-catalog-preview="{{ $field }}"
                    class="{{ $controlClasses }}">{{ old('detalles.'.$field, $details[$field] ?? '') }}</textarea>
            </div>
        @endforeach
        <div>
            <label for="detalles_generales_no_docente_cerrada" class="mb-1 block text-sm font-semibold text-gray-700">Generales</label>
            <textarea id="detalles_generales_no_docente_cerrada" name="detalles[generales]" rows="3"
                maxlength="5000" data-catalog-preview="generales"
                class="{{ $controlClasses }}">{{ old('detalles.generales', $details['generales'] ?? '') }}</textarea>
        </div>
        @include('admin.convocatorias._teaching-alternatives', ['fieldPrefix' => 'no_docente_cerrada'])
    </fieldset>

    @if ($tipoPersonal === 'No docente' || $isEdit)
        <fieldset data-convocatoria-details data-tipo-personal="No docente" data-tipo-concurso="*"
            @if ($tipoPersonal !== 'No docente') disabled hidden @endif
            class="space-y-4 rounded-lg border border-gray-200 p-4">
            <legend class="px-2 text-base font-semibold text-gray-900">Cronograma del concurso no docente</legend>
            <p class="text-sm leading-5 text-gray-600">
                Las fechas se sugieren a partir del cierre de recepción y puedes ajustarlas al calendario autorizado.
            </p>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($nonTeachingScheduleDateFields as $field => [$label, $offset])
                    @php
                        $defaultScheduleDate = $nonTeachingScheduleBaseDate->copy()->addDays($offset)->format('Y-m-d');
                        $scheduleDate = old('detalles.'.$field, $details[$field] ?? $defaultScheduleDate);
                    @endphp
                    <div>
                        <label for="detalles_{{ $field }}_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">{{ $label }}</label>
                        <input id="detalles_{{ $field }}_no_docente" type="date" name="detalles[{{ $field }}]"
                            value="{{ $scheduleDate }}"
                            required data-non-teaching-schedule-offset="{{ $offset }}"
                            data-non-teaching-schedule-initial="{{ $defaultScheduleDate }}"
                            class="{{ $controlClasses }}">
                    </div>
                @endforeach
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="detalles_hora_inicio_in_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Inicio de recepción de inconformidades</label>
                    <input id="detalles_hora_inicio_in_no_docente" type="time" name="detalles[hora_inicio_in]"
                        value="{{ old('detalles.hora_inicio_in', $details['hora_inicio_in'] ?? '12:00') }}"
                        required class="{{ $controlClasses }}">
                </div>
                <div>
                    <label for="detalles_hora_fin_in_no_docente" class="mb-1 block text-sm font-semibold text-gray-700">Fin de recepción de inconformidades</label>
                    <input id="detalles_hora_fin_in_no_docente" type="time" name="detalles[hora_fin_in]"
                        value="{{ old('detalles.hora_fin_in', $details['hora_fin_in'] ?? '13:00') }}"
                        required class="{{ $controlClasses }}">
                </div>
            </div>
        </fieldset>
    @endif

    @if ($isEdit)
        <fieldset data-open-convocatoria-only
            @if ($tipoConcurso === 'Cerrada') disabled hidden @endif
            class="space-y-2 border-0 p-0">
            <label for="requisitos_especificos" class="mb-1 block text-sm font-semibold text-gray-700">Información o requisitos adicionales (opcional)</label>
            <textarea id="requisitos_especificos" name="requisitos_especificos" rows="4" maxlength="10000" class="{{ $controlClasses }}">{{ old('requisitos_especificos', $convocatoria?->requisitos_especificos ?? '') }}</textarea>
        </fieldset>
    @endif

    @if ($isEdit)
        <div>
            <label for="estatus" class="mb-1 block text-sm font-semibold text-gray-700">Estatus</label>
            <select id="estatus" name="estatus" required class="{{ $controlClasses }}">
                @foreach (['Activa', 'Borrador', 'Cerrada'] as $status)
                    <option value="{{ $status }}" @selected(old('estatus', $convocatoria?->estatus ?? 'Activa') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>
    @else
        <input type="hidden" name="estatus" value="Activa">
    @endif

    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
        <button type="reset" data-convocatoria-reset
            class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
            Restablecer formulario
        </button>
        <a href="{{ route('admin.convocatorias.index') }}" class="rounded-lg border border-gray-300 px-4 py-2.5 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50">Cancelar</a>
        <button type="submit" class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-800">{{ $submitLabel }}</button>
    </div>

    <dialog data-employee-plaza-dialog aria-labelledby="employee-plaza-dialog-title"
        aria-describedby="employee-plaza-dialog-message"
        class="fixed left-1/2 top-1/2 m-0 max-h-[calc(100dvh-2rem)] w-[min(32rem,calc(100vw-2rem))] max-w-none -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl border border-gray-200 bg-white p-0 text-gray-900 shadow-2xl backdrop:bg-gray-950/50">
        <div class="space-y-4 p-5 sm:p-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Confirmación de plaza</p>
                <h2 id="employee-plaza-dialog-title" class="mt-1 text-lg font-semibold text-gray-900">
                    La plaza contiene datos de una persona
                </h2>
            </div>
            <p id="employee-plaza-dialog-message" data-employee-plaza-message
                class="text-sm leading-6 text-gray-700"></p>
            <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                El nombre, RFC y CURP no se copiarán a la convocatoria.
            </p>
            <div class="flex flex-col gap-3 sm:flex-row sm:justify-end">
                <button type="button" data-employee-plaza-cancel
                    class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    Cancelar
                </button>
                <button type="button" data-employee-plaza-confirm
                    class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-800">
                    Aceptar
                </button>
            </div>
        </div>
    </dialog>
</form>
