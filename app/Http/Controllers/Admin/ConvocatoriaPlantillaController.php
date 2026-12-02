<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ConvocatoriaPlantilla;
use App\Services\LibreOfficeDocxPdfConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ConvocatoriaPlantillaController extends Controller
{
    private const GUIDE_PATH = 'guias/plantillas-convocatoria.pdf';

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
                ->paginate(5),
            'plantillasActuales' => $plantillasActuales->pluck('id', 'tipo_concurso'),
            'plantillasActualesPorTipo' => $plantillasActuales->keyBy('tipo_concurso'),
            'tipos' => ConvocatoriaPlantilla::TYPES,
            'guideAvailable' => Storage::disk('local')->exists(self::GUIDE_PATH),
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

    public function destroy(Request $request, ConvocatoriaPlantilla $plantilla): RedirectResponse
    {
        abort_unless($plantilla->isUploadedDocx(), 404);

        $disk = Storage::disk('local');
        $wasCurrent = false;

        DB::transaction(function () use ($request, $plantilla, $disk, &$wasCurrent): void {
            ConvocatoriaPlantilla::query()
                ->where('tipo_concurso', $plantilla->tipo_concurso)
                ->lockForUpdate()
                ->get(['id']);
            $plantilla = ConvocatoriaPlantilla::query()->lockForUpdate()->findOrFail($plantilla->id);
            abort_unless($plantilla->isUploadedDocx(), 404);

            if (
                $plantilla->archivo_path !== null
                && $disk->exists($plantilla->archivo_path)
                && ! $disk->delete($plantilla->archivo_path)
            ) {
                throw new RuntimeException('No fue posible eliminar el archivo privado de la plantilla.');
            }

            $wasCurrent = $plantilla->es_actual;
            $templateType = $plantilla->tipo_concurso;

            AuditLog::record('convocatoria_plantilla.deleted', $request->user(), null, [
                'plantilla_id' => $plantilla->id,
                'tipo_concurso' => $templateType,
                'archivo_nombre' => $plantilla->archivo_nombre,
                'plantilla_activa_eliminada' => $wasCurrent,
            ]);

            $plantilla->delete();

            if ($wasCurrent) {
                $previousTemplate = ConvocatoriaPlantilla::query()
                    ->where('tipo_concurso', $templateType)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();

                if ($previousTemplate !== null) {
                    $previousTemplate->forceFill(['es_actual' => true])->save();
                }
            }
        });

        return redirect()
            ->route('admin.convocatoria-plantillas.index')
            ->with(
                'status',
                $wasCurrent
                    ? 'Se eliminó la plantilla y se activó la versión anterior disponible.'
                    : 'Se eliminó la versión histórica de la plantilla.',
            );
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

    public function downloadGuide(): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists(self::GUIDE_PATH), 404);

        return $disk->download(self::GUIDE_PATH, 'guia-publicacion-plantillas.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadPdf(
        ConvocatoriaPlantilla $plantilla,
        LibreOfficeDocxPdfConverter $pdfConverter,
    ): BinaryFileResponse {
        abort_unless($plantilla->isUploadedDocx(), 404);

        return $this->downloadUploadedPdf($plantilla, $pdfConverter);
    }

    private function downloadUploadedPdf(
        ConvocatoriaPlantilla $plantilla,
        LibreOfficeDocxPdfConverter $pdfConverter,
    ): BinaryFileResponse {
        $disk = Storage::disk('local');
        abort_unless(
            $plantilla->archivo_path !== null
                && $disk->exists($plantilla->archivo_path),
            404,
        );

        $temporaryPath = $pdfConverter->convert($disk->get($plantilla->archivo_path));

        return response()->download(
            $temporaryPath,
            'plantilla-'.Str::slug($plantilla->tipo_concurso).'-'.$plantilla->created_at->format('Y-m').'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        )->deleteFileAfterSend(true);
    }
}
