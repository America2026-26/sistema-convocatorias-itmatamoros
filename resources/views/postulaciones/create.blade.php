@extends('layouts.app')

@section('title', 'Postularme - '.$convocatoria->titulo)

@section('content')
    <section class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('convocatorias.show', $convocatoria) }}" label="Volver a la convocatoria" />

        <div class="mt-4">
            <h1 class="text-2xl font-bold text-gray-900">Documentación para postular</h1>
            <p class="mt-1 text-sm text-gray-600">
                {{ $convocatoria->titulo }} · {{ $convocatoria->tipo_personal }} · Concurso {{ strtolower($convocatoria->tipo_concurso) }}
            </p>
            <p class="mt-1 text-xs text-gray-500">
                Adjunta un archivo PDF por cada requisito (máximo 10 MB por archivo).
            </p>
        </div>

        <form action="{{ route('postulaciones.store', $convocatoria) }}" method="POST" enctype="multipart/form-data" data-async-page-update class="mt-6 space-y-5 rounded-lg border border-gray-200 bg-white p-6">
            @csrf

            @if ($errors->any())
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @php
                $fullName = trim(collect([
                    auth()->user()->nombre,
                    auth()->user()->apellido_paterno,
                    auth()->user()->apellido_materno,
                ])->filter()->implode(' ')) ?: auth()->user()->name;
            @endphp
            <section class="rounded-xl border border-rose-100 bg-rose-50/40 p-4 sm:p-5">
                <div>
                    <h2 class="text-base font-bold text-gray-900">Datos de identificación para esta postulación</h2>
                    <p class="mt-1 text-sm text-gray-600">Confirma la información que se entregará junto con tu expediente. Puedes corregir estos datos para esta convocatoria sin cambiar tu perfil.</p>
                </div>
                <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Nombre completo</dt>
                        <dd class="mt-1"><input type="text" name="perfil[nombre_completo]" required maxlength="255" value="{{ old('perfil.nombre_completo', $fullName) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-900/20"></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Clave presupuestal</dt>
                        <dd class="mt-1"><input type="text" name="perfil[clave_presupuestal]" required maxlength="100" value="{{ old('perfil.clave_presupuestal', auth()->user()->clave_presupuestal ?? auth()->user()->plaza_jornada) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-900/20"></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Diagonal</dt>
                        <dd class="mt-1"><input type="text" name="perfil[diagonal]" required maxlength="100" value="{{ old('perfil.diagonal', auth()->user()->diagonal) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-900/20"></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Correo electrónico</dt>
                        <dd class="mt-1"><input type="email" name="perfil[email]" required maxlength="255" value="{{ old('perfil.email', auth()->user()->email) }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-900/20"></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Antigüedad</dt>
                        <dd class="mt-1"><input type="text" name="perfil[antiguedad]" required maxlength="255" value="{{ old('perfil.antiguedad') }}" placeholder="Ej. 3 años, 8 meses" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-900/20"></dd>
                    </div>
                </dl>
            </section>

            @if ($convocatoria->tipo_concurso === 'Cerrada')
                @php($selectedProcesses = (array) old('procesos_solicitados', []))
                <fieldset class="rounded-lg border border-gray-200 p-4">
                    <legend class="px-2 text-sm font-semibold text-gray-900">Procesos de participación</legend>
                    <p class="mb-3 text-xs leading-5 text-gray-600">Puedes seleccionar hasta dos procesos disponibles. Solo podrás ejercer uno.</p>
                    <div class="space-y-2">
                        @foreach ($convocatoria->availableClosedProcesses() as $process)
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

            <section class="space-y-3">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-base font-bold text-gray-900">Documentos solicitados</h2>
                    <button type="button" data-clear-pdf-files
                        class="w-fit rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-rose-900">
                        Limpiar todos los PDF
                    </button>
                </div>

                <div class="space-y-3">
                    @foreach ($documentos as $key => $documento)
                        <div class="rounded-lg border border-gray-200 p-4 transition hover:border-gray-300" data-pdf-upload-card>
                            <label for="documento_{{ $key }}" class="block text-sm font-semibold text-gray-900">
                                {{ $documento['label'] }} <span class="text-red-700">*</span>
                            </label>
                            <p class="mt-1 text-xs text-gray-600">{{ $documento['description'] }}</p>
                            <input
                                id="documento_{{ $key }}"
                                type="file"
                                name="documentos[{{ $key }}]"
                                accept="application/pdf,.pdf"
                                required
                                data-pdf-input
                                class="sr-only"
                            >
                            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                                <label for="documento_{{ $key }}"
                                    class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-rose-300 bg-white px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50 focus-within:ring-2 focus-within:ring-rose-900">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4 4 4M5 20h14"/>
                                    </svg>
                                    Seleccionar PDF
                                </label>
                                <div data-pdf-selected class="hidden items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-white" aria-hidden="true">
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 10 3 3 7-7"/>
                                        </svg>
                                    </span>
                                    <span class="min-w-0 truncate" data-pdf-name></span>
                                </div>
                                <button type="button" data-pdf-remove
                                    class="hidden w-fit rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-50">
                                    Eliminar archivo
                                </button>
                            </div>
                            @foreach ($errors->get('documentos.'.$key) as $error)
                                <p class="mt-1 text-xs text-red-700">{{ $error }}</p>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </section>

            <div>
                <label for="informacion" class="mb-1 block text-sm font-semibold text-gray-700">
                    Información adicional (opcional)
                </label>
                <textarea
                    id="informacion"
                    name="informacion"
                    rows="4"
                    maxlength="10000"
                    placeholder="Agrega información que quieras compartir con el comité."
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:border-rose-800 focus:outline-none"
                >{{ old('informacion') }}</textarea>
            </div>

            <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                <a
                    href="{{ route('convocatorias.show', $convocatoria) }}"
                    class="rounded-lg border border-gray-300 px-4 py-2 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Cancelar
                </a>
                <button
                    type="submit"
                    class="rounded-lg bg-rose-900 px-5 py-2 text-sm font-semibold text-white hover:bg-rose-800"
                >
                    Enviar documentación
                </button>
            </div>
        </form>
    </section>
@endsection