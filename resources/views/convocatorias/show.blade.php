@extends('layouts.app')

@section('title', $convocatoria->titulo.' - Convocatorias ITM')

@section('content')
    <section class="mx-auto w-full max-w-[96rem] space-y-5 px-4 py-6 sm:px-6 lg:px-8 xl:px-10">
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

        <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-900/5">
            @php($isActive = $convocatoria->estatus === 'Activa')
            <header class="relative overflow-hidden bg-gradient-to-br from-rose-950 via-rose-900 to-rose-800 px-5 py-7 text-white sm:px-8 sm:py-9 lg:px-10">
                <span aria-hidden="true" class="pointer-events-none absolute -right-20 -top-32 h-80 w-80 rounded-full border border-white/10"></span>
                <span aria-hidden="true" class="pointer-events-none absolute -bottom-40 right-1/4 h-64 w-64 rounded-full border border-white/10"></span>
                <div class="relative">
                    <div class="flex flex-wrap gap-2">
                        <span class="rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold">
                            Personal {{ $convocatoria->tipo_personal }}
                        </span>
                        <span @class([
                            'rounded-full px-3 py-1 text-xs font-semibold',
                            'bg-emerald-100 text-emerald-900' => $isActive,
                            'bg-white/15 text-white' => ! $isActive,
                        ])>
                            {{ $convocatoria->estatus }}
                        </span>
                    </div>
                    <h1 class="mt-4 max-w-5xl break-words text-3xl font-bold tracking-tight sm:text-4xl lg:text-5xl">
                        {{ $convocatoria->titulo }}
                    </h1>
                    <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-rose-100 sm:text-base">
                        <span>{{ $convocatoria->tipo_concurso }}</span>
                        @if ($convocatoria->categoria_nivel)
                            <span aria-hidden="true" class="text-white/50">•</span>
                            <span>{{ $convocatoria->categoria_nivel }}</span>
                        @endif
                    </div>
                </div>
            </header>

            <div class="space-y-8 p-4 sm:p-6 lg:p-8 xl:p-10">
                @include('convocatorias._details', ['convocatoria' => $convocatoria])

                <footer class="flex flex-col gap-4 border-t border-slate-200 pt-6 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0">
                        @if ($postulacionExistente)
                            <p class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                                Ya enviaste una postulación a esta convocatoria.
                                <a href="{{ route('postulaciones.show', $postulacionExistente) }}" class="font-semibold underline">Ver expediente enviado</a>
                            </p>
                        @elseif (! $convocatoria->isOpen())
                            <p class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">Esta convocatoria no está recibiendo postulaciones actualmente.</p>
                        @elseif (auth()->check() && auth()->user()->role === \App\Models\User::ROLE_USER)
                            <a href="{{ route('postulaciones.create', $convocatoria) }}" class="inline-flex w-full justify-center rounded-lg bg-rose-900 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2 sm:w-auto">Postularme</a>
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
                            class="inline-flex w-full shrink-0 items-center justify-center rounded-lg border border-rose-900 px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2 sm:w-auto">
                            Descargar borrador PDF
                        </a>
                    @endif
                </footer>
            </div>
        </article>
    </section>
@endsection
