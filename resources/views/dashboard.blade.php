@extends('layouts.app')

@section('title', 'Panel del Aspirante - Sistema de Convocatorias ITM')

@section('content')
    <section class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-6 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-rose-900">Panel del aspirante</p>
                <h1 class="mt-1 text-2xl font-bold text-gray-950">Hola, {{ auth()->user()->name }}</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Consulta convocatorias, revisa el estado de tus postulaciones y consulta tus notificaciones.
                </p>
            </div>
            <nav aria-label="Acciones del aspirante" class="flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('home') }}#convocatorias" class="rounded-lg bg-rose-900 px-4 py-2 text-center text-sm font-semibold text-white hover:bg-rose-800">
                    Ver convocatorias
                </a>
                <a href="{{ route('postulaciones.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    Mis postulaciones
                </a>
            </nav>
        </header>

        @if (session('status'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-900">
                {{ session('status') }}
            </p>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <article class="rounded-xl border border-gray-200 bg-white p-5">
                <p class="text-sm font-medium text-gray-600">Mis postulaciones</p>
                <p class="mt-2 text-3xl font-bold text-gray-950">{{ number_format($postulaciones->count()) }}</p>
                <p class="mt-1 text-xs text-gray-500">Expedientes enviados</p>
            </article>
            <article class="rounded-xl border border-gray-200 bg-white p-5">
                <p class="text-sm font-medium text-gray-600">Notificaciones nuevas</p>
                <p class="mt-2 text-3xl font-bold text-gray-950">{{ number_format($unreadNotificationsCount) }}</p>
                <a href="{{ route('notifications.index') }}" class="mt-1 inline-block text-xs font-semibold text-rose-900 hover:underline">
                    Consultar notificaciones
                </a>
            </article>
        </div>

        @if (auth()->user()->tipo_usuario === 'aspirante_docente')
            @php
                $teachingPositionsByLevel = [];

                foreach (\App\Models\Convocatoria::TEACHING_POSITIONS as $code => $description) {
                    [$level, $schedule] = explode(' · ', $description, 2);
                    $teachingPositionsByLevel[$level][$code] = $schedule;
                }
            @endphp

            <section class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 sm:p-6"
                aria-labelledby="teaching-plazas-heading">
                <header>
                    <h2 id="teaching-plazas-heading" class="text-lg font-bold text-gray-950">Estado de plazas docentes</h2>
                    <p class="mt-1 text-sm text-gray-600">Plazas agrupadas por nivel y jornada. Su estado refleja las convocatorias vigentes y la ocupación actual.</p>
                </header>

                <div class="space-y-4">
                    @foreach ($teachingPositionsByLevel as $level => $positions)
                        <section class="space-y-2" aria-label="{{ $level }}">
                            <h3 class="text-sm font-bold text-gray-800">{{ $level }}</h3>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                @foreach ($positions as $code => $schedule)
                                    <div class="flex items-center justify-between gap-3 rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5">
                                        <span class="text-sm text-gray-600">{{ $schedule }}</span>
                                        <x-plaza-code :code="$code" :status="$plazaStatuses[$code] ?? 'none'" class="shrink-0" />
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>

                <aside class="border-t border-gray-100 pt-3" aria-labelledby="teaching-plazas-legend">
                    <h3 id="teaching-plazas-legend" class="text-xs font-semibold uppercase tracking-wide text-gray-500">Significado de los colores</h3>
                    <ul class="mt-2 flex flex-wrap gap-x-5 gap-y-2 text-xs text-gray-600">
                        <li class="flex items-center gap-2">
                            <span aria-hidden="true" class="h-3 w-3 rounded-full bg-emerald-500"></span>
                            Verde: ofertada en convocatoria vigente
                        </li>
                        <li class="flex items-center gap-2">
                            <span aria-hidden="true" class="h-3 w-3 rounded-full bg-slate-400"></span>
                            Gris: plaza ocupada
                        </li>
                        <li class="flex items-center gap-2">
                            <span aria-hidden="true" class="h-3 w-3 rounded-full border border-slate-300 bg-slate-50"></span>
                            Neutro: sin ocupante ni oferta vigente
                        </li>
                    </ul>
                </aside>
            </section>
        @endif

        <section
            class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 sm:p-6"
            aria-labelledby="applications-heading"
            aria-roledescription="carrusel"
            data-application-carousel
        >
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="applications-heading" class="text-lg font-bold text-gray-950">Progreso de tus postulaciones</h2>
                    <p class="mt-1 text-sm text-gray-600">Sigue cada etapa desde el envío del expediente hasta el resultado final.</p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <div class="flex items-center gap-2">
                        <span data-application-counter aria-live="polite" aria-atomic="true" class="min-w-28 text-center text-sm font-medium text-gray-600">
                            Convocatoria {{ $postulaciones->isEmpty() ? 0 : 1 }} de {{ $postulaciones->count() }}
                        </span>
                        @if ($postulaciones->count() > 1)
                            <button type="button" data-application-previous aria-label="Convocatoria anterior"
                                class="rounded-lg border border-gray-300 p-2 text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-rose-800"
                                aria-controls="application-carousel-slides">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                    <path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
                                </svg>
                            </button>
                            <button type="button" data-application-next aria-label="Siguiente convocatoria"
                                class="rounded-lg border border-gray-300 p-2 text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-rose-800"
                                aria-controls="application-carousel-slides">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                    <path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
                                </svg>
                            </button>
                        @endif
                    </div>
                    <a href="{{ route('postulaciones.index') }}" class="text-sm font-semibold text-rose-900 hover:underline">
                        Ver todas mis postulaciones
                    </a>
                </div>
            </div>

            <div id="application-carousel-slides" class="space-y-4">
                @forelse ($postulaciones as $postulacion)
                    @php
                        $primerFiltro = match ($postulacion->estatus) {
                            \App\Models\Postulacion::STATUS_APPROVED => [
                                'status' => 'Aprobado',
                                'detail' => 'Superaste la revisión inicial.',
                                'state' => 'approved',
                            ],
                            \App\Models\Postulacion::STATUS_REJECTED => [
                                'status' => 'No aprobado',
                                'detail' => 'La postulación no continúa a la siguiente etapa.',
                                'state' => 'rejected',
                            ],
                            \App\Models\Postulacion::STATUS_RETURNED => [
                                'status' => 'Correcciones solicitadas',
                                'detail' => 'Actualiza el expediente para que pueda continuar.',
                                'state' => 'returned',
                            ],
                            default => [
                                'status' => 'Pendiente',
                                'detail' => 'Tu expediente está a la espera de la revisión inicial.',
                                'state' => 'pending',
                            ],
                        };

                        $segundoFiltro = match (true) {
                            $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED
                                && $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED => [
                                    'status' => 'Aprobado',
                                    'detail' => 'Tu resultado final está disponible.',
                                    'state' => 'approved',
                                ],
                            $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED
                                && $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED => [
                                    'status' => 'No aprobado',
                                    'detail' => 'Consulta el PDF con el resultado de esta etapa.',
                                    'state' => 'rejected',
                                ],
                            $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED => [
                                'status' => 'Pendiente',
                                'detail' => 'El segundo filtro está pendiente de dictamen.',
                                'state' => 'pending',
                            ],
                            $postulacion->estatus === \App\Models\Postulacion::STATUS_REJECTED => [
                                'status' => 'No aplica',
                                'detail' => 'No se continúa al segundo filtro.',
                                'state' => 'waiting',
                            ],
                            $postulacion->estatus === \App\Models\Postulacion::STATUS_RETURNED => [
                                'status' => 'En pausa',
                                'detail' => 'Se activará cuando el primer filtro apruebe el expediente.',
                                'state' => 'waiting',
                            ],
                            default => [
                                'status' => 'Pendiente del primer filtro',
                                'detail' => 'Esta etapa comenzará cuando se revise el expediente.',
                                'state' => 'waiting',
                            ],
                        };

                        $steps = [
                            [
                                'title' => 'Postulación enviada',
                                'status' => 'Recibida',
                                'detail' => 'Enviada el '.$postulacion->created_at->format('d/m/Y'),
                                'state' => 'complete',
                            ],
                            [
                                'title' => 'Primer filtro',
                                ...$primerFiltro,
                            ],
                            [
                                'title' => 'Segundo filtro',
                                ...$segundoFiltro,
                            ],
                        ];
                    @endphp

                    <article
                        data-application-slide
                        role="group"
                        aria-roledescription="diapositiva"
                        aria-label="Convocatoria {{ $loop->iteration }} de {{ $postulaciones->count() }}"
                        @if (! $loop->first) hidden aria-hidden="true" @else aria-hidden="false" @endif
                        class="rounded-xl border border-gray-200 p-4 sm:p-5"
                    >
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <span class="inline-flex rounded bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-900">
                                    {{ $postulacion->convocatoria?->tipo_personal ?? 'Convocatoria' }}
                                </span>
                                <h3 class="mt-1.5 font-semibold text-gray-950">{{ $postulacion->convocatoria?->titulo ?? 'Convocatoria no disponible' }}</h3>
                            </div>
                            <a href="{{ route('postulaciones.show', $postulacion) }}" class="shrink-0 rounded-lg border border-gray-300 px-3 py-2 text-center text-sm font-semibold text-gray-700 hover:bg-gray-50">
                                Ver expediente
                            </a>
                        </div>

                        <ol class="mt-5 grid gap-3 md:grid-cols-3">
                            @foreach ($steps as $stepIndex => $step)
                                <li @class([
                                    'rounded-lg border p-3',
                                    'border-emerald-200 bg-emerald-50' => in_array($step['state'], ['complete', 'approved'], true),
                                    'border-amber-200 bg-amber-50' => $step['state'] === 'pending',
                                    'border-rose-200 bg-rose-50' => $step['state'] === 'rejected',
                                    'border-violet-200 bg-violet-50' => $step['state'] === 'returned',
                                    'border-gray-200 bg-gray-50' => $step['state'] === 'waiting',
                                ])>
                                    <div class="flex items-start gap-3">
                                        <span @class([
                                            'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                            'bg-emerald-700 text-white' => in_array($step['state'], ['complete', 'approved'], true),
                                            'bg-amber-600 text-white' => $step['state'] === 'pending',
                                            'bg-rose-700 text-white' => $step['state'] === 'rejected',
                                            'bg-violet-700 text-white' => $step['state'] === 'returned',
                                            'bg-gray-300 text-gray-700' => $step['state'] === 'waiting',
                                        ])>{{ $stepIndex + 1 }}</span>
                                        <div class="min-w-0">
                                            <h4 class="text-sm font-semibold text-gray-950">{{ $step['title'] }}</h4>
                                            <span @class([
                                                'mt-1 inline-flex rounded-full px-2 py-0.5 text-xs font-semibold',
                                                'bg-emerald-100 text-emerald-900' => in_array($step['state'], ['complete', 'approved'], true),
                                                'bg-amber-100 text-amber-900' => $step['state'] === 'pending',
                                                'bg-rose-100 text-rose-900' => $step['state'] === 'rejected',
                                                'bg-violet-100 text-violet-900' => $step['state'] === 'returned',
                                                'bg-gray-200 text-gray-700' => $step['state'] === 'waiting',
                                            ])>{{ $step['status'] }}</span>
                                            <p class="mt-2 text-xs leading-5 text-gray-600">{{ $step['detail'] }}</p>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>

                        @if ($postulacion->comentarios_revision)
                            <div @class([
                                'mt-4 rounded-lg border p-4',
                                'border-sky-200 bg-sky-50' => $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED,
                                'border-rose-200 bg-rose-50' => $postulacion->estatus !== \App\Models\Postulacion::STATUS_APPROVED,
                            ])>
                                <h4 @class([
                                    'text-sm font-semibold',
                                    'text-sky-950' => $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED,
                                    'text-rose-950' => $postulacion->estatus !== \App\Models\Postulacion::STATUS_APPROVED,
                                ])>
                                    {{ $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED ? 'Indicaciones para el segundo filtro' : 'Observaciones' }}
                                </h4>
                                <p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $postulacion->comentarios_revision }}</p>
                            </div>
                        @endif

                        @if ($postulacion->documento_resultado_path)
                            <div class="mt-4">
                                <a href="{{ route('postulaciones.resultado', $postulacion) }}" class="inline-flex rounded-lg bg-rose-900 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800">
                                    Descargar PDF del resultado
                                </a>
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="rounded-lg bg-gray-50 px-4 py-8 text-center">
                        <p class="font-semibold text-gray-800">Aún no tienes postulaciones</p>
                        <p class="mt-1 text-sm text-gray-600">Explora las convocatorias disponibles para comenzar.</p>
                        <a href="{{ route('home') }}#convocatorias" class="mt-3 inline-block text-sm font-semibold text-rose-900 hover:underline">
                            Ver convocatorias
                        </a>
                    </div>
                @endforelse
            </div>
        </section>
    </section>
@endsection
