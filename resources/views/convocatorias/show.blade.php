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

        @if ($convocatoria->tipo_concurso === 'Abierta')
            @include('convocatorias.templates.docente-abierta', [
                'convocatoria' => $convocatoria,
                'details' => $details,
                'postulacionExistente' => $postulacionExistente,
            ])
        @else
            @include('convocatorias.templates.cerrada-documento', [
                'convocatoria' => $convocatoria,
                'details' => $details,
                'pdfMode' => false,
            ])

            <details class="mx-auto w-full max-w-[816px] border border-slate-300 bg-white px-5 py-4 shadow-sm">
                <summary class="cursor-pointer font-semibold text-rose-900">
                    Información adicional del proceso y documentos requeridos
                </summary>
                <div class="mt-4 space-y-4 text-sm text-slate-700">
                    <p class="text-slate-600">Esta información complementa las siete páginas del formato oficial.</p>
                    @if ($convocatoria->tipo_personal === 'Docente')
                        <dl class="grid gap-3 sm:grid-cols-2">
                            @foreach ((array) ($details['plazas_seleccionadas'] ?? []) as $position)
                                @if (is_string($position) && isset(\App\Models\Convocatoria::TEACHING_POSITIONS[$position]))
                                    <div>
                                        <dt class="font-semibold">Plazas de la convocatoria</dt>
                                        <dd>{{ $position }} — {{ \App\Models\Convocatoria::TEACHING_POSITIONS[$position] }}</dd>
                                    </div>
                                @endif
                            @endforeach
                            @foreach ([
                                'Categoría actual' => $details['categoria_actual'] ?? null,
                                'Categoría aspirada' => $details['categoria_aspirada'] ?? null,
                                'Fecha de evaluación' => isset($details['fecha_evaluacion']) ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y') : null,
                                'Antigüedad mínima' => isset($details['antiguedad_minima_meses']) ? $details['antiguedad_minima_meses'].' meses' : null,
                                'Constancias de mérito' => $details['constancias_merito'] ?? null,
                                'Comisión dictaminadora' => $details['comision_dictaminadora'] ?? null,
                            ] as $label => $value)
                                @if (filled($value))
                                    <div>
                                        <dt class="font-semibold">{{ $label }}</dt>
                                        <dd>{{ $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    @else
                        <dl class="grid gap-3 sm:grid-cols-2">
                            @foreach ([
                                'Grupo del puesto' => $details['grupo_puesto'] ?? null,
                                'Categoría de la vacante' => $details['categoria_vacante'] ?? null,
                                'Antigüedad mínima' => isset($details['antiguedad_minima_meses']) ? $details['antiguedad_minima_meses'].' meses' : null,
                                'Fecha de aplicación de factores' => isset($details['fecha_aplicacion_factores']) ? \Carbon\Carbon::parse($details['fecha_aplicacion_factores'])->format('d/m/Y') : null,
                                'Factor de aptitud' => $details['factor_aptitud'] ?? null,
                                'Factor de conocimientos' => $details['factor_conocimientos'] ?? null,
                                'Factor de disciplina' => $details['factor_disciplina'] ?? null,
                                'Factor de puntualidad' => $details['factor_puntualidad'] ?? null,
                            ] as $label => $value)
                                @if (filled($value))
                                    <div>
                                        <dt class="font-semibold">{{ $label }}</dt>
                                        <dd>{{ $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    @endif

                    <div>
                        <h2 class="font-semibold text-slate-900">Documentación requerida</h2>
                        <ul class="mt-2 list-disc space-y-2 pl-5">
                            @foreach ($convocatoria->applicantDocumentRequirements() as $requirement)
                                <li><strong>{{ $requirement['label'] }}:</strong> {{ $requirement['description'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </details>

            <div class="mx-auto flex w-full max-w-[816px] flex-col gap-4 border border-t-0 border-slate-300 bg-white p-4 shadow-lg shadow-slate-900/5 sm:flex-row sm:items-center sm:justify-between sm:px-8">
                <div class="min-w-0">
                    @if ($postulacionExistente)
                        <p class="text-sm text-emerald-800">
                            Ya enviaste una postulación a esta convocatoria.
                            <a href="{{ route('postulaciones.show', $postulacionExistente) }}" class="font-semibold underline">Ver expediente enviado</a>
                        </p>
                    @elseif (! $convocatoria->isOpen())
                        <p class="text-sm text-slate-600">Esta convocatoria no está recibiendo postulaciones actualmente.</p>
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

                <a href="{{ route('convocatorias.pdf', $convocatoria) }}"
                    class="inline-flex w-full shrink-0 items-center justify-center border border-rose-900 px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2 sm:w-auto">
                    Descargar convocatoria en PDF
                </a>
            </div>
        @endif
    </section>
@endsection
