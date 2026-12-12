@extends('layouts.app')

@section('title', 'Expediente para segundo filtro')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button
            href="{{ $awaitingDefinitiveResult ? route('dictaminador.segundo-filtro.index') : route('dictaminador.segundo-filtro.show', $postulacion->convocatoria) }}"
            label="{{ $awaitingDefinitiveResult ? 'Volver a dictámenes pendientes' : 'Volver a postulaciones' }}"
        />

        @if (session('status'))
            <p role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <article class="mt-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h1 class="text-2xl font-bold text-gray-900">Expediente #{{ $postulacion->id }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $postulacion->convocatoria->titulo }}</p>
            <x-convocatoria-reviewer-deadline :convocatoria="$postulacion->convocatoria" />
            @if ($postulacion->convocatoria->tipo_concurso === 'Cerrada')
                <div class="mt-3 rounded-lg bg-gray-50 p-3">
                    <p class="text-xs font-semibold text-gray-600">Procesos solicitados</p>
                    <ul class="mt-1 list-inside list-disc text-sm text-gray-800">
                        @foreach ((array) data_get($postulacion->informacion, 'procesos_solicitados', []) as $process)
                            <li>{{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] ?? $process }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($postulacion->comentarios_revision)
                <section class="mt-5 rounded-lg border border-sky-200 bg-sky-50 p-4">
                    <h2 class="font-semibold text-sky-950">Indicaciones del primer filtro</h2>
                    <p class="mt-2 whitespace-pre-line text-sm text-sky-900">{{ $postulacion->comentarios_revision }}</p>
                </section>
            @endif

            <x-postulacion-pdf-viewer
                :postulacion="$postulacion"
                :documents="$postulacion->documentos"
                document-route="dictaminador.postulantes.required-document"
                :legacy-url="$postulacion->documento_path ? route('dictaminador.postulantes.document', $postulacion) : null"
                heading="Documentación entregada"
                empty-message="No se adjuntaron documentos."
            />

            @if ($awaitingDefinitiveResult)
                <section class="mt-6 border-t border-gray-100 pt-5">
                    <h2 class="font-bold text-gray-900">Registrar dictamen definitivo de no beneficio</h2>
                    <p class="mt-1 text-sm text-gray-700">
                        El plazo de 10 días naturales para presentar una inconformidad concluyó sin una solicitud. La Comisión debe emitir y firmar el dictamen definitivo; el resultado preliminar no se ratifica automáticamente.
                    </p>
                    @if ($postulacion->documento_resultado_path && $postulacion->documento_resultado_storage_disk)
                        <a href="{{ route('dictaminador.segundo-filtro.preliminary-result', $postulacion) }}"
                            class="mt-3 inline-flex rounded-lg border border-rose-300 bg-white px-4 py-2 text-sm font-semibold text-rose-950 transition hover:bg-rose-50">
                            Consultar PDF del dictamen preliminar
                        </a>
                    @endif
                    <form action="{{ route('dictaminador.segundo-filtro.definitive-result', $postulacion) }}" method="POST" enctype="multipart/form-data" data-async-page-update class="mt-4 space-y-4">
                        @csrf
                        @method('PATCH')
                        <label class="block text-sm font-medium text-gray-700">
                            PDF firmado del dictamen definitivo (máximo 10 MB)
                            <input type="file" name="documento_resultado" accept="application/pdf,.pdf" required
                                class="mt-1 block w-full rounded-lg border border-gray-300 bg-white p-2 text-sm">
                        </label>
                        <button type="submit" class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                            Registrar dictamen definitivo
                        </button>
                    </form>
                </section>
            @else
                <section class="mt-6 border-t border-gray-100 pt-5">
                <h2 class="font-bold text-gray-900">Registrar dictamen de la Comisión</h2>
                <p class="mt-1 text-sm text-gray-600">Si la persona resulta beneficiada, registra el dictamen definitivo, sujeto a verificación administrativa ante el TecNM. Si no resulta beneficiada, registra el dictamen preliminar no favorable; podrá presentar una inconformidad ante la Comisión dentro de los 10 días naturales posteriores a la notificación. El número de personas beneficiadas no puede exceder las plazas disponibles. Adjunta el PDF oficial correspondiente.</p>
                <p class="mt-2 text-sm text-amber-800">Si el cupo está lleno, el sistema no sustituirá automáticamente a una persona beneficiada; cualquier decisión de la Comisión debe respetar las plazas disponibles.</p>
                <form action="{{ route('dictaminador.segundo-filtro.result', $postulacion) }}" method="POST" enctype="multipart/form-data" data-async-page-update class="mt-4 space-y-4">
                    @csrf
                    @method('PATCH')
                    <label class="block text-sm font-medium text-gray-700">
                        Resultado del dictamen
                        <select name="resultado_final" required class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">
                            <option value="">Selecciona un resultado</option>
                            <option value="{{ \App\Models\Postulacion::FINAL_STATUS_APPROVED }}" @selected(old('resultado_final') === \App\Models\Postulacion::FINAL_STATUS_APPROVED)>Sí resultó beneficiado(a)</option>
                            <option value="{{ \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED }}" @selected(old('resultado_final') === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED)>No resultó beneficiado(a)</option>
                        </select>
                    </label>
                    @if ($postulacion->convocatoria->tipo_concurso === 'Cerrada' && data_get($postulacion->informacion, 'procesos_solicitados'))
                        <label class="block text-sm font-medium text-gray-700">
                            Proceso que se ejercerá si resulta beneficiado(a)
                            <select name="proceso_ejercido" class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">
                                <option value="">Selecciona un proceso</option>
                                @foreach ((array) data_get($postulacion->informacion, 'procesos_solicitados', []) as $process)
                                    <option value="{{ $process }}" @selected(old('proceso_ejercido') === $process)>
                                        {{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] ?? $process }}
                                    </option>
                                @endforeach
                            </select>
                            <span class="mt-1 block text-xs text-gray-500">Obligatorio al elegir “Sí resultó beneficiado(a)”.</span>
                        </label>
                    @endif
                    <label class="block text-sm font-medium text-gray-700">
                        PDF oficial del dictamen correspondiente (máximo 10 MB)
                        <input type="file" name="documento_resultado" accept="application/pdf,.pdf" required
                            class="mt-1 block w-full rounded-lg border border-gray-300 bg-white p-2 text-sm">
                    </label>
                    <button type="submit" class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                        Registrar dictamen
                    </button>
                </form>
            </section>
            @endif
        </article>
    </section>
@endsection
