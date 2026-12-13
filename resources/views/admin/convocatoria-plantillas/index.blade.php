@extends('layouts.app')

@section('title', 'Plantillas de convocatorias')

@section('content')
    <section class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
                <h1 class="text-2xl font-bold text-gray-900">Plantillas de convocatorias</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Publica plantillas DOCX para convocatorias abiertas, cerradas y no docentes.
                </p>
            </div>
        </header>

        @if (session('status'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
                {{ session('status') }}
            </p>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <!-- <div class="grid gap-6 lg:grid-cols-3">
            <aside class="h-fit rounded-xl border border-rose-200 bg-white p-5 shadow-sm" aria-labelledby="template-guide-heading">
                <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Guía PDF</p>
                <h2 id="template-guide-heading" class="mt-1 text-lg font-bold text-gray-900">Cómo preparar las plantillas</h2>
                <p class="mt-2 text-sm leading-6 text-gray-600">
                    Consulta el instructivo para conocer cómo debe organizarse y publicarse el documento DOCX.
                </p>
                @if ($guideAvailable)
                    <a href="{{ route('admin.convocatoria-plantillas.guide') }}"
                        class="mt-4 inline-flex items-center justify-center rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                        Descargar guía PDF
                    </a>
                @else
                    <span aria-disabled="true"
                        class="mt-4 inline-flex cursor-not-allowed items-center justify-center rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm font-semibold text-gray-400">
                        Guía PDF pendiente de carga
                    </span>
                @endif
            </aside> -->

            <div class="space-y-4 lg:col-span-2">
                <section class="grid gap-4 sm:grid-cols-2" aria-label="Plantillas activas">
                    @foreach ($tipos as $tipo)
                        @php($plantillaActual = $plantillasActualesPorTipo->get($tipo))
                        @php($tipoEtiqueta = $tipo === 'No docente' ? 'No Docente' : strtolower($tipo))
                        <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Plantilla activa</p>
                            <h2 class="mt-1 text-lg font-bold text-gray-900">Convocatoria {{ $tipoEtiqueta }}</h2>
                            @if ($plantillaActual)
                                <p class="mt-2 text-sm text-gray-600">
                                    {{ $plantillaActual->isSystemTemplate() ? 'Formato actual integrado en el sistema.' : $plantillaActual->archivo_nombre }}
                                </p>
                                <p class="mt-1 text-xs text-gray-500">
                                    @if ($plantillaActual->isSystemTemplate())
                                        Formato integrado · PDF de muestra no disponible
                                    @else
                                        Publicada {{ $plantillaActual->created_at->locale('es')->translatedFormat('F Y') }} · DOCX y PDF disponibles
                                    @endif
                                </p>
                                @if ($plantillaActual->isSystemTemplate() && $tipo === 'Cerrada')
                                    <p class="mt-2 text-sm text-amber-800">
                                        Publica una plantilla DOCX para habilitar la vista y descarga de convocatorias cerradas.
                                    </p>
                                @endif
                            @else
                                <p class="mt-2 text-sm text-gray-600">
                                    @if ($tipo === 'No docente')
                                        Publica una plantilla DOCX para generar convocatorias no docentes abiertas y cerradas.
                                    @else
                                        No hay una plantilla publicada para este tipo.
                                    @endif
                                </p>
                            @endif
                        </article>
                    @endforeach
                </section>

                <details class="overflow-hidden rounded-xl border border-sky-200 bg-white shadow-sm">
                    <summary class="cursor-pointer px-5 py-4 text-base font-semibold text-gray-900">
                        Variables DOCX disponibles ({{ count($templateVariables) }})
                        <span class="mt-1 block text-sm font-normal text-gray-600">
                            Consulta qué información inserta cada variable y un ejemplo con valores del sistema.
                        </span>
                    </summary>
                    <div class="overflow-x-auto border-t border-gray-200">
                        <table class="w-full min-w-[52rem] text-left text-sm">
                            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                                <tr>
                                    <th scope="col" class="px-5 py-3">Variable DOCX</th>
                                    <th scope="col" class="px-5 py-3">Información que inserta</th>
                                    <th scope="col" class="px-5 py-3">Ejemplo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($templateVariables as $templateVariable)
                                    <tr>
                                        <td class="whitespace-nowrap px-5 py-3 font-mono text-xs font-semibold text-rose-900">
                                            {{ '${'.$templateVariable['variable'].'}' }}
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">{{ $templateVariable['description'] }}</td>
                                        <td class="px-5 py-3 text-gray-600">{{ $templateVariable['example'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>

                <section class="grid gap-4 sm:grid-cols-2" aria-label="Publicar plantillas DOCX">
                    @foreach ($tipos as $tipo)
                        <form action="{{ route('admin.convocatoria-plantillas.store') }}" method="POST" enctype="multipart/form-data" data-async-page-update
                            class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            @csrf
                            <input type="hidden" name="tipo_concurso" value="{{ $tipo }}">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Nueva plantilla DOCX</p>
                                <h2 class="mt-1 text-lg font-bold text-gray-900">
                                    @if ($tipo === 'No docente')
                                        Plantilla de convocatorias No Docente
                                    @else
                                        Convocatoria {{ strtolower($tipo) }}
                                    @endif
                                </h2>
                                <p class="mt-1 text-sm leading-6 text-gray-600">
                                    Al publicarla, quedará activa y la versión anterior se conservará en el historial.
                                </p>
                                @if ($tipo === 'No docente')
                                    <p class="mt-2 text-xs leading-5 text-gray-600">
                                        Esta plantilla se usará para todas las convocatorias no docentes, sean abiertas o cerradas.
                                        Incluye los marcadores DOCX que necesites, por ejemplo ${clave_o_grupo},
                                        ${jornada}, ${diagonal}, ${descripcion_plaza}, ${categoria_nivel}, ${salario},
                                        ${despensa_mensual}, ${fecha_inicio}, ${fecha_fin}, ${dia_desierto},
                                        ${fecha_inicio_dit}, ${fecha_fin_dit}, ${fecha_resultados_pre},
                                        ${fecha_inconformidad}, ${hora_inicio_in}, ${hora_fin_in} y ${fecha_dictamen_def}.
                                    </p>
                                @elseif ($tipo === 'Abierta')
                                    <p class="mt-2 text-xs leading-5 text-gray-600">
                                        En convocatorias abiertas docentes, conserva los rótulos de las tablas o usa marcadores como ${numero_convocatoria}, ${clave_presupuestal} y ${descripcion_plaza} para indicar dónde insertar los datos.
                                    </p>
                                @else
                                    <p class="mt-2 text-xs leading-5 text-gray-600">
                                        Para insertar los datos del formulario, coloca estos marcadores en el DOCX:
                                        ${localidad_instituto}, ${clave_presupuestal}, ${descripcion_plaza},
                                        ${salario_mensual}, ${categoria_y_nivel}, ${horas}, ${fecha_fin_vigencia},
                                        ${fecha_inicio}, ${fecha_fin} y ${fecha_limite_dictamenes}.
                                    </p>
                                @endif
                            </div>
                            <div>
                                <label for="documento-{{ $loop->index }}" class="mb-1.5 block text-sm font-semibold text-gray-800">
                                    Archivo DOCX
                                </label>
                                <div data-office-upload-card>
                                    <input id="documento-{{ $loop->index }}" name="documento" type="file"
                                        accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required
                                        data-office-file-input class="sr-only">
                                    <label for="documento-{{ $loop->index }}"
                                        class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed border-rose-300 bg-white px-4 py-3 text-sm font-semibold text-rose-900 transition hover:border-rose-400 hover:bg-rose-50">
                                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4 4 4M5 20h14"/>
                                        </svg>
                                        Seleccionar plantilla DOCX
                                    </label>
                                    <div data-office-selected class="mt-2 hidden items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                                        <span class="flex min-w-0 items-center gap-2">
                                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white">✓</span>
                                            <span class="truncate" data-office-file-name></span>
                                        </span>
                                        <button type="button" data-office-remove class="shrink-0 text-xs font-bold text-red-700">Eliminar</button>
                                    </div>
                                </div>
                                <p class="mt-1 text-xs text-gray-500">Solo documentos DOCX, máximo 20 MB.</p>
                                @if ($errors->has('documento') && old('tipo_concurso') === $tipo)
                                    <p class="mt-1 text-sm text-red-700">{{ $errors->first('documento') }}</p>
                                @endif
                            </div>
                            @if ($errors->has('tipo_concurso'))
                                <p class="text-sm text-red-700">{{ $errors->first('tipo_concurso') }}</p>
                            @endif
                            <button type="submit"
                                class="mt-auto rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                                Publicar plantilla {{ strtolower($tipo) }}
                            </button>
                        </form>
                    @endforeach
                </section>

                <aside class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
                    Los archivos DOCX se almacenan de forma privada. Cada versión subida puede descargarse en DOCX o PDF;
                    las convocatorias cerradas docentes y todas las no docentes requieren una plantilla DOCX publicada.
                </aside>
            </div>
        </div>

        <details data-template-history @if ($plantillas->currentPage() > 1) open @endif
            class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm"
            aria-labelledby="template-history-heading">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4">
                <span>
                    <span id="template-history-heading" class="block text-lg font-bold text-gray-900">Historial de plantillas</span>
                    <span class="mt-1 block text-sm text-gray-600">
                        {{ number_format($plantillas->total()) }} versiones · 5 por página
                    </span>
                </span>
                <span aria-hidden="true" class="text-sm font-semibold text-rose-900">Mostrar u ocultar</span>
            </summary>
            <div class="border-t border-gray-200">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                            <tr>
                                <th scope="col" class="px-5 py-3">Tipo</th>
                                <th scope="col" class="px-5 py-3">Archivo</th>
                                <th scope="col" class="px-5 py-3">Año y mes</th>
                                <th scope="col" class="px-5 py-3">Publicado por</th>
                                <th scope="col" class="px-5 py-3">Estado</th>
                                <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($plantillas as $plantilla)
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-4 font-semibold text-gray-900">
                                        {{ $plantilla->tipo_concurso }}
                                    </td>
                                    <td class="max-w-xs truncate px-5 py-4 text-gray-700" title="{{ $plantilla->archivo_nombre }}">
                                        {{ $plantilla->archivo_nombre }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-gray-600">
                                        @if ($plantilla->isSystemTemplate())
                                            Plantilla anterior al historial
                                        @else
                                            {{ $plantilla->created_at->locale('es')->translatedFormat('F Y') }}
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 text-gray-600">{{ $plantilla->publicador?->name ?? 'Sistema' }}</td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        @if (($plantillasActuales[$plantilla->tipo_concurso] ?? null) === $plantilla->id)
                                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Activa</span>
                                        @else
                                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">Histórica</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right">
                                        <div class="flex justify-end gap-2">
                                            @if ($plantilla->isUploadedDocx())
                                                <a href="{{ route('admin.convocatoria-plantillas.open-word', $plantilla) }}" target="_blank"
                                                    class="rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-900 transition hover:bg-emerald-100">
                                                    Abrir / Word
                                                </a>
                                                <a href="{{ route('admin.convocatoria-plantillas.docx', $plantilla) }}"
                                                    class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50">
                                                    DOCX
                                                </a>
                                                <a href="{{ route('admin.convocatoria-plantillas.pdf', $plantilla) }}"
                                                    class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-900 transition hover:bg-rose-50">
                                                    PDF
                                                </a>
                                                <form action="{{ route('admin.convocatoria-plantillas.destroy', $plantilla) }}" method="POST" data-async-page-update
                                                    onsubmit="return confirm('¿Eliminar esta versión DOCX? Si es la plantilla activa, se restaurará la versión anterior disponible.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                        class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-50">
                                                        Eliminar
                                                    </button>
                                                </form>
                                            @else
                                                <span class="cursor-not-allowed rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-400"
                                                    aria-label="Las plantillas integradas no tienen archivos DOCX ni PDF de descarga">
                                                    DOCX / PDF no disponibles
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500">
                                        Todavía no hay plantillas en el historial.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-4">{{ $plantillas->links() }}</div>
            </div>
        </details>
    </section>
@endsection
