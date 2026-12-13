@extends('layouts.app')

@section('title', 'Información complementaria')

@section('content')
    <section class="mx-auto max-w-[96rem] space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header>
            <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
            <h1 class="mt-4 text-2xl font-bold text-gray-900">Información complementaria</h1>
            <p class="mt-1 text-sm text-gray-600">
                Consulta, edita e importa los catálogos utilizados por el sistema.
            </p>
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

        @php
            $catalogCards = [
                [
                    'tipo' => \App\Models\CatalogoExcel::TYPE_POSITIONS,
                    'titulo' => 'Información Personal Docente',
                    'input' => 'archivo_plazas',
                    'plantilla' => 'ejemplos/informacion_personal_docente.xlsx',
                    'plantilla_descarga' => 'informacion_personal_docente.xlsx',
                    'descripcion' => 'Plazas docentes, datos personales y alternativas.',
                ],
                [
                    'tipo' => \App\Models\CatalogoExcel::TYPE_NON_TEACHING_POSITIONS,
                    'titulo' => 'Información Personal No Docente',
                    'input' => 'archivo_plazas_no_docentes',
                    'plantilla' => 'ejemplos/informacion_personal_docente.xlsx',
                    'plantilla_descarga' => 'informacion_personal_no_docente.xlsx',
                    'descripcion' => 'Plazas no docentes, datos personales y alternativas.',
                ],
                [
                    'tipo' => \App\Models\CatalogoExcel::TYPE_SALARIES,
                    'titulo' => 'Plazas y su sueldo',
                    'input' => 'archivo_salarios',
                    'plantilla' => 'ejemplos/plazas_sueldos_mensuales.xlsx',
                    'plantilla_descarga' => 'plazas_sueldos_mensuales.xlsx',
                    'descripcion' => 'Sueldos mensuales de plazas docentes.',
                ],
                [
                    'tipo' => \App\Models\CatalogoExcel::TYPE_NON_TEACHING_SALARIES,
                    'titulo' => 'Plazas no docentes y su sueldo',
                    'input' => 'archivo_salarios_no_docentes',
                    'plantilla' => 'ejemplos/plazas_sueldos_no_docentes_mensuales.xlsx',
                    'plantilla_descarga' => 'plazas_sueldos_no_docentes_mensuales.xlsx',
                    'descripcion' => 'Sueldos y despensas mensuales no docentes.',
                ],
            ];
        @endphp

        <section aria-label="Catálogos vigentes" class="grid gap-5 xl:grid-cols-2">
            @foreach ($catalogCards as $card)
                @php($archivoActual = $archivosActuales->get($card['tipo']))
                <article
                    data-catalog-card
                    data-catalog-type="{{ $card['tipo'] }}"
                    class="min-w-0 rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-100 p-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <h2 class="text-lg font-bold text-gray-950">{{ $card['titulo'] }}</h2>
                                <p class="mt-1 text-sm text-gray-600">{{ $card['descripcion'] }}</p>
                            </div>
                            @if ($archivoActual)
                                <span class="w-fit shrink-0 rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-900">
                                    Vigente
                                </span>
                            @else
                                <span class="w-fit shrink-0 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-900">
                                    Sin importar
                                </span>
                            @endif
                        </div>

                        @if ($archivoActual)
                            <div class="mt-4 rounded-xl bg-slate-50 p-4">
                                <p class="break-all text-sm font-medium text-gray-800">{{ $archivoActual->nombre_archivo }}</p>
                                <p class="mt-1 text-xs text-gray-500">
                                    Actualizado {{ $archivoActual->created_at->locale('es')->translatedFormat('F Y') }}
                                    · {{ number_format($archivoActual->registros_importados) }} filas
                                    @if ($archivoActual->publicador)
                                        · {{ $archivoActual->publicador->name }}
                                    @endif
                                </p>
                            </div>
                        @else
                            <p class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                                Todavía no se ha importado este catálogo.
                            </p>
                        @endif
                    </div>

                    <div class="p-5">
                        <div class="grid gap-3 sm:grid-cols-2">
                            @if ($archivoActual)
                                                <a href="{{ route('admin.catalogos-excel.open-excel', $archivoActual) }}" target="_blank"
                                    class="inline-flex items-center justify-center rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-900 transition hover:bg-emerald-100">
                                                    Abrir en OneDrive / Excel
                                                </a>
                            @else
                                <span class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-gray-50 px-4 py-2.5 text-sm font-semibold text-gray-400">
                                    Sin Excel para mostrar
                                </span>
                            @endif

                            <a href="{{ asset($card['plantilla']) }}"
                                download="{{ $card['plantilla_descarga'] }}"
                                class="inline-flex items-center justify-center rounded-lg border border-rose-200 bg-white px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50">
                                Descargar plantilla
                            </a>
                        </div>

                        <form action="{{ route('admin.catalogos-excel.store') }}" method="POST"
                            enctype="multipart/form-data" data-async-page-update
                            class="mt-4 rounded-xl border border-gray-200 bg-gray-50 p-4">
                            @csrf
                            <label for="{{ $card['input'] }}" class="block text-sm font-semibold text-gray-800">
                                Reemplazar con un nuevo Excel
                            </label>
                            <div data-office-upload-card class="mt-2">
                                <input id="{{ $card['input'] }}" name="{{ $card['input'] }}" type="file"
                                    accept=".xls,.xlsx" required data-office-file-input class="sr-only">
                                <label for="{{ $card['input'] }}"
                                    class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed border-rose-300 bg-white px-4 py-3 text-sm font-semibold text-rose-900 transition hover:border-rose-400 hover:bg-rose-50">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4 4 4M5 20h14"/>
                                    </svg>
                                    Seleccionar archivo Excel
                                </label>
                                <div data-office-selected class="mt-2 hidden items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white">✓</span>
                                        <span class="truncate" data-office-file-name></span>
                                    </span>
                                    <button type="button" data-office-remove class="shrink-0 text-xs font-bold text-red-700">Eliminar</button>
                                </div>
                            </div>
                            @error($card['input'])
                                <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                            <button type="submit"
                                class="mt-3 w-full rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                                Importar y reemplazar
                            </button>
                        </form>
                    </div>

                </article>
            @endforeach
        </section>

        <details data-catalog-history @if ($historial->currentPage() > 1) open @endif
            class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm"
            aria-labelledby="catalog-history-heading">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4">
                <span>
                    <span id="catalog-history-heading" class="block text-lg font-semibold text-gray-900">Historial de archivos importados</span>
                    <span class="mt-1 block text-sm text-gray-600">{{ number_format($historial->total()) }} versiones · 5 por página</span>
                </span>
                <span class="text-sm font-semibold text-rose-900">Mostrar u ocultar</span>
            </summary>
            <div class="overflow-x-auto border-t border-gray-200">
                <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Catálogo</th>
                            <th class="px-5 py-3 font-semibold">Archivo</th>
                            <th class="px-5 py-3 font-semibold">Año y mes</th>
                            <th class="px-5 py-3 font-semibold">Filas</th>
                            <th class="px-5 py-3 font-semibold">Publicado por</th>
                            <th class="px-5 py-3 font-semibold">Estado</th>
                            <th class="px-5 py-3 text-right font-semibold">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-gray-700">
                        @forelse ($historial as $archivo)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-4">{{ $tipos[$archivo->tipo] ?? $archivo->tipo }}</td>
                                <td class="max-w-xs break-all px-5 py-4">{{ $archivo->nombre_archivo }}</td>
                                <td class="whitespace-nowrap px-5 py-4">{{ $archivo->created_at->format('m/Y') }}</td>
                                <td class="px-5 py-4">{{ number_format($archivo->registros_importados) }}</td>
                                <td class="px-5 py-4">{{ $archivo->publicador?->name ?? 'Usuario eliminado' }}</td>
                                <td class="px-5 py-4">
                                    @if ($archivo->es_actual)
                                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Vigente</span>
                                    @else
                                        <span class="text-xs text-gray-500">Histórico</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.catalogos-excel.xlsx', $archivo) }}"
                                            class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50">XLSX</a>
                                        <a href="{{ route('admin.catalogos-excel.pdf', $archivo) }}"
                                            class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-900 transition hover:bg-rose-50">PDF</a>
                                        <a href="{{ route('admin.catalogos-excel.download', $archivo) }}"
                                            class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-600 transition hover:bg-gray-50">Original</a>
                                        <form action="{{ route('admin.catalogos-excel.destroy', $archivo) }}" method="POST"
                                            data-async-page-update
                                            onsubmit="return confirm('¿Eliminar esta versión? Si está vigente, también se retirarán sus datos del catálogo en uso.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-50">
                                                Eliminar
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-8 text-center text-gray-500">Aún no se han importado archivos Excel.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-5 py-4">{{ $historial->links() }}</div>
        </details>
    </section>
@endsection
