<?php

namespace App\Http\Controllers;

use App\Models\Convocatoria;
use App\Services\ConvocatoriaDocxPdfGenerator;
use App\Services\OneDriveDocumentStorage;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ConvocatoriaPublicController extends Controller
{
    public function show(
        Request $request,
        Convocatoria $convocatoria,
        ConvocatoriaDocxPdfGenerator $docxPdfGenerator,
    ): View {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless($docxPdfGenerator->hasTemplateAvailable($convocatoria), 404);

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
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless(
            in_array($convocatoria->tipo_personal, ['Docente', 'No docente'], true)
                && in_array($convocatoria->tipo_concurso, ['Abierta', 'Cerrada'], true),
            404,
        );
        abort_unless($docxPdfGenerator->hasTemplateAvailable($convocatoria), 404);

        return $documentStorage->response(
            OneDriveDocumentStorage::SYNC_DISK,
            $docxPdfGenerator->persistPdf($convocatoria),
            'convocatoria-'.$convocatoria->id.'.pdf',
            true,
        );
    }

    public function previewPdf(
        Convocatoria $convocatoria,
        ConvocatoriaDocxPdfGenerator $docxPdfGenerator,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless($docxPdfGenerator->hasTemplateAvailable($convocatoria), 404);

        return $documentStorage->response(
            OneDriveDocumentStorage::SYNC_DISK,
            $docxPdfGenerator->persistPdf($convocatoria),
            'convocatoria-'.$convocatoria->id.'.pdf',
        );
    }
}
