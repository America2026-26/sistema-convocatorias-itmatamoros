@extends('layouts.app')

@section('title', 'Archivos Excel de convocatoria')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6">
            <x-back-button href="{{ route('admin.convocatorias.index') }}" label="Volver a convocatorias" />
            <h1 class="text-2xl font-bold text-gray-900">Archivos Excel</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $convocatoria->titulo }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $convocatoria->tipo_concurso }} · {{ $convocatoria->tipo_personal }}</p>
        </div>

        @if (session('status'))
            <p role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="mb-6 grid gap-4 md:grid-cols-2">
            @foreach ($types as $type => $label)
                @php($currentFile = $currentFiles->get($type))
                <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h2 class="text-lg font-semibold text-gray-900">{{ $label }}</h2>
                    @if ($currentFile)
                        <p class="mt-3 break-all text-sm text-gray-700">{{ $currentFile->nombre_archivo }}</p>
                        <p class="mt-1 text-xs text-gray-500">
                            Publicado {{ $currentFile->created_at->format('m/Y') }}
                            @if ($currentFile->publicador)
                                por {{ $currentFile->publicador->name }}
                            @endif
                        </p>
                        <a href="{{ route('admin.convocatorias.excels.download', [$convocatoria, $currentFile]) }}"
                            class="mt-4 inline-flex rounded-lg bg-rose-900 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800">
                            Descargar Excel vigente
                        </a>
                    @else
                        <p class="mt-3 text-sm text-gray-500">Aún no se ha publicado un archivo.</p>
                    @endif
                </article>
            @endforeach
        </div>

        <form action="{{ route('admin.convocatorias.excels.store', $convocatoria) }}" method="POST" enctype="multipart/form-data"
            class="mb-8 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf
            <h2 class="text-lg font-semibold text-gray-900">Publicar o actualizar archivos</h2>
            <p class="mt-1 text-sm text-gray-600">Puedes subir uno o ambos archivos. Se aceptan Excel .xls y .xlsx de hasta 20 MB.</p>

            <div class="mt-5 grid gap-5 md:grid-cols-2">
                <label class="block text-sm font-medium text-gray-700">
                    Información salarial por plaza
                    <input type="file" name="archivo_salarios" accept=".xls,.xlsx"
                        class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                </label>
                <label class="block text-sm font-medium text-gray-700">
                    Información de plazas
                    <input type="file" name="archivo_plazas" accept=".xls,.xlsx"
                        class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2">
                </label>
            </div>

            <p class="mt-4 text-xs leading-5 text-gray-500">Los archivos se guardan de forma privada; sus filas no se importan al formulario ni se muestran en la vista pública.</p>
            <button type="submit" class="mt-5 rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-800">
                Publicar archivos
            </button>
        </form>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Historial de archivos</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Tipo</th>
                            <th class="px-5 py-3 font-semibold">Archivo</th>
                            <th class="px-5 py-3 font-semibold">Publicado</th>
                            <th class="px-5 py-3 font-semibold">Publicado por</th>
                            <th class="px-5 py-3 font-semibold">Estado</th>
                            <th class="px-5 py-3 font-semibold">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-gray-700">
                        @forelse ($history as $file)
                            <tr>
                                <td class="px-5 py-4">{{ $types[$file->tipo] ?? $file->tipo }}</td>
                                <td class="max-w-xs break-all px-5 py-4">{{ $file->nombre_archivo }}</td>
                                <td class="whitespace-nowrap px-5 py-4">{{ $file->created_at->format('m/Y') }}</td>
                                <td class="px-5 py-4">{{ $file->publicador?->name ?? 'Usuario eliminado' }}</td>
                                <td class="px-5 py-4">
                                    @if ($file->es_actual)
                                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Vigente</span>
                                    @else
                                        <span class="text-xs text-gray-500">Histórico</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <a href="{{ route('admin.convocatorias.excels.download', [$convocatoria, $file]) }}"
                                        class="font-semibold text-rose-900 hover:underline">Descargar</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-gray-500">Todavía no hay archivos Excel publicados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-5 py-4">{{ $history->links() }}</div>
        </section>
    </section>
@endsection
