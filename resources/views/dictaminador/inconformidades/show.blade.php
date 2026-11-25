@extends('layouts.app')

@section('title', 'Revisión de inconformidad - Sistema de Convocatorias')

@section('content')
    @php($postulacion = $inconformidad->postulacion)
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
                    <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Segunda revisión</p>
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
                        \App\Models\Inconformidad::STATUS_PROCEDENTE => 'Procedente',
                        \App\Models\Inconformidad::STATUS_NO_PROCEDENTE => 'No procedente',
                        default => ucfirst($inconformidad->estatus),
                    } }}
                </span>
            </header>

            <section class="rounded-xl border border-violet-200 bg-violet-50 p-4">
                <h2 class="font-semibold text-violet-950">Motivo de inconformidad</h2>
                <p class="mt-2 whitespace-pre-line text-sm leading-6 text-violet-950">{{ $inconformidad->motivo }}</p>
            </section>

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
                    <h2 class="font-bold text-gray-950">Registrar resolución</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        Si es procedente, el resultado cambiará a aprobado y deberás adjuntar el nuevo PDF oficial. Solo puede haber una aprobación por convocatoria.
                    </p>
                    <form action="{{ route('dictaminador.inconformidades.resolve', $inconformidad) }}" method="POST"
                        enctype="multipart/form-data" class="mt-4 space-y-4">
                        @csrf
                        @method('PATCH')
                        <fieldset>
                            <legend class="text-sm font-medium text-gray-700">Decisión</legend>
                            <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                                <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-800">
                                    <input type="radio" name="decision" value="procedente" required @checked(old('decision') === 'procedente')
                                        class="border-gray-300 text-rose-900 focus:ring-rose-800">
                                    Procedente
                                </label>
                                <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-800">
                                    <input type="radio" name="decision" value="no_procedente" required @checked(old('decision') === 'no_procedente')
                                        class="border-gray-300 text-rose-900 focus:ring-rose-800">
                                    No procedente
                                </label>
                            </div>
                        </fieldset>
                        @if ($postulacion->convocatoria->tipo_concurso === 'Cerrada' && data_get($postulacion->informacion, 'procesos_solicitados'))
                            <label class="block text-sm font-medium text-gray-700">
                                Proceso que se ejercerá si la inconformidad es procedente
                                <select name="proceso_ejercido" class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">
                                    <option value="">Selecciona un proceso</option>
                                    @foreach ((array) data_get($postulacion->informacion, 'procesos_solicitados', []) as $process)
                                        <option value="{{ $process }}" @selected(old('proceso_ejercido') === $process)>
                                            {{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] ?? $process }}
                                        </option>
                                    @endforeach
                                </select>
                                <span class="mt-1 block text-xs text-gray-500">Obligatorio si se aprueba el expediente.</span>
                            </label>
                        @endif
                        <label class="block text-sm font-medium text-gray-700">
                            Respuesta para el aspirante
                            <textarea name="comentarios_resolucion" rows="4" maxlength="10000" required
                                class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">{{ old('comentarios_resolucion') }}</textarea>
                        </label>
                        <label class="block text-sm font-medium text-gray-700">
                            Nuevo PDF oficial del resultado (obligatorio si la decisión es procedente; máximo 10 MB)
                            <input type="file" name="documento_resultado" accept="application/pdf,.pdf"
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
                    <h2 class="font-semibold text-gray-950">Resolución registrada</h2>
                    <p class="mt-1 text-sm text-gray-700">
                        {{ $inconformidad->revisado_en?->format('d/m/Y H:i') }}
                    </p>
                    <p class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $inconformidad->comentarios_resolucion }}</p>
                    @if ($inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE)
                        <p class="mt-3 text-sm font-semibold text-emerald-800">El resultado final del expediente se actualizó a Aprobado.</p>
                    @else
                        <p class="mt-3 text-sm font-semibold text-red-800">Se conservó el resultado final No aprobado.</p>
                    @endif
                </section>
            @endif
        </article>
    </section>
@endsection
