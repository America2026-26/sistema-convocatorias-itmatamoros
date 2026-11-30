<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\ConvocatoriaPlantilla;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ConvocatoriaPlantillaController extends Controller
{
    public function index(): View
    {
        $plantillasActuales = ConvocatoriaPlantilla::query()
            ->where('es_actual', true)
            ->get();

        return view('admin.convocatoria-plantillas.index', [
            'plantillas' => ConvocatoriaPlantilla::query()
                ->with('publicador')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(20),
            'plantillasActuales' => $plantillasActuales->pluck('id', 'tipo_concurso'),
            'plantillasActualesPorTipo' => $plantillasActuales->keyBy('tipo_concurso'),
            'tipos' => ConvocatoriaPlantilla::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tipo_concurso' => ['required', Rule::in(ConvocatoriaPlantilla::TYPES)],
            'documento' => ['required', 'file', 'mimes:docx', 'extensions:docx', 'max:20480'],
        ]);

        $file = $data['documento'];
        $originalName = mb_substr($file->getClientOriginalName(), 0, 255);
        $path = $file->storeAs(
            'convocatoria-plantillas',
            Str::uuid().'.docx',
            'local',
        );

        if ($path === false) {
            throw new RuntimeException('No fue posible guardar el archivo DOCX de la plantilla.');
        }

        try {
            $plantilla = DB::transaction(function () use ($data, $originalName, $path, $request): ConvocatoriaPlantilla {
                ConvocatoriaPlantilla::query()
                    ->where('tipo_concurso', $data['tipo_concurso'])
                    ->lockForUpdate()
                    ->get(['id']);

                ConvocatoriaPlantilla::query()
                    ->where('tipo_concurso', $data['tipo_concurso'])
                    ->where('es_actual', true)
                    ->update(['es_actual' => false]);

                $plantilla = ConvocatoriaPlantilla::query()->create([
                    'tipo_concurso' => $data['tipo_concurso'],
                    'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
                    'archivo_nombre' => $originalName,
                    'archivo_path' => $path,
                    'es_actual' => true,
                    'publicado_por' => $request->user()->id,
                ]);

                AuditLog::record('convocatoria_plantilla.published', $request->user(), null, [
                    'plantilla_id' => $plantilla->id,
                    'tipo_concurso' => $plantilla->tipo_concurso,
                    'archivo_nombre' => $plantilla->archivo_nombre,
                ]);

                return $plantilla;
            });
        } catch (Throwable $exception) {
            if (! Storage::disk('local')->delete($path)) {
                Log::error('No se pudo eliminar un DOCX de plantilla tras fallar su publicación.', [
                    'path' => $path,
                ]);
            }

            throw $exception;
        }

        return redirect()->route('admin.convocatoria-plantillas.index')
            ->with('status', "La plantilla {$plantilla->tipo_concurso} se publicó y quedó disponible en el historial.");
    }

    public function downloadDocx(ConvocatoriaPlantilla $plantilla): StreamedResponse
    {
        abort_unless($plantilla->isUploadedDocx(), 404);
        abort_unless(
            $plantilla->archivo_path !== null
                && Storage::disk('local')->exists($plantilla->archivo_path),
            404,
        );

        return Storage::disk('local')->download(
            $plantilla->archivo_path,
            'plantilla-'.Str::slug($plantilla->tipo_concurso).'-'.$plantilla->created_at->format('Y-m').'.docx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        );
    }

    public function downloadPdf(ConvocatoriaPlantilla $plantilla): Response
    {
        abort_unless($plantilla->isSystemTemplate(), 404);

        $convocatoria = new Convocatoria([
            'titulo' => 'Plantilla actual del sistema',
            'tipo_concurso' => $plantilla->tipo_concurso,
            'tipo_personal' => 'Docente',
            'categoria_nivel' => 'Por definir',
            'plaza_disponible' => 'Por definir',
            'jornada_horario' => 'Por definir',
            'fecha_inicio' => today()->toDateString(),
            'fecha_fin' => today()->addDays(60)->toDateString(),
            'estatus' => 'Activa',
            'detalles_especificos' => [],
        ]);

        $view = $plantilla->tipo_concurso === ConvocatoriaPlantilla::TYPE_OPEN
            ? 'convocatorias.pdf-abierta'
            : 'convocatorias.pdfCerrada';

        return Pdf::loadView($view, [
            'convocatoria' => $convocatoria,
            'details' => [
                'fecha_emision' => today()->toDateString(),
                'lugar_emision' => 'Instituto Tecnológico',
                'numero_convocatoria' => 'MUESTRA',
            ],
            'documentRequirements' => $convocatoria->applicantDocumentRequirements(),
            'pdfMode' => true,
        ])
            ->setPaper('letter', 'portrait')
            ->download('plantilla-actual-'.$plantilla->tipo_concurso.'.pdf');
    }
}
