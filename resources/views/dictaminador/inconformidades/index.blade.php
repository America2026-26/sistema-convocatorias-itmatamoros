@extends('layouts.app')

@section('title', 'Inconformidades - Sistema de Convocatorias')

@section('content')
    <section class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <x-back-button href="{{ route('dictaminador.dashboard') }}" label="Volver al panel" />
                <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Comisión Dictaminadora</p>
                <h1 class="mt-1 text-2xl font-bold text-gray-950">Seguimiento de inconformidades</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Revisa los escritos contra el dictamen preliminar y registra la resolución adoptada por la Comisión. La lista se agrupa por convocatoria y se ordena por expediente; la identidad de los aspirantes se mantiene reservada.
                </p>
            </div>
            <a href="{{ route('dictaminador.dashboard') }}" class="text-sm font-semibold text-rose-900 hover:underline">&larr; Panel del dictaminador</a>
        </header>

        @if (session('status'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif

        <article class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm font-medium text-amber-950">Pendientes de revisar</p>
            <p class="mt-1 text-3xl font-bold text-amber-950">{{ number_format($pendientesCount) }}</p>
        </article>

        <div class="space-y-6">
            @forelse ($inconformidadesPorConvocatoria as $inconformidadesConvocatoria)
                @php($convocatoria = $inconformidadesConvocatoria->first()->postulacion->convocatoria)
                <section class="space-y-3" aria-labelledby="convocatoria-{{ $convocatoria->id }}-inconformidades">
                    <header class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3">
                        <h2 id="convocatoria-{{ $convocatoria->id }}-inconformidades" class="font-semibold text-rose-950">
                            {{ $convocatoria->titulo }}
                        </h2>
                        <x-convocatoria-reviewer-deadline :convocatoria="$convocatoria" />
                    </header>
                    @foreach ($inconformidadesConvocatoria as $inconformidad)
                        <article class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-5">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span @class([
                                        'rounded-full px-2.5 py-1 text-xs font-semibold',
                                        'bg-amber-100 text-amber-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PENDING,
                                        'bg-emerald-100 text-emerald-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE,
                                        'bg-red-100 text-red-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_NO_PROCEDENTE,
                                    ])>
                                        {{ match ($inconformidad->estatus) {
                                            \App\Models\Inconformidad::STATUS_PENDING => 'Pendiente',
                                            \App\Models\Inconformidad::STATUS_PROCEDENTE => 'Rectificado',
                                            \App\Models\Inconformidad::STATUS_NO_PROCEDENTE => 'Ratificado',
                                            default => ucfirst($inconformidad->estatus),
                                        } }}
                                    </span>
                                    <span class="text-xs text-gray-500">Recibida {{ $inconformidad->created_at->format('d/m/Y H:i') }}</span>
                                </div>
                                <h3 class="mt-2 font-semibold text-gray-950">Expediente #{{ $inconformidad->postulacion_id }}</h3>
                            </div>
                            <a href="{{ route('dictaminador.inconformidades.show', $inconformidad) }}"
                                class="shrink-0 rounded-lg bg-rose-900 px-4 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-rose-800">
                                {{ $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PENDING ? 'Revisar solicitud' : 'Ver seguimiento' }}
                            </a>
                        </article>
                    @endforeach
                </section>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-600">
                    Todavía no hay inconformidades registradas.
                </p>
            @endforelse
        </div>

        <div>{{ $inconformidades->links() }}</div>
    </section>
@endsection
