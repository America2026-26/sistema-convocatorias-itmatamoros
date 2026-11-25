<?php

namespace App\Http\Controllers\Dictaminador;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Notifications\PostulacionActualizada;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class InconformidadController extends Controller
{
    public function index(): View
    {
        return view('dictaminador.inconformidades.index', [
            'inconformidades' => Inconformidad::query()
                ->whereHas('postulacion.convocatoria', fn (Builder $query) => $query->visibleToReviewer())
                ->with(['postulacion.convocatoria'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(15),
            'pendientesCount' => Inconformidad::query()
                ->where('estatus', Inconformidad::STATUS_PENDING)
                ->whereHas('postulacion.convocatoria', fn (Builder $query) => $query->visibleToReviewer())
                ->count(),
        ]);
    }

    public function show(Inconformidad $inconformidad): View
    {
        abort_unless($inconformidad->postulacion->convocatoria->isVisibleToReviewer(), 404);

        return view('dictaminador.inconformidades.show', [
            'inconformidad' => $inconformidad->load([
                'postulacion.convocatoria',
                'postulacion.documentos',
            ]),
        ]);
    }

    public function resolve(Request $request, Inconformidad $inconformidad): RedirectResponse
    {
        abort_unless($inconformidad->postulacion->convocatoria->isVisibleToReviewer(), 404);

        $postulacion = $inconformidad->postulacion->loadMissing('convocatoria');
        $requestedProcesses = (array) data_get($postulacion->informacion, 'procesos_solicitados', []);
        $rules = [
            'decision' => ['required', 'in:procedente,no_procedente'],
            'comentarios_resolucion' => ['required', 'string', 'max:10000'],
            'documento_resultado' => [
                'exclude_unless:decision,procedente',
                'required',
                'file',
                'mimes:pdf',
                'extensions:pdf',
                'max:10240',
            ],
        ];

        if ($postulacion->convocatoria->tipo_concurso === 'Cerrada' && $requestedProcesses !== []) {
            $rules['proceso_ejercido'] = [
                'exclude_unless:decision,procedente',
                'required',
                'string',
                Rule::in($requestedProcesses),
            ];
        }

        $validated = $request->validate($rules);
        $path = null;

        if (isset($validated['documento_resultado'])) {
            $path = $validated['documento_resultado']->store('resultados-inconformidad', 'local');

            if (! is_string($path) || $path === '') {
                throw new RuntimeException('No se pudo guardar el PDF del resultado de la inconformidad.');
            }
        }

        try {
            DB::transaction(function () use ($request, $inconformidad, $validated, $path): void {
                $convocatoriaId = Postulacion::query()
                    ->whereKey($inconformidad->postulacion_id)
                    ->value('convocatoria_id');

                if ($convocatoriaId === null) {
                    abort(404);
                }

                $convocatoria = Convocatoria::query()
                    ->lockForUpdate()
                    ->findOrFail($convocatoriaId);
                abort_unless($convocatoria->isVisibleToReviewer(), 404);
                $postulacion = Postulacion::query()
                    ->where('convocatoria_id', $convocatoria->id)
                    ->lockForUpdate()
                    ->findOrFail($inconformidad->postulacion_id);
                $inconformidad = Inconformidad::query()
                    ->where('postulacion_id', $postulacion->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($inconformidad->estatus !== Inconformidad::STATUS_PENDING) {
                    throw ValidationException::withMessages([
                        'inconformidad' => 'Esta inconformidad ya fue resuelta.',
                    ]);
                }

                if (
                    $postulacion->estatus !== Postulacion::STATUS_APPROVED
                    || $postulacion->resultado_final !== Postulacion::FINAL_STATUS_NOT_APPROVED
                ) {
                    throw ValidationException::withMessages([
                        'inconformidad' => 'El resultado del expediente cambió y ya no puede modificarse desde esta inconformidad.',
                    ]);
                }

                $decision = $validated['decision'];

                if (
                    $decision === Inconformidad::STATUS_PROCEDENTE
                    && $convocatoria->postulaciones()
                        ->where('estatus', Postulacion::STATUS_APPROVED)
                        ->where('resultado_final', Postulacion::FINAL_STATUS_APPROVED)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'decision' => 'Esta convocatoria ya tiene una postulación aprobada en el segundo filtro.',
                    ]);
                }

                $inconformidad->update([
                    'estatus' => $decision === Inconformidad::STATUS_PROCEDENTE
                        ? Inconformidad::STATUS_PROCEDENTE
                        : Inconformidad::STATUS_NO_PROCEDENTE,
                    'comentarios_resolucion' => $validated['comentarios_resolucion'],
                    'revisado_por' => $request->user()->id,
                    'revisado_en' => now(),
                    'documento_resolucion_path' => $path,
                    'documento_resolucion_storage_disk' => $path
                        ? Postulacion::DOCUMENT_STORAGE_DISK_LOCAL
                        : null,
                ]);

                if ($decision === Inconformidad::STATUS_PROCEDENTE) {
                    $information = $postulacion->informacion ?? [];

                    if (isset($validated['proceso_ejercido'])) {
                        $information['proceso_ejercido'] = $validated['proceso_ejercido'];
                    }

                    $postulacion->update([
                        'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
                        'documento_resultado_path' => $path,
                        'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
                        'resultado_revisado_por' => $request->user()->id,
                        'resultado_revisado_en' => now(),
                        'informacion' => $information,
                    ]);
                }

                $applicant = $postulacion->user;
                abort_unless($applicant, 404);

                AuditLog::record('postulacion.inconformidad_resolved', $request->user(), $applicant, [
                    'postulacion_id' => $postulacion->id,
                    'convocatoria_id' => $postulacion->convocatoria_id,
                    'decision' => $decision,
                ]);

                $message = $decision === Inconformidad::STATUS_PROCEDENTE
                    ? 'Tu inconformidad fue procedente. El resultado del segundo filtro cambió a Aprobado.'
                    : 'Tu inconformidad fue no procedente. Se conserva el resultado No aprobado del segundo filtro.';

                $applicant->notify(new PostulacionActualizada(
                    $postulacion->load('convocatoria'),
                    $message,
                ));
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $this->cleanupPdf($path);
            }

            throw $exception;
        }

        return redirect()
            ->route('dictaminador.inconformidades.show', $inconformidad)
            ->with('status', 'La inconformidad fue resuelta y se notificó al aspirante.');
    }

    private function cleanupPdf(string $path): void
    {
        try {
            if (! Storage::disk('local')->delete($path)) {
                Log::warning('No se pudo limpiar un PDF temporal de resolución de inconformidad.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('No se pudo limpiar un PDF temporal de resolución de inconformidad.', [
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
