@extends('layouts.app')

@section('title', 'Plantillas de convocatorias')

@section('content')
    <section class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
                <h1 class="text-2xl font-bold text-gray-900">Plantillas de convocatorias</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Publica una plantilla DOCX abierta o cerrada y conserva cada versión en el historial.
                </p>
            </div>
            <button type="button" data-template-dialog-open
                class="inline-flex items-center justify-center rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                Publicar plantilla DOCX
            </button>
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

        <aside class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
            Los archivos DOCX se almacenan de forma privada y se pueden descargar desde el historial.
            Las plantillas actuales del sistema ofrecen un PDF de muestra; la conversión de las nuevas plantillas
            DOCX se habilitará posteriormente.
        </aside>

        <section class="grid gap-4 sm:grid-cols-2" aria-label="Plantillas activas">
            @foreach ($tipos as $tipo)
                @php($plantillaActual = $plantillasActualesPorTipo->get($tipo))
                <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Plantilla activa</p>
                    <h2 class="mt-1 text-lg font-bold text-gray-900">Convocatoria {{ strtolower($tipo) }}</h2>
                    @if ($plantillaActual)
                        <p class="mt-2 text-sm text-gray-600">
                            {{ $plantillaActual->isSystemTemplate() ? 'Formato actual integrado en el sistema.' : $plantillaActual->archivo_nombre }}
                        </p>
                        <p class="mt-1 text-xs text-gray-500">
                            @if ($plantillaActual->isSystemTemplate())
                                Formato heredado · PDF disponible
                            @else
                                Publicada {{ $plantillaActual->created_at->locale('es')->translatedFormat('F Y') }}
                            @endif
                        </p>
                    @else
                        <p class="mt-2 text-sm text-gray-600">No hay una plantilla publicada para este tipo.</p>
                    @endif
                </article>
            @endforeach
        </section>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="template-history-heading">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 id="template-history-heading" class="text-lg font-bold text-gray-900">Historial de plantillas</h2>
                <p class="mt-1 text-sm text-gray-600">Las versiones anteriores se conservan al publicar una actualización.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                        <tr>
                            <th scope="col" class="px-5 py-3">Tipo</th>
                            <th scope="col" class="px-5 py-3">Archivo</th>
                            <th scope="col" class="px-5 py-3">Año y mes</th>
                            <th scope="col" class="px-5 py-3">Publicado por</th>
                            <th scope="col" class="px-5 py-3">Estado</th>
                            <th scope="col" class="px-5 py-3 text-right">Descargas</th>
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
                                            <a href="{{ route('admin.convocatoria-plantillas.docx', $plantilla) }}"
                                                class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50">
                                                DOCX
                                            </a>
                                            <span aria-label="La conversión PDF estará disponible posteriormente"
                                                class="cursor-not-allowed rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-400">
                                                PDF pendiente
                                            </span>
                                        @else
                                            <a href="{{ route('admin.convocatoria-plantillas.pdf', $plantilla) }}"
                                                class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-900 transition hover:bg-rose-50">
                                                PDF de muestra
                                            </a>
                                            <span class="cursor-not-allowed rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-400"
                                                aria-label="No existe archivo DOCX para esta plantilla heredada">
                                                DOCX no disponible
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
        </section>

        <dialog data-template-dialog
            @if ($errors->has('documento') || $errors->has('tipo_concurso')) data-template-dialog-open-on-load @endif
            aria-labelledby="template-dialog-title"
            class="fixed left-1/2 top-1/2 m-0 w-[min(34rem,calc(100vw-2rem))] max-h-[calc(100dvh-2rem)] max-w-none -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl border border-gray-200 bg-white p-0 text-gray-900 shadow-2xl backdrop:bg-gray-950/50">
            <div class="flex items-start justify-between gap-4 border-b border-gray-200 p-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Publicación de plantilla</p>
                    <h2 id="template-dialog-title" class="mt-1 text-lg font-bold">Subir documento DOCX</h2>
                </div>
                <button type="button" data-template-dialog-close aria-label="Cerrar ventana"
                    class="inline-flex size-9 shrink-0 items-center justify-center rounded-full text-gray-500 transition hover:bg-gray-100 hover:text-gray-900">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="m6 6 12 12M18 6 6 18" stroke-linecap="round" stroke-width="2" />
                    </svg>
                </button>
            </div>
            <form action="{{ route('admin.convocatoria-plantillas.store') }}" method="POST" enctype="multipart/form-data"
                class="space-y-5 p-5">
                @csrf
                <div>
                    <label for="tipo_concurso" class="mb-1.5 block text-sm font-semibold text-gray-800">Tipo de convocatoria</label>
                    <select id="tipo_concurso" name="tipo_concurso" required
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-700/20">
                        <option value="">Selecciona el tipo</option>
                        @foreach ($tipos as $tipo)
                            <option value="{{ $tipo }}" @selected(old('tipo_concurso') === $tipo)>{{ $tipo }}</option>
                        @endforeach
                    </select>
                    @error('tipo_concurso')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="documento" class="mb-1.5 block text-sm font-semibold text-gray-800">Plantilla DOCX</label>
                    <input id="documento" name="documento" type="file" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required
                        class="block w-full rounded-lg border border-gray-300 bg-white text-sm text-gray-700 file:mr-4 file:border-0 file:bg-gray-100 file:px-4 file:py-2.5 file:font-semibold file:text-gray-800">
                    <p class="mt-1 text-xs text-gray-500">Solo documentos DOCX, máximo 20 MB.</p>
                    @error('documento')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
                <p class="rounded-lg bg-gray-50 p-3 text-sm leading-6 text-gray-600">
                    Al publicar, esta versión quedará activa. La plantilla anterior se conservará en el historial.
                </p>
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-template-dialog-close
                        class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                        Cancelar
                    </button>
                    <button type="submit"
                        class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                        Publicar plantilla
                    </button>
                </div>
            </form>
        </dialog>
    </section>
@endsection
