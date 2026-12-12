@extends('layouts.app')

@section('title', 'Revisión de inconformidad - Sistema de Convocatorias')

@section('content')
    @php
        $postulacion = $inconformidad->postulacion;
    @endphp
    <section class="mx-auto max-w-7xl space-y-5 px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('dictaminador.inconformidades.index') }}" label="Volver a inconformidades" />

        @if (session('status'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <article class="space-y-5 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <header class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Comisión Dictaminadora · Inconformidad</p>
                    <h1 class="mt-1 text-2xl font-bold text-gray-950">Expediente #{{ $postulacion->id }}</h1>
                    <p class="mt-1 text-sm text-gray-600">{{ $postulacion->convocatoria->titulo }}</p>
                    <x-convocatoria-reviewer-deadline :convocatoria="$postulacion->convocatoria" />
                </div>
                <span @class([
                    'w-fit rounded-full px-3 py-1 text-xs font-semibold',
                    'bg-amber-100 text-amber-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PENDING,
                    'bg-emerald-100 text-emerald-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE,
                    'bg-red-100 text-red-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_NO_PROCEDENTE,
                ])>
                    {{ match ($inconformidad->estatus) {
                        \App\Models\Inconformidad::STATUS_PENDING => 'Pendiente',
                        \App\Models\Inconformidad::STATUS_PROCEDENTE => 'Rectificado',
                        \App\Models\Inconformidad::STATUS_NO_PROCEDENTE => 'Ratificado',
                        default => ucfirst($inconformidad->estatus),
                    } }}
                </span>
            </header>

            <section class="rounded-xl border border-violet-200 bg-violet-50 p-4">
                <h2 class="font-semibold text-violet-950">Motivo de inconformidad</h2>
                <p class="mt-2 whitespace-pre-line text-sm leading-6 text-violet-950">{{ $inconformidad->motivo }}</p>
            </section>

            <section class="rounded-xl border border-sky-200 bg-sky-50 p-4">
                <h2 class="font-semibold text-sky-950">Dictamen preliminar que se revisa</h2>
                <p class="mt-2 text-sm text-sky-900">
                    Resultado:
                    {{ $inconformidad->resultado_original === \App\Models\Postulacion::FINAL_STATUS_APPROVED ? 'Beneficiado(a)' : 'No beneficiado(a)' }}
                    @if ($inconformidad->resultado_original_revisado_en)
                        · notificado el {{ $inconformidad->resultado_original_revisado_en->format('d/m/Y H:i') }}
                    @endif
                </p>
                @if ($inconformidad->documento_resultado_original_path)
                    <a href="{{ route('dictaminador.inconformidades.preliminary-result', $inconformidad) }}"
                        class="mt-3 inline-flex rounded-lg border border-sky-300 bg-white px-4 py-2 text-sm font-semibold text-sky-950 transition hover:bg-sky-100">
                        Consultar PDF del dictamen preliminar
                    </a>
                @endif
            </section>

            @if ($inconformidad->estatus === \App\Models\Inconformidad::STATUS_PENDING)
                @php
                    $resolutionDeadline = $inconformidad->resolutionDeadline($postulacion->convocatoria);
                    $resolutionDeadlineRule = $inconformidad->resolutionDeadlineRule($postulacion->convocatoria);
                @endphp
                <section @class([
                    'rounded-xl border p-4',
                    'border-red-200 bg-red-50' => $inconformidad->isResolutionOverdue($postulacion->convocatoria),
                    'border-amber-200 bg-amber-50' => ! $inconformidad->isResolutionOverdue($postulacion->convocatoria),
                ])>
                    <h2 class="font-semibold text-gray-950">Plazo institucional para resolver</h2>
                    @if ($resolutionDeadline && $resolutionDeadlineRule)
                        <p class="mt-1 text-sm text-gray-800">{{ $resolutionDeadlineRule }}</p>
                        <p class="mt-1 text-sm font-semibold text-gray-950">
                            Fecha límite: {{ $resolutionDeadline->format('d/m/Y') }}
                        </p>
                        @if ($inconformidad->isResolutionOverdue($postulacion->convocatoria))
                            <p role="status" class="mt-2 text-sm font-medium text-red-800">
                                El plazo venció; la Comisión debe registrar la resolución pendiente cuanto antes.
                            </p>
                        @endif
                    @else
                        <p role="status" class="mt-1 text-sm text-gray-800">
                            No se pudo calcular el plazo porque falta la fecha de notificación del dictamen o la fecha de publicación de la convocatoria.
                        </p>
                    @endif
                </section>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('dictaminador.inconformidades.documento', ['postulacion' => $postulacion, 'download' => 1]) }}"
                    class="rounded-lg bg-violet-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-violet-800">
                    Descargar PDF de inconformidad
                </a>
            </div>

            <x-postulacion-pdf-viewer
                :postulacion="$postulacion"
                :documents="collect()"
                document-route="dictaminador.postulantes.required-document"
                :legacy-url="route('dictaminador.inconformidades.documento', $postulacion)"
                legacy-title="PDF de inconformidad"
                legacy-aria-label="Mostrar PDF de inconformidad"
                :viewer-key="'inconformidad-'.$inconformidad->id"
                heading="Documento de inconformidad"
            />

            <x-postulacion-pdf-viewer
                :postulacion="$postulacion"
                :documents="$postulacion->documentos"
                document-route="dictaminador.postulantes.required-document"
                :legacy-url="$postulacion->documento_path ? route('dictaminador.postulantes.document', $postulacion) : null"
                :viewer-key="'expediente-inconformidad-'.$inconformidad->id"
                heading="Documentación del expediente"
                empty-message="No se adjuntó documentación al expediente."
            />

            @if ($inconformidad->estatus === \App\Models\Inconformidad::STATUS_PENDING)
                <section class="border-t border-gray-100 pt-5">
                    <h2 class="font-bold text-gray-950">Registrar resolución de la Comisión</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        Registra la decisión formal adoptada por la Comisión. Una inconformidad procedente rectifica el dictamen, pero no implica automáticamente aprobar al aspirante: el resultado definitivo puede seguir siendo no aprobado. Al ratificar se conserva el resultado preliminar. Adjunta la resolución oficial firmada.
                    </p>
                    <form action="{{ route('dictaminador.inconformidades.resolve', $inconformidad) }}" method="POST"
                        enctype="multipart/form-data" data-async-page-update class="mt-4 space-y-4">
                        @csrf
                        @method('PATCH')
                        <fieldset>
                            <legend class="text-sm font-medium text-gray-700">Decisión de la Comisión</legend>
                            <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                                <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-800">
                                    <input type="radio" name="decision" value="procedente" required @checked(old('decision') === 'procedente')
                                        class="border-gray-300 text-rose-900 focus:ring-rose-800">
                                Rectificar el dictamen preliminar
                                </label>
                                <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-800">
                                    <input type="radio" name="decision" value="no_procedente" required @checked(old('decision') === 'no_procedente')
                                        class="border-gray-300 text-rose-900 focus:ring-rose-800">
                                Ratificar el dictamen preliminar
                                </label>
                            </div>
                        </fieldset>
                        <label class="block text-sm font-medium text-gray-700">
                            Resultado definitivo si se rectifica
                            <span class="mt-1 block text-xs font-normal text-amber-800">
                                Si todas las plazas están cubiertas, no se sustituirá automáticamente a otra persona beneficiada; la Comisión debe registrar una decisión expresa que respete el cupo.
                            </span>
                            <select name="resultado_definitivo" class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">
                                <option value="">Selecciona el resultado definitivo</option>
                                <option value="{{ \App\Models\Postulacion::FINAL_STATUS_APPROVED }}" @selected(old('resultado_definitivo') === \App\Models\Postulacion::FINAL_STATUS_APPROVED)>Beneficiado(a)</option>
                                <option value="{{ \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED }}" @selected(old('resultado_definitivo') === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED)>No beneficiado(a)</option>
                            </select>
                            <span class="mt-1 block text-xs text-gray-500">Obligatorio al rectificar. Al ratificar se mantiene el resultado preliminar.</span>
                        </label>
                        @if ($postulacion->convocatoria->tipo_concurso === 'Cerrada' && data_get($postulacion->informacion, 'procesos_solicitados'))
                            <label class="block text-sm font-medium text-gray-700">
                                Proceso que se ejercerá si el resultado definitivo es beneficiado
                                <select name="proceso_ejercido" class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">
                                    <option value="">Selecciona un proceso</option>
                                    @foreach ((array) data_get($postulacion->informacion, 'procesos_solicitados', []) as $process)
                                        <option value="{{ $process }}" @selected(old('proceso_ejercido') === $process)>
                                            {{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] ?? $process }}
                                        </option>
                                    @endforeach
                                </select>
                                <span class="mt-1 block text-xs text-gray-500">Obligatorio si el resultado definitivo es beneficiado.</span>
                            </label>
                        @endif
                        <label class="block text-sm font-medium text-gray-700">
                            Fundamento y respuesta motivada para el aspirante
                            <textarea name="comentarios_resolucion" rows="4" maxlength="10000" required
                                class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">{{ old('comentarios_resolucion') }}</textarea>
                            <span class="mt-1 block text-xs text-gray-500">Explica los hechos y criterios revisados, qué se rectifica o por qué se ratifica, y cómo se determina el resultado definitivo.</span>
                        </label>
                        <label class="block text-sm font-medium text-gray-700">
                            PDF oficial firmado de la resolución definitiva (obligatorio en ambos casos; máximo 10 MB)
                            <input type="file" name="documento_resultado" accept="application/pdf,.pdf" required
                                class="mt-1 block w-full rounded-lg border border-gray-300 bg-white p-2 text-sm">
                        </label>
                        <button type="submit"
                            class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-700 focus:ring-offset-2">
                            Guardar resolución
                        </button>
                    </form>
                </section>
            @else
                <section class="rounded-xl border border-gray-200 bg-gray-50 p-4">
                    <h2 class="font-semibold text-gray-950">Resolución definitiva registrada por la Comisión</h2>
                    <p class="mt-1 text-sm text-gray-700">
                        {{ $inconformidad->revisado_en?->format('d/m/Y H:i') }}
                    </p>
                    <p class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $inconformidad->comentarios_resolucion }}</p>
                    @if ($inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE)
                        <p class="mt-3 text-sm font-semibold text-emerald-800">La Comisión rectificó el dictamen preliminar.</p>
                    @else
                        <p class="mt-3 text-sm font-semibold text-red-800">La Comisión ratificó el dictamen preliminar.</p>
                    @endif
                    <p class="mt-2 text-sm text-gray-700">
                        Resultado definitivo:
                        {{ $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED ? 'Beneficiado(a)' : 'No beneficiado(a)' }}
                    </p>
                    @if (
                        $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE
                        && $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED
                    )
                        <p class="mt-2 text-sm text-gray-700">
                            La inconformidad fue procedente, pero la rectificación no cambió que la persona no resultara beneficiada.
                        </p>
                    @endif
                    @if ($inconformidad->documento_resolucion_path)
                        <a href="{{ route('dictaminador.inconformidades.resolution', $inconformidad) }}"
                            class="mt-3 inline-flex rounded-lg bg-rose-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-800">
                            Consultar PDF firmado de la resolución
                        </a>
                    @endif
                </section>
            @endif
        </article>
    </section>
@endsection
