@extends('layouts.app')

@section('title', $convocatoria->titulo.' - Convocatorias ITM')

@section('content')
    @php($details = $convocatoria->detalles_especificos ?? [])

    <section class="mx-auto w-full max-w-5xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-center gap-3">
            <x-back-button href="{{ route('home') }}#convocatorias" label="Volver a convocatorias" />
            <p class="text-sm font-medium text-slate-500">Bases de la convocatoria</p>
        </div>

        @if (session('status'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </p>
        @endif
        @if ($errors->has('convocatoria'))
            <p role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ $errors->first('convocatoria') }}
            </p>
        @endif

        @if ($convocatoria->tipo_personal === 'Docente' && $convocatoria->tipo_concurso === 'Abierta')
            @include('convocatorias.templates.docente-abierta', [
                'convocatoria' => $convocatoria,
                'details' => $details,
                'postulacionExistente' => $postulacionExistente,
            ])
        @else
            <article class="overflow-hidden border border-slate-300 bg-white shadow-lg shadow-slate-900/5">
            <header class="border-b-[3px] border-rose-900 px-5 py-7 text-center sm:px-8">
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-rose-900 sm:text-sm">
                    Sistema de Convocatorias · {{ $details['instituto'] ?? 'Instituto Tecnológico' }}
                </p>
                <p class="mt-2 text-[11px] font-semibold uppercase tracking-wide text-amber-800 sm:text-xs">
                    Información oficial para las personas aspirantes
                </p>
                <h1 class="mt-5 text-lg font-bold uppercase leading-snug text-slate-900 sm:text-2xl">
                    Convocatoria {{ strtolower($convocatoria->tipo_concurso) }}
                    {{ $convocatoria->tipo_concurso === 'Abierta' ? '· Necesidades académicas' : '· Promoción, compactación y regularización' }}
                </h1>
                <p class="mt-2 break-words text-base font-semibold text-slate-700 sm:text-lg">
                    {{ $convocatoria->titulo }}
                </p>
                <div class="mt-4 flex flex-wrap items-center justify-center gap-2 text-xs">
                    <span class="border border-slate-300 bg-slate-100 px-3 py-1 font-semibold text-slate-700">
                        Personal {{ $convocatoria->tipo_personal }}
                    </span>
                    <span @class([
                        'px-3 py-1 font-semibold',
                        'bg-emerald-100 text-emerald-900' => $convocatoria->estatus === 'Activa',
                        'bg-slate-200 text-slate-700' => $convocatoria->estatus !== 'Activa',
                    ])>
                        {{ $convocatoria->estatus }}
                    </span>
                    @if ($convocatoria->categoria_nivel)
                        <span class="border border-slate-300 bg-white px-3 py-1 font-medium text-slate-700">
                            {{ $convocatoria->categoria_nivel }}
                        </span>
                    @endif
                </div>
            </header>

            <dl class="grid grid-cols-1 divide-y divide-slate-200 bg-slate-50 text-sm sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-3 px-4 py-3 sm:border-b sm:border-slate-200">
                    <dt class="font-bold text-slate-700">Número</dt>
                    <dd class="break-words text-slate-600">{{ $details['numero_convocatoria'] ?? 'Pendiente de asignar' }}</dd>
                </div>
                <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-3 px-4 py-3 sm:border-b sm:border-slate-200">
                    <dt class="font-bold text-slate-700">Lugar y fecha</dt>
                    <dd class="break-words text-slate-600">
                        {{ $details['lugar_emision'] ?? 'Pendiente' }},
                        {{ isset($details['fecha_emision']) ? \Carbon\Carbon::parse($details['fecha_emision'])->format('d/m/Y') : 'Pendiente' }}
                    </dd>
                </div>
                <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-3 px-4 py-3">
                    <dt class="font-bold text-slate-700">Instituto o centro</dt>
                    <dd class="break-words text-slate-600">{{ $details['instituto'] ?? 'Pendiente' }}</dd>
                </div>
                <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-3 px-4 py-3 sm:border-l sm:border-slate-200">
                    <dt class="font-bold text-slate-700">Recepción</dt>
                    <dd class="text-slate-600">
                        {{ $convocatoria->fecha_inicio->format('d/m/Y') }} al {{ $convocatoria->fecha_fin->format('d/m/Y') }}
                    </dd>
                </div>
            </dl>

            <div class="space-y-6 p-4 sm:p-6 lg:p-8">
                @include('convocatorias._details', ['convocatoria' => $convocatoria, 'printLike' => true])

                <footer class="flex flex-col gap-4 border-t border-slate-300 pt-5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        @if ($postulacionExistente)
                            <p class="border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                                Ya enviaste una postulación a esta convocatoria.
                                <a href="{{ route('postulaciones.show', $postulacionExistente) }}" class="font-semibold underline">Ver expediente enviado</a>
                            </p>
                        @elseif (! $convocatoria->isOpen())
                            <p class="border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">Esta convocatoria no está recibiendo postulaciones actualmente.</p>
                        @elseif (auth()->check() && auth()->user()->role === \App\Models\User::ROLE_USER)
                            <a href="{{ route('postulaciones.create', $convocatoria) }}" class="inline-flex w-full justify-center rounded-md bg-rose-900 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2 sm:w-auto">Postularme</a>
                        @elseif (! auth()->check())
                            <p class="text-sm text-slate-600">
                                <a href="{{ route('login') }}" class="font-semibold text-rose-900 hover:underline">Inicia sesión</a>
                                o <a href="{{ route('register') }}" class="font-semibold text-rose-900 hover:underline">crea una cuenta</a> para postularte.
                            </p>
                        @else
                            <p class="text-sm text-slate-600">Las cuentas de dictaminador y administrador no pueden presentar postulaciones.</p>
                        @endif
                    </div>

                    @if ($convocatoria->tipo_personal === 'Docente')
                        <a href="{{ route('convocatorias.pdf', $convocatoria) }}"
                            class="inline-flex w-full shrink-0 items-center justify-center border border-rose-900 px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2 sm:w-auto">
                            Descargar convocatoria en PDF
                        </a>
                        
                    @endif
                </footer>
            </div>
            </article>
        @endif
    </section>
@endsection
