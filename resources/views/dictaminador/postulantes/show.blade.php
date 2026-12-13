@extends('layouts.app')

@section('title', 'Expediente de postulante - Panel del Dictaminador')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('dictaminador.postulantes.first-filter', $postulacion->convocatoria_id) }}" label="Volver al primer filtro" />

        @if (session('status'))
            <p role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif

        <article class="mt-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <div>
                    <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-900">{{ $postulacion->convocatoria->tipo_personal }}</span>
                    <h1 class="mt-3 text-2xl font-bold text-gray-900">Expediente #{{ $postulacion->id }}</h1>
                    <p class="mt-1 text-sm text-gray-600">{{ $postulacion->convocatoria->titulo }}</p>
                    <x-convocatoria-reviewer-deadline :convocatoria="$postulacion->convocatoria" />
                    <p class="mt-1 text-sm text-gray-600">Estatus del primer filtro: {{ ucfirst($postulacion->estatus) }}</p>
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
                </div>
            </div>

            @php($perfil = data_get($postulacion->informacion, 'perfil', []))
            <section class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:p-5">
                <h2 class="font-bold text-gray-950">Datos identificados por la persona postulante</h2>
                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-xs font-semibold text-gray-500">Nombre completo</dt><dd class="mt-1 text-gray-900">{{ $perfil['nombre_completo'] ?? $postulacion->user->name }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Clave presupuestal</dt><dd class="mt-1 text-gray-900">{{ $perfil['clave_presupuestal'] ?? $postulacion->user->clave_presupuestal ?? $postulacion->user->plaza_jornada ?? 'No proporcionada' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Diagonal</dt><dd class="mt-1 text-gray-900">{{ $perfil['diagonal'] ?? $postulacion->user->diagonal ?? 'No proporcionada' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Correo electrónico</dt><dd class="mt-1 break-words text-gray-900">{{ $perfil['email'] ?? $postulacion->user->email }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Antigüedad</dt><dd class="mt-1 text-gray-900">{{ $perfil['antiguedad'] ?? 'No proporcionada' }}</dd></div>
                </dl>
            </section>

            <x-postulacion-pdf-viewer
                :postulacion="$postulacion"
                :documents="$postulacion->documentos"
                document-route="dictaminador.postulantes.required-document"
                :legacy-url="$postulacion->documento_path ? route('dictaminador.postulantes.document', $postulacion) : null"
                heading="Documentación entregada"
                empty-message="No se adjuntaron documentos."
            />

            @if ($postulacion->estatus === \App\Models\Postulacion::STATUS_RETURNED)
                <p class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                    El expediente fue devuelto al usuario para que realice correcciones.
                </p>
            @endif

            @if ($postulacion->estatus === \App\Models\Postulacion::STATUS_ADMIN_APPROVED)
                <section class="mt-6 border-t border-gray-100 pt-5">
                    <h2 class="font-bold text-gray-900">Resultado del primer filtro</h2>
                    <form action="{{ route('dictaminador.postulantes.review', $postulacion) }}" method="POST" class="mt-4 space-y-3">
                        @csrf
                        @method('PATCH')
                        <label for="comentarios_revision" class="block text-sm font-semibold text-gray-700">
                            Comentarios e indicaciones (obligatorio)
                        </label>
                        <textarea id="comentarios_revision" name="comentarios_revision" rows="3" required maxlength="5000"
                            class="w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">{{ old('comentarios_revision') }}</textarea>
                        <p class="text-xs text-gray-500">Si apruebas el expediente, estas indicaciones se mostrarán al aspirante y al dictaminador del segundo filtro.</p>
                        <div class="flex flex-wrap gap-3">
                            <button type="submit" name="estatus" value="{{ \App\Models\Postulacion::STATUS_APPROVED }}"
                                class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-800">
                                Aprobar y enviar al segundo filtro
                            </button>
                            <button type="submit" name="estatus" value="{{ \App\Models\Postulacion::STATUS_REJECTED }}"
                                class="rounded-lg border border-rose-300 px-4 py-2 text-sm font-semibold text-rose-800 transition hover:bg-rose-50">
                                No aprobar en primer filtro
                            </button>
                        </div>
                    </form>
                </section>
            @endif
        </article>
    </section>
@endsection
