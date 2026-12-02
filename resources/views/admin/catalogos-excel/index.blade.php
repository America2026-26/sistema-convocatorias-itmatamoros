@extends('layouts.app')

@section('title', 'Información complementaria')

@section('content')
    <section class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
                <h1 class="text-2xl font-bold text-gray-900">Información complementaria</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Administra catálogos generales que se utilizan al crear convocatorias y generar reportes.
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

        <div class="grid gap-6 lg:grid-cols-3">
            <!-- <aside class="h-fit rounded-xl border border-rose-200 bg-white p-5 shadow-sm" aria-labelledby="catalog-guide-heading">
                <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Guía PDF</p>
                <h2 id="catalog-guide-heading" class="mt-1 text-lg font-bold text-gray-900">Cómo preparar los Excel</h2>
                <p class="mt-2 text-sm leading-6 text-gray-600">
                    Consulta el instructivo para conocer el formato y los encabezados requeridos para cada catálogo.
                </p>
                @if ($guideAvailable)
                    <a href="{{ route('admin.catalogos-excel.guide') }}"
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

            <div class="space-y-6 lg:col-span-2">
                <section class="grid gap-4 md:grid-cols-2" aria-label="Catálogos vigentes">
                    @foreach ($types as $type => $label)
                        @php($currentFile = $currentFiles->get($type))
                        <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <h2 class="text-lg font-semibold text-gray-900">{{ $label }}</h2>
                            <p class="mt-2 text-sm text-gray-600">
                                {{ number_format($counts[$type] ?? 0) }}
                                {{ str_contains($type, 'plazas') ? 'plazas' : 'salarios' }}
                                disponibles en el catálogo.
                            </p>
                            @if ($currentFile)
                                <p class="mt-3 break-all text-sm text-gray-700">{{ $currentFile->nombre_archivo }}</p>
                                <p class="mt-1 text-xs text-gray-500">
                                    Actualizado {{ $currentFile->created_at->locale('es')->translatedFormat('F Y') }}
                                    · {{ number_format($currentFile->registros_importados) }} filas importadas
                                    @if ($currentFile->publicador)
                                        · {{ $currentFile->publicador->name }}
                                    @endif
                                </p>
                            @else
                                <p class="mt-3 text-sm text-amber-800">Todavía no se ha importado este catálogo.</p>
                            @endif
                        </article>
                    @endforeach
                </section>

                <aside class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm leading-6 text-blue-950">
                    Los catálogos docentes y no docentes se mantienen separados y se relacionan mediante la
                    <strong>CLAVE PRESUPUESTAL</strong>.
                    Al importar una versión nueva, el catálogo vigente se reemplaza y la versión anterior permanece descargable.
                    Las convocatorias guardadas conservan los datos que tenían al publicarse.
                </aside>

                <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="catalog-upload-heading">
                    <div class="border-b border-gray-200 px-5 py-4">
                        <h2 id="catalog-upload-heading" class="text-lg font-semibold text-gray-900">Subir o actualizar catálogos</h2>
                        <p class="mt-1 text-sm text-gray-600">Cada archivo actualiza únicamente el catálogo del tipo de personal indicado.</p>
                    </div>
                    <div class="grid gap-4 p-5 md:grid-cols-2">
                        <form action="{{ route('admin.catalogos-excel.store') }}" method="POST" enctype="multipart/form-data"
                            class="flex flex-col gap-4 rounded-lg border border-gray-200 p-4">
                            @csrf
                            <div>
                                <h3 class="font-semibold text-gray-900">Plazas y su información</h3>
                                <p class="mt-1 text-sm leading-6 text-gray-600">
                                    Se aceptan .xls y .xlsx de hasta 20 MB. Máximo 50,000 filas.
                                </p>
                            </div>
                            <div>
                                <label for="archivo_plazas" class="block text-sm font-semibold text-gray-800">Archivo de plazas</label>
                                <input id="archivo_plazas" name="archivo_plazas" type="file" accept=".xls,.xlsx" required
                                    class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                                <p class="mt-1 text-xs leading-5 text-gray-500">
                                    Requiere los encabezados de plaza, clave presupuestal, categoría, descripción, horarios,
                                    asignaturas y requisitos. La columna PERIODO DE CONTRATACION es opcional en archivos anteriores.
                                </p>
                                @error('archivo_plazas')
                                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                            <a href="{{ asset('ejemplos/plazas_docentes_detalle-v3.xlsx') }}"
                                download="plazas_docentes_detalle-v3.xlsx"
                                class="text-sm font-semibold text-rose-900 underline hover:text-rose-700">
                                Descargar ejemplo de plazas (.xlsx)
                            </a>
                            <button type="submit"
                                class="mt-auto rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                                Importar plazas
                            </button>
                        </form>

                        <form action="{{ route('admin.catalogos-excel.store') }}" method="POST" enctype="multipart/form-data"
                            class="flex flex-col gap-4 rounded-lg border border-gray-200 p-4">
                            @csrf
                            <div>
                                <h3 class="font-semibold text-gray-900">Plazas y su información no docente</h3>
                                <p class="mt-1 text-sm leading-6 text-gray-600">
                                    Se aceptan .xls y .xlsx de hasta 20 MB. Máximo 50,000 filas.
                                </p>
                            </div>
                            <div>
                                <label for="archivo_plazas_no_docentes" class="block text-sm font-semibold text-gray-800">Archivo de plazas no docentes</label>
                                <input id="archivo_plazas_no_docentes" name="archivo_plazas_no_docentes" type="file" accept=".xls,.xlsx" required
                                    class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                                <p class="mt-1 text-xs leading-5 text-gray-500">
                                    Encabezados: CATEGORIA, CLAVE PRESUPUESTAL, DESCRIPCION DE LA PLAZA, GRUPO DEL PUESTO,
                                    HORAS DE LA PLAZA, DIAS DE TRABAJO, HORARIO DE LABORES, ADSCRIPCION,
                                    DEPARTAMENTO DE ADSCRIPCION, ESCOLARIDAD MINIMA, COMPETENCIAS y REQUISITOS DE INGRESO.
                                    PERIODO DE CONTRATACION es opcional.
                                </p>
                                @error('archivo_plazas_no_docentes')
                                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                            <button type="submit"
                                class="mt-auto rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                                Importar plazas no docentes
                            </button>
                        </form>

                        <form action="{{ route('admin.catalogos-excel.store') }}" method="POST" enctype="multipart/form-data"
                            class="flex flex-col gap-4 rounded-lg border border-gray-200 p-4">
                            @csrf
                            <div>
                                <h3 class="font-semibold text-gray-900">Plazas y su sueldo</h3>
                                <p class="mt-1 text-sm leading-6 text-gray-600">
                                    Se aceptan .xls y .xlsx de hasta 20 MB. Máximo 50,000 filas.
                                </p>
                            </div>
                            <div>
                                <label for="archivo_salarios" class="block text-sm font-semibold text-gray-800">Archivo salarial</label>
                                <input id="archivo_salarios" name="archivo_salarios" type="file" accept=".xls,.xlsx" required
                                    class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                                <p class="mt-1 text-xs leading-5 text-gray-500">
                                    Requiere los encabezados CLAVE PRESUPUESTAL y SUELDO MENSUAL; el sueldo debe ser numérico.
                                </p>
                                @error('archivo_salarios')
                                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                            <a href="{{ asset('ejemplos/plazas_sueldos_mensuales.xlsx') }}"
                                download="plazas_sueldos_mensuales.xlsx"
                                class="text-sm font-semibold text-rose-900 underline hover:text-rose-700">
                                Descargar ejemplo salarial (.xlsx)
                            </a>
                            <button type="submit"
                                class="mt-auto rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                                Importar salarios
                            </button>
                        </form>

                        <form action="{{ route('admin.catalogos-excel.store') }}" method="POST" enctype="multipart/form-data"
                            class="flex flex-col gap-4 rounded-lg border border-gray-200 p-4">
                            @csrf
                            <div>
                                <h3 class="font-semibold text-gray-900">Plazas no docentes y su sueldo</h3>
                                <p class="mt-1 text-sm leading-6 text-gray-600">
                                    Se aceptan .xls y .xlsx de hasta 20 MB. Máximo 50,000 filas.
                                </p>
                            </div>
                            <div>
                                <label for="archivo_salarios_no_docentes" class="block text-sm font-semibold text-gray-800">Archivo salarial no docente</label>
                                <input id="archivo_salarios_no_docentes" name="archivo_salarios_no_docentes" type="file" accept=".xls,.xlsx" required
                                    class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                                <p class="mt-1 text-xs leading-5 text-gray-500">
                                    Requiere los encabezados CLAVE PRESUPUESTAL y SUELDO MENSUAL; el sueldo debe ser numérico.
                                </p>
                                @error('archivo_salarios_no_docentes')
                                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                            <button type="submit"
                                class="mt-auto rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                                Importar salarios no docentes
                            </button>
                        </form>
                    </div>
                </section>
            </div>
        </div>

        <details data-catalog-history @if ($history->currentPage() > 1) open @endif
            class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm"
            aria-labelledby="catalog-history-heading">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4">
                <span>
                    <span id="catalog-history-heading" class="block text-lg font-semibold text-gray-900">Historial de archivos importados</span>
                    <span class="mt-1 block text-sm text-gray-600">{{ number_format($history->total()) }} versiones · 5 por página</span>
                </span>
                <span aria-hidden="true" class="text-sm font-semibold text-rose-900">Mostrar u ocultar</span>
            </summary>
            <div class="border-t border-gray-200">
                <div class="overflow-x-auto">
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
                            @forelse ($history as $file)
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-4">{{ $types[$file->tipo] ?? $file->tipo }}</td>
                                    <td class="max-w-xs break-all px-5 py-4">{{ $file->nombre_archivo }}</td>
                                    <td class="whitespace-nowrap px-5 py-4">{{ $file->created_at->format('m/Y') }}</td>
                                    <td class="px-5 py-4">{{ number_format($file->registros_importados) }}</td>
                                    <td class="px-5 py-4">{{ $file->publicador?->name ?? 'Usuario eliminado' }}</td>
                                    <td class="px-5 py-4">
                                        @if ($file->es_actual)
                                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Vigente</span>
                                        @else
                                            <span class="text-xs text-gray-500">Histórico</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <div class="flex justify-end gap-2">
                                            <a href="{{ route('admin.catalogos-excel.xlsx', $file) }}"
                                                class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50">
                                                XLSX
                                            </a>
                                            <a href="{{ route('admin.catalogos-excel.pdf', $file) }}"
                                                class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-900 transition hover:bg-rose-50">
                                                PDF
                                            </a>
                                            <a href="{{ route('admin.catalogos-excel.download', $file) }}"
                                                class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-600 transition hover:bg-gray-50">
                                                Original
                                            </a>
                                            <form action="{{ route('admin.catalogos-excel.destroy', $file) }}" method="POST"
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
                <div class="border-t border-gray-200 px-5 py-4">{{ $history->links() }}</div>
            </div>
        </details>
    </section>
@endsection
