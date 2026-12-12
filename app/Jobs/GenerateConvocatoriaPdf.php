<?php

namespace App\Jobs;

use App\Models\Convocatoria;
use App\Services\ConvocatoriaDocxPdfGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class GenerateConvocatoriaPdf implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $convocatoriaId) {}

    public function handle(ConvocatoriaDocxPdfGenerator $docxPdfGenerator): void
    {
        $convocatoria = Convocatoria::query()->find($this->convocatoriaId);

        if ($convocatoria === null) {
            return;
        }

        if (! $docxPdfGenerator->hasTemplateAvailable($convocatoria)) {
            Log::warning('No se generó el PDF porque la convocatoria no tiene una plantilla activa.', [
                'convocatoria_id' => $convocatoria->id,
            ]);

            return;
        }

        $pdfPath = null;

        try {
            $pdfPath = $docxPdfGenerator->generatePdf($convocatoria);
        } finally {
            if ($pdfPath !== null && is_file($pdfPath) && ! unlink($pdfPath)) {
                Log::warning('No se pudo eliminar el PDF temporal generado en segundo plano.', [
                    'convocatoria_id' => $convocatoria->id,
                    'path' => $pdfPath,
                ]);
            }
        }
    }
}
