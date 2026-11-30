<?php

namespace App\Http\Controllers;

use App\Models\Convocatoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ConvocatoriaPublicController extends Controller
{
    public function show(Request $request, Convocatoria $convocatoria): View
    {
        abort_if($convocatoria->estatus === 'Borrador', 404);

        $postulacionExistente = $request->user()?->role === 'usuario'
            ? $convocatoria->postulaciones()
                ->where('user_id', $request->user()->id)
                ->first()
            : null;

        return view('convocatorias.show', compact('convocatoria', 'postulacionExistente'));
    }

    public function downloadPdf(Convocatoria $convocatoria): Response
    {
        abort_if($convocatoria->estatus === 'Borrador', 404);
        abort_unless(
            in_array($convocatoria->tipo_personal, ['Docente', 'No docente'], true)
                && in_array($convocatoria->tipo_concurso, ['Abierta', 'Cerrada'], true),
            404,
        );

        $view = match ($convocatoria->tipo_concurso) {
            'Abierta' => 'convocatorias.pdf-abierta',
            'Cerrada' => 'convocatorias.pdfCerrada',
        };

        return Pdf::loadView($view, [
            'convocatoria' => $convocatoria,
            'details' => $convocatoria->detalles_especificos ?? [],
            'documentRequirements' => $convocatoria->applicantDocumentRequirements(),
            'pdfMode' => true,
        ])
            ->setPaper('letter', 'portrait')
            ->download('convocatoria-'.$convocatoria->id.'.pdf');
    }
}
