<?php

namespace App\Http\Controllers\Dictaminador;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Notifications\PostulacionActualizada;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class SegundoFiltroController extends Controller
{
    public function index(): View
    {
        $convocatorias = Convocatoria::query()
            ->visibleToReviewer()
            ->where(function (Builder $query): void {
                $query->where('estatus', 'Cerrada')
                    ->orWhereDate('fecha_fin', '<', today());
            })
            ->whereHas('postulaciones', fn (Builder $query) => $query
                ->where('estatus', Postulacion::STATUS_APPROVED)
                ->whereNull('resultado_final'))
            ->withCount([
                'postulaciones as segundo_filtro_pendientes_count' => fn (Builder $query) => $query
                    ->where('estatus', Postulacion::STATUS_APPROVED)
                    ->whereNull('resultado_final'),
            ])
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('dictaminador.segundo-filtro.index', [
            'convocatorias' => $convocatorias,
        ]);
    }

    public function show(Convocatoria $convocatoria): View
    {
        abort_unless($convocatoria->isVisibleToReviewer(), 404);
        abort_unless($convocatoria->isClosed(), 403, 'El segundo filtro estará disponible al cierre de la convocatoria.');

        $postulaciones = $convocatoria->postulaciones()
            ->where('estatus', Postulacion::STATUS_APPROVED)
            ->whereNull('resultado_final')
            ->with('documentos')
            ->orderBy('id')
            ->paginate(15);

        return view('dictaminador.segundo-filtro.show', [
            'convocatoria' => $convocatoria,
            'postulaciones' => $postulaciones,
        ]);
    }

    public function showPostulacion(Postulacion $postulacion): View
    {
        $postulacion->load('convocatoria');
        abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);
        abort_unless($postulacion->convocatoria->isClosed(), 403);
        abort_unless(
            $postulacion->estatus === Postulacion::STATUS_APPROVED
                && $postulacion->resultado_final === null,
            404,
        );

        return view('dictaminador.segundo-filtro.postulacion', [
            'postulacion' => $postulacion->load('documentos'),
        ]);
    }

    public function storeResult(Request $request, Postulacion $postulacion): RedirectResponse
    {
        $postulacion->loadMissing('convocatoria');
        abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);

        $requestedProcesses = (array) data_get($postulacion->informacion, 'procesos_solicitados', []);
        $rules = [
            'resultado_final' => ['required', Rule::in([
                Postulacion::FINAL_STATUS_APPROVED,
                Postulacion::FINAL_STATUS_NOT_APPROVED,
            ])],
            'documento_resultado' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
        ];

        if ($postulacion->convocatoria->tipo_concurso === 'Cerrada' && $requestedProcesses !== []) {
            $rules['proceso_ejercido'] = [
                'exclude_unless:resultado_final,'.Postulacion::FINAL_STATUS_APPROVED,
                'required',
                'string',
                Rule::in($requestedProcesses),
            ];
        }

        $data = $request->validate($rules);
        $path = $this->storePdf(
            $data['documento_resultado'],
            'resultado-postulacion-'.$postulacion->id.'-'.Str::uuid().'.pdf',
        );

        try {
            $this->recordResult(
                $request,
                $postulacion,
                $data['resultado_final'],
                $path,
                $data['proceso_ejercido'] ?? null,
            );
        } catch (Throwable $exception) {
            $this->cleanupPdf($path);

            throw $exception;
        }

        return redirect()
            ->route('dictaminador.segundo-filtro.show', $postulacion->convocatoria_id)
            ->with('status', 'El resultado del segundo filtro y su PDF fueron entregados al aspirante.');
    }

    private function recordResult(
        Request $request,
        Postulacion $postulacion,
        string $resultadoFinal,
        string $path,
        ?string $procesoEjercido,
    ): void {
        DB::transaction(function () use ($request, $postulacion, $resultadoFinal, $path, $procesoEjercido): void {
            $convocatoria = Convocatoria::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->convocatoria_id);
            abort_unless($convocatoria->isVisibleToReviewer(), 404);
            $postulacion = Postulacion::query()
                ->where('convocatoria_id', $convocatoria->id)
                ->lockForUpdate()
                ->findOrFail($postulacion->id);

            if (! $convocatoria->isClosed()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'El segundo filtro estará disponible al cierre de la convocatoria.',
                ]);
            }

            if ($postulacion->estatus !== Postulacion::STATUS_APPROVED || $postulacion->resultado_final !== null) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Esta postulación ya no está pendiente en el segundo filtro.',
                ]);
            }

            if (
                $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
                && $convocatoria->postulaciones()
                    ->where('estatus', Postulacion::STATUS_APPROVED)
                    ->where('resultado_final', Postulacion::FINAL_STATUS_APPROVED)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'resultado_final' => 'Esta convocatoria ya tiene una postulación aprobada en el segundo filtro.',
                ]);
            }

            $this->saveResult($request, $postulacion, $resultadoFinal, $path, $procesoEjercido);
        });
    }

    private function saveResult(
        Request $request,
        Postulacion $postulacion,
        string $resultadoFinal,
        string $path,
        ?string $procesoEjercido,
    ): void {
        $information = $postulacion->informacion ?? [];

        if ($procesoEjercido !== null) {
            $information['proceso_ejercido'] = $procesoEjercido;
        } else {
            unset($information['proceso_ejercido']);
        }

        $postulacion->update([
            'resultado_final' => $resultadoFinal,
            'documento_resultado_path' => $path,
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'resultado_revisado_por' => $request->user()->id,
            'resultado_revisado_en' => now(),
            'informacion' => $information,
        ]);

        $applicant = $postulacion->user;
        abort_unless($applicant, 404);

        AuditLog::record('postulacion.final_result_recorded', $request->user(), $applicant, [
            'postulacion_id' => $postulacion->id,
            'convocatoria_id' => $postulacion->convocatoria_id,
            'resultado_final' => $resultadoFinal,
        ]);

        $message = $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
            ? 'Tu postulación fue aprobada en el segundo filtro.'
            : 'Tu postulación no fue aprobada en el segundo filtro.';

        $applicant->notify(new PostulacionActualizada(
            $postulacion->load('convocatoria'),
            $message,
        ));
    }

    private function storePdf(UploadedFile $file, string $filename): string
    {
        $path = $file->storeAs('dictamenes', $filename, 'local');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo guardar el PDF del resultado.');
        }

        return $path;
    }

    private function cleanupPdf(string $path): void
    {
        try {
            if (! Storage::disk('local')->delete($path)) {
                Log::warning('No se pudo limpiar un PDF temporal de dictaminación.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('No se pudo limpiar un PDF temporal de dictaminación.', [
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
