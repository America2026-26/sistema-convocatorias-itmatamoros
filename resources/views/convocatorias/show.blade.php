@extends('layouts.app')

@section('title', $convocatoria->titulo.' - Convocatorias ITM')

@section('content')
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

        @include('convocatorias.templates.docx-preview', [
            'convocatoria' => $convocatoria,
            'postulacionExistente' => $postulacionExistente,
        ])
    </section>
@endsection
