@extends('layouts.app')

@section('title', 'Convocatorias - Panel del Dictaminador')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
                <h1 class="text-2xl font-bold text-gray-900">Convocatorias</h1>
                <p class="mt-1 text-sm text-gray-600">Crea, edita, cierra o elimina convocatorias.</p>
            </div>
            <a href="{{ route('admin.convocatorias.create') }}" class="rounded-lg bg-rose-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-rose-800">Nueva convocatoria</a>
        </div>

        @if (session('status'))
            <p role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <form method="GET" action="{{ route('admin.convocatorias.index') }}"
            class="mb-5 grid gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm md:grid-cols-2 xl:grid-cols-6">
            <div class="md:col-span-2 xl:col-span-2">
                <label for="buscar_convocatoria" class="mb-1 block text-xs font-semibold text-gray-600">Buscar</label>
                <input id="buscar_convocatoria" name="buscar" type="search"
                    value="{{ $filters['buscar'] }}"
                    placeholder="Título, número o diagonal"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-900/20">
            </div>
            <div>
                <label for="tipo_concurso_filtro" class="mb-1 block text-xs font-semibold text-gray-600">Tipo de convocatoria</label>
                <select id="tipo_concurso_filtro" name="tipo_concurso" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                    <option value="">Todos</option>
                    @foreach (['Abierta', 'Cerrada'] as $contestType)
                        <option value="{{ $contestType }}" @selected($filters['tipo_concurso'] === $contestType)>{{ $contestType }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="tipo_personal_filtro" class="mb-1 block text-xs font-semibold text-gray-600">Tipo de personal</label>
                <select id="tipo_personal_filtro" name="tipo_personal" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                    <option value="">Todos</option>
                    @foreach (['Docente', 'No docente'] as $personnelType)
                        <option value="{{ $personnelType }}" @selected($filters['tipo_personal'] === $personnelType)>{{ $personnelType }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="estatus_filtro" class="mb-1 block text-xs font-semibold text-gray-600">Estado</label>
                <select id="estatus_filtro" name="estatus" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                    <option value="">Todos</option>
                    @foreach (['Activa', 'Borrador', 'Cerrada'] as $status)
                        <option value="{{ $status }}" @selected($filters['estatus'] === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="orden_convocatoria" class="mb-1 block text-xs font-semibold text-gray-600">Ordenar por</label>
                <select id="orden_convocatoria" name="orden" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                    <option value="reciente" @selected($filters['orden'] === 'reciente')>Más reciente</option>
                    <option value="antigua" @selected($filters['orden'] === 'antigua')>Más antigua</option>
                    <option value="por_vencer" @selected($filters['orden'] === 'por_vencer')>A punto de vencer</option>
                    <option value="publicacion" @selected($filters['orden'] === 'publicacion')>Fecha de publicación</option>
                    <option value="cierre" @selected($filters['orden'] === 'cierre')>Fecha de cierre</option>
                </select>
            </div>
            <div class="flex items-end gap-2 md:col-span-2 xl:col-span-6">
                <button type="submit"
                    class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                    Aplicar filtros
                </button>
                <a href="{{ route('admin.convocatorias.index') }}"
                    class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                    Limpiar
                </a>
            </div>
        </form>

        <div class="space-y-4">
            @forelse ($convocatorias as $convocatoria)
                <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                        <div>
                            <div class="mb-2 flex flex-wrap gap-2">
                                <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-900">{{ $convocatoria->tipo_personal }}</span>
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">{{ $convocatoria->estatus }}</span>
                            </div>
                            <h2 class="text-lg font-bold text-gray-900">{{ $convocatoria->titulo }}</h2>
                            <x-convocatoria-reviewer-deadline :convocatoria="$convocatoria" />
                            <p class="mt-1 text-sm text-gray-600">{{ $convocatoria->tipo_concurso }} · {{ $convocatoria->categoria_nivel }}</p>
                            <p class="mt-2 text-xs text-gray-500">Vigencia: {{ $convocatoria->fecha_inicio->format('d/m/Y') }} – {{ $convocatoria->fecha_fin->format('d/m/Y') }}</p>
                            <p class="mt-1 text-xs text-gray-500">{{ $convocatoria->postulaciones_count }} postulaciones · {{ $convocatoria->pendientes_count }} pendientes</p>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            @if ($convocatoria->estatus !== 'Borrador')
                                <a href="{{ route('admin.convocatorias.preview-pdf', $convocatoria) }}" target="_blank" rel="noopener"
                                    class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-900 hover:bg-rose-50">
                                    Vista previa PDF
                                </a>
                            @endif
                            <a href="{{ route('admin.postulaciones.index', ['convocatoria' => $convocatoria->id]) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Postulantes</a> 
                            <a href="{{ route('admin.convocatorias.edit', $convocatoria) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Editar</a>
                            <form action="{{ route('admin.convocatorias.destroy', $convocatoria) }}" method="POST"
                                data-delete-form
                                data-postulantes-count="{{ $convocatoria->postulaciones_count }}"
                                data-convocatoria-title="{{ $convocatoria->titulo }}">
                                @csrf
                                @method('DELETE')
                                <button type="button" data-delete-open
                                    class="rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                                    Eliminar
                                </button>
                            </form>
                        </div>
                    </div>
                </article>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">Todavía no hay convocatorias.</p>
            @endforelse
        </div>
        <div class="mt-5">{{ $convocatorias->links() }}</div>

        <div data-delete-modal
            class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm"
            role="dialog" aria-modal="true" aria-labelledby="delete-convocatoria-title" aria-hidden="true">
            <div data-delete-modal-panel
                class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl sm:p-6">
                <div class="flex items-start gap-4">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
                        </svg>
                    </div>
                    <div>
                        <h2 id="delete-convocatoria-title" class="text-lg font-bold text-gray-900">Eliminar convocatoria</h2>
                        <p data-delete-modal-message class="mt-2 text-sm leading-6 text-gray-600">
                            ¿Está seguro de eliminar esta convocatoria?
                        </p>
                    </div>
                </div>
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-delete-cancel
                        class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-rose-700">
                        Cancelar
                    </button>
                    <button type="button" data-delete-confirm
                        class="rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-700 focus:ring-offset-2">
                        Sí, eliminar
                    </button>
                </div>
            </div>
        </div>
    </section>
@endsection
