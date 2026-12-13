@extends('layouts.app')

@section('title', 'Editar expediente - Sistema de Convocatorias')

@section('content')
    <section class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('postulaciones.show', $postulacion) }}" label="Volver al expediente" />
        <h1 class="mt-4 text-2xl font-bold text-gray-900">Corregir expediente</h1>
        <p class="mt-2 text-sm text-gray-600">{{ $postulacion->convocatoria->titulo }}</p>
        <p class="mt-2 text-sm text-gray-600">Puedes reemplazar cualquier PDF o actualizar la información adicional. Los archivos actuales se conservan si no los reemplazas.</p>

        <form action="{{ route('postulaciones.update', $postulacion) }}" method="POST" enctype="multipart/form-data" data-async-page-update class="mt-6 space-y-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf
            @method('PATCH')

            @if ($errors->any())
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @php
                $perfil = data_get($postulacion->informacion, 'perfil', []);
                $fullName = $perfil['nombre_completo']
                    ?? trim(collect([
                        $perfil['nombre'] ?? null,
                        $perfil['apellido_paterno'] ?? null,
                        $perfil['apellido_materno'] ?? null,
                    ])->filter()->implode(' '))
                    ?: $postulacion->user->name;
            @endphp
            <section class="rounded-xl border border-rose-100 bg-rose-50/40 p-4 sm:p-5">
                <div>
                    <h2 class="text-base font-bold text-gray-900">Datos de identificación de esta postulación</h2>
                    <p class="mt-1 text-sm text-gray-600">Confirma o corrige los datos que se entregan junto con tu expediente.</p>
                </div>
                <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Nombre completo</dt><dd><input type="text" name="perfil[nombre_completo]" required maxlength="255" value="{{ old('perfil.nombre_completo', $fullName) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm"></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Clave presupuestal</dt><dd><input type="text" name="perfil[clave_presupuestal]" required maxlength="100" value="{{ old('perfil.clave_presupuestal', $perfil['clave_presupuestal'] ?? $postulacion->user->clave_presupuestal ?? $postulacion->user->plaza_jornada) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm"></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Diagonal</dt><dd><input type="text" name="perfil[diagonal]" required maxlength="100" value="{{ old('perfil.diagonal', $perfil['diagonal'] ?? $postulacion->user->diagonal) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm"></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Correo electrónico</dt><dd><input type="email" name="perfil[email]" required maxlength="255" value="{{ old('perfil.email', $perfil['email'] ?? $postulacion->user->email) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm"></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Antigüedad</dt><dd><input type="text" name="perfil[antiguedad]" required maxlength="255" value="{{ old('perfil.antiguedad', $perfil['antiguedad'] ?? '') }}" placeholder="Ej. 3 años, 8 meses" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm"></dd></div>
                </dl>
            </section>

            @if ($postulacion->convocatoria->tipo_concurso === 'Cerrada')
                @php($selectedProcesses = (array) old('procesos_solicitados', data_get($postulacion->informacion, 'procesos_solicitados', [])))
                <fieldset class="rounded-lg border border-gray-200 p-4">
                    <legend class="px-2 text-sm font-semibold text-gray-900">Procesos de participación</legend>
                    <p class="mb-3 text-xs leading-5 text-gray-600">Puedes seleccionar hasta dos procesos disponibles. Solo podrás ejercer uno.</p>
                    <div class="space-y-2">
                        @foreach ($postulacion->convocatoria->availableClosedProcesses() as $process)
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="procesos_solicitados[]" value="{{ $process }}"
                                    @checked(in_array($process, $selectedProcesses, true))
                                    class="rounded border-gray-300 text-rose-900 focus:ring-rose-900">
                                <span>{{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] }}</span>
                            </label>
                        @endforeach
                    </div>
                    @foreach ($errors->get('procesos_solicitados') as $error)
                        <p role="alert" class="mt-2 text-sm text-red-700">{{ $error }}</p>
                    @endforeach
                    @foreach ($errors->get('procesos_solicitados.*') as $error)
                        <p role="alert" class="mt-2 text-sm text-red-700">{{ $error }}</p>
                    @endforeach
                </fieldset>
            @endif

            <section>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-lg font-bold text-gray-900">Documentos del expediente</h2>
                    <button type="button" data-clear-pdf-files
                        class="w-fit rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-rose-900">
                        Limpiar PDFs seleccionados
                    </button>
                </div>
                <div class="mt-4 space-y-4">
                    @foreach ($documentos as $key => $documento)
                        @php($documentoActual = $postulacion->documentos->firstWhere('clave', $key))
                        <div class="rounded-lg border border-gray-200 p-4 transition hover:border-gray-300" data-pdf-upload-card>
                            <label for="documento_{{ $key }}" class="block text-sm font-semibold text-gray-900">{{ $documento['label'] }}</label>
                            <p class="mt-1 text-sm text-gray-600">{{ $documento['description'] }}</p>
                            @if ($documentoActual)
                                <a href="{{ route('postulaciones.documento-requerido', [$postulacion, $documentoActual]) }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex text-sm font-semibold text-rose-900 hover:underline">Ver PDF actual</a>
                            @endif
                            <input id="documento_{{ $key }}" type="file" name="documentos[{{ $key }}]" accept="application/pdf,.pdf"
                                data-pdf-input class="sr-only">
                            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                                <label for="documento_{{ $key }}" class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-rose-300 bg-white px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50 focus-within:ring-2 focus-within:ring-rose-900">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4 4 4M5 20h14"/></svg>
                                    Seleccionar PDF reemplazo
                                </label>
                                <div data-pdf-selected class="hidden items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-white" aria-hidden="true"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 10 3 3 7-7"/></svg></span>
                                    <span class="min-w-0 truncate" data-pdf-name></span>
                                </div>
                                <button type="button" data-pdf-remove class="hidden w-fit rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-50">Eliminar archivo seleccionado</button>
                            </div>
                            <p class="mt-1 text-xs text-gray-500">Opcional · PDF de hasta 10 MB. Déjalo vacío para conservar el archivo actual.</p>
                            @foreach ($errors->get('documentos.'.$key) as $error)
                                <p class="mt-1 text-sm text-red-700">{{ $error }}</p>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </section>

            <div>
                <label for="informacion" class="mb-1 block text-sm font-semibold text-gray-700">Información adicional</label>
                <textarea id="informacion" name="informacion" rows="4" maxlength="10000"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-rose-900">{{ old('informacion', data_get($postulacion->informacion, 'texto')) }}</textarea>
            </div>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <a href="{{ route('postulaciones.show', $postulacion) }}" class="rounded-lg border border-gray-300 px-4 py-2.5 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50">Cancelar</a>
                <button type="submit" class="rounded-lg bg-rose-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-rose-800">Guardar cambios y reenviar</button>
            </div>
        </form>
    </section>
@endsection
