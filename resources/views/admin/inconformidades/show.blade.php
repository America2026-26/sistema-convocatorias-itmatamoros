@extends('layouts.app')

@section('title', 'Detalle de inconformidad - Sistema de Convocatorias')

@section('content')
    @php
        $postulacion = $inconformidad->postulacion;
    @endphp
    <section class="mx-auto max-w-5xl space-y-5 px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('admin.inconformidades.index') }}" label="Volver a inconformidades" />

        <article class="space-y-5 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <header>
                <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Copia administrativa · Solo lectura</p>
                <h1 class="mt-1 text-2xl font-bold text-gray-950">Inconformidad del expediente #{{ $postulacion->id }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ $postulacion->convocatoria->titulo }}</p>
                <p class="mt-1 text-sm text-gray-600">Aspirante: {{ $postulacion->user?->name ?? 'Usuario eliminado' }}</p>
            </header>

            <section class="rounded-xl border border-sky-200 bg-sky-50 p-4">
                <h2 class="font-semibold text-sky-950">Dictamen preliminar impugnado</h2>
                <p class="mt-2 text-sm text-sky-900">
                    Resultado:
                    {{ $inconformidad->resultado_original === \App\Models\Postulacion::FINAL_STATUS_APPROVED ? 'Beneficiado(a)' : 'No beneficiado(a)' }}
                    @if ($inconformidad->resultado_original_revisado_en)
                        · emitido el {{ $inconformidad->resultado_original_revisado_en->format('d/m/Y H:i') }}
                    @endif
                </p>
                @if ($inconformidad->documento_resultado_original_path)
                    <a href="{{ route('admin.inconformidades.preliminary-result', $inconformidad) }}"
                        class="mt-3 inline-flex rounded-lg border border-sky-300 bg-white px-4 py-2 text-sm font-semibold text-sky-950 transition hover:bg-sky-100">
                        Consultar PDF del dictamen preliminar
                    </a>
                @endif
            </section>

            <section class="rounded-xl border border-violet-200 bg-violet-50 p-4">
                <h2 class="font-semibold text-violet-950">Solicitud de inconformidad</h2>
                <p class="mt-2 whitespace-pre-line text-sm leading-6 text-violet-950">{{ $inconformidad->motivo }}</p>
                <p class="mt-2 text-xs text-violet-900">Recibida el {{ $inconformidad->created_at->format('d/m/Y H:i') }}</p>
                <a href="{{ route('admin.postulaciones.inconformidades.documento', ['postulacion' => $postulacion, 'download' => 1]) }}"
                    class="mt-3 inline-flex rounded-lg border border-violet-300 bg-white px-4 py-2 text-sm font-semibold text-violet-950 transition hover:bg-violet-100">
                    Descargar solicitud y anexos
                </a>
            </section>

            @if ($inconformidad->revisado_en)
                <section class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <h2 class="font-semibold text-emerald-950">Resolución definitiva de la Comisión</h2>
                    <p class="mt-2 text-sm text-emerald-900">
                        Decisión adoptada:
                        {{ $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE ? 'Rectificar el dictamen preliminar' : 'Ratificar el dictamen preliminar' }}
                        · {{ $inconformidad->revisado_en->format('d/m/Y H:i') }}
                    </p>
                    @if ($inconformidad->revisor)
                        <p class="mt-1 text-sm text-emerald-900">
                            Dictaminador responsable: {{ $inconformidad->revisor->name }}
                        </p>
                    @endif
                    <p class="mt-3 whitespace-pre-line text-sm leading-6 text-emerald-950">{{ $inconformidad->comentarios_resolucion }}</p>
                    <p class="mt-3 text-sm font-semibold text-emerald-950">
                        Resultado definitivo:
                        {{ $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED ? 'Beneficiado(a)' : 'No beneficiado(a)' }}
                    </p>
                    @if (
                        $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE
                        && $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED
                    )
                        <p class="mt-2 text-sm text-emerald-900">
                            La Comisión rectificó el dictamen, pero la resolución definitiva mantiene el resultado no aprobado.
                        </p>
                    @endif
                    @if ($inconformidad->documento_resolucion_path)
                        <a href="{{ route('admin.inconformidades.resolution', $inconformidad) }}"
                            class="mt-3 inline-flex rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-900">
                            Consultar PDF firmado de la resolución definitiva
                        </a>
                    @endif
                </section>
            @else
                @php
                    $resolutionDeadline = $inconformidad->resolutionDeadline($postulacion->convocatoria);
                    $resolutionDeadlineRule = $inconformidad->resolutionDeadlineRule($postulacion->convocatoria);
                @endphp
                <section @class([
                    'rounded-lg border p-4',
                    'border-red-200 bg-red-50' => $inconformidad->isResolutionOverdue($postulacion->convocatoria),
                    'border-amber-200 bg-amber-50' => ! $inconformidad->isResolutionOverdue($postulacion->convocatoria),
                ])>
                    <p class="text-sm text-amber-950">
                        La solicitud está pendiente de resolución por la Comisión Dictaminadora. La administración únicamente da seguimiento y conserva esta copia.
                    </p>
                    @if ($resolutionDeadline && $resolutionDeadlineRule)
                        <p class="mt-2 text-sm text-gray-800">{{ $resolutionDeadlineRule }}</p>
                        <p class="mt-1 text-sm font-semibold text-gray-950">
                            Fecha límite: {{ $resolutionDeadline->format('d/m/Y') }}
                        </p>
                        @if ($inconformidad->isResolutionOverdue($postulacion->convocatoria))
                            <p role="status" class="mt-2 text-sm font-semibold text-red-800">
                                El plazo venció; dar seguimiento a la Comisión para que emita la resolución.
                            </p>
                        @endif
                    @else
                        <p role="status" class="mt-2 text-sm text-gray-800">
                            No se pudo calcular el plazo; verificar las fechas oficiales de la convocatoria.
                        </p>
                    @endif
                </section>
            @endif
        </article>
    </section>
@endsection
