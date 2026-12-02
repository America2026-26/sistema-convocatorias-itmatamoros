<?php

namespace App\Http\Controllers;

use App\Models\Convocatoria;
use App\Services\ConvocatoriaDocxPdfGenerator;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ConvocatoriaPublicController extends Controller
{
    public function show(
        Request $request,
        Convocatoria $convocatoria,
        ConvocatoriaDocxPdfGenerator $docxPdfGenerator,
    ): View {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless(
            $convocatoria->tipo_concurso === 'Abierta'
                || $docxPdfGenerator->hasUploadedTemplate($convocatoria->tipo_concurso),
            404,
        );

        $postulacionExistente = $request->user()?->role === 'usuario'
            ? $convocatoria->postulaciones()
                ->where('user_id', $request->user()->id)
                ->first()
            : null;

        return view('convocatorias.show', compact('convocatoria', 'postulacionExistente'));
    }

    public function downloadPdf(
        Convocatoria $convocatoria,
        ConvocatoriaDocxPdfGenerator $docxPdfGenerator,
    ): BinaryFileResponse {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless(
            in_array($convocatoria->tipo_personal, ['Docente', 'No docente'], true)
                && in_array($convocatoria->tipo_concurso, ['Abierta', 'Cerrada'], true),
            404,
        );
        abort_unless(
            $convocatoria->tipo_concurso === 'Abierta'
                || $docxPdfGenerator->hasUploadedTemplate($convocatoria->tipo_concurso),
            404,
        );

        return response()->download(
            $docxPdfGenerator->generatePdf($convocatoria),
            'convocatoria-'.$convocatoria->id.'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        )->deleteFileAfterSend(true);
    }

    public function previewPdf(
        Convocatoria $convocatoria,
        ConvocatoriaDocxPdfGenerator $docxPdfGenerator,
    ): BinaryFileResponse {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless(
            $convocatoria->tipo_concurso === 'Abierta'
                || $docxPdfGenerator->hasUploadedTemplate($convocatoria->tipo_concurso),
            404,
        );

        $response = response()->file(
            $docxPdfGenerator->generatePdf($convocatoria),
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        )->deleteFileAfterSend(true);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
