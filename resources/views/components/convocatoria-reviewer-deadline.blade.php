@props(['convocatoria'])

@php
    $deadline = $convocatoria->reviewerDeadline();
@endphp

<div class="mt-2 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-900">
    @if ($deadline)
        <p>
            Límite general: {{ $deadline->format('d/m/Y') }}
            (60 {{ $convocatoria->reviewerDeadlineUnit() }} desde la publicación).
        </p>
        @if ($convocatoria->exceedsReviewerDeadline())
            <p role="alert" class="mt-1 rounded-md border border-amber-200 bg-amber-50 px-2 py-1 text-xs font-medium text-amber-900">
                El cierre previsto rebasa el límite general; el cronograma corre riesgo de vencer antes de concluir.
            </p>
        @endif
    @else
        <p>El plazo de revisión comenzará cuando la convocatoria sea publicada.</p>
    @endif
</div>