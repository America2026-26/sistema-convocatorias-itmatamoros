<?php

namespace App\Http\Controllers\Dictaminador;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Notifications\InconformidadActualizada;
use App\Notifications\PostulacionActualizada;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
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
        $inconformidades = Inconformidad::query()
            ->select('inconformidades.*')
            ->join('postulaciones', 'postulaciones.id', '=', 'inconformidades.postulacion_id')
            ->join('convocatorias', 'convocatorias.id', '=', 'postulaciones.convocatoria_id')
            ->whereHas('postulacion.convocatoria', fn (Builder $query) => $query->visibleToReviewer())
            ->with(['postulacion.convocatoria'])
            ->orderBy('convocatorias.titulo')
            ->orderBy('inconformidades.postulacion_id')
            ->orderBy('inconformidades.created_at')
            ->paginate(15);

        return view('dictaminador.inconformidades.index', [
            'inconformidades' => $inconformidades,
            'inconformidadesPorConvocatoria' => $inconformidades->getCollection()
                ->groupBy(fn (Inconformidad $inconformidad): int => (int) $inconformidad->postulacion->convocatoria_id),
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
            'documento_resultado' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
            'resultado_definitivo' => [
                'exclude_unless:decision,procedente',
                'required',
                Rule::in([
                    Postulacion::FINAL_STATUS_APPROVED,
                    Postulacion::FINAL_STATUS_NOT_APPROVED,
                ]),
            ],
        ];

        if ($postulacion->convocatoria->tipo_concurso === 'Cerrada' && $requestedProcesses !== []) {
            $rules['proceso_ejercido'] = [
                'exclude_unless:resultado_definitivo,'.Postulacion::FINAL_STATUS_APPROVED,
                'required',
                'string',
                Rule::in($requestedProcesses),
            ];
        }

        $validated = $request->validate($rules);
        $path = $validated['documento_resultado']->store('resultados-inconformidad', 'local');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo guardar el PDF del resultado de la inconformidad.');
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
                    || $inconformidad->resultado_original !== Postulacion::FINAL_STATUS_NOT_APPROVED
                ) {
                    throw ValidationException::withMessages([
                        'inconformidad' => 'El resultado del expediente cambió y ya no puede modificarse desde esta inconformidad.',
                    ]);
                }

                $decision = $validated['decision'];
                $definitiveResult = $decision === Inconformidad::STATUS_PROCEDENTE
                    ? $validated['resultado_definitivo']
                    : $inconformidad->resultado_original;

                if ($definitiveResult === Postulacion::FINAL_STATUS_APPROVED) {
                    $benefitedCount = $convocatoria->postulaciones()
                        ->where('estatus', Postulacion::STATUS_APPROVED)
                        ->where('resultado_final', Postulacion::FINAL_STATUS_APPROVED)
                        ->where('id', '!=', $postulacion->id)
                        ->count();

                    if ($benefitedCount >= $convocatoria->availablePositionsCount()) {
                        throw ValidationException::withMessages([
                            'resultado_definitivo' => 'La convocatoria ya cubrió todas sus plazas disponibles. No se sustituirá automáticamente a otra persona; la Comisión debe registrar una decisión expresa que respete el cupo.',
                        ]);
                    }
                }

                $resolvedAt = now();
                $inconformidad->update([
                    'estatus' => $decision === Inconformidad::STATUS_PROCEDENTE
                        ? Inconformidad::STATUS_PROCEDENTE
                        : Inconformidad::STATUS_NO_PROCEDENTE,
                    'comentarios_resolucion' => $validated['comentarios_resolucion'],
                    'revisado_por' => $request->user()->id,
                    'revisado_en' => $resolvedAt,
                    'documento_resolucion_path' => $path,
                    'documento_resolucion_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
                ]);

                $information = $postulacion->informacion ?? [];

                if ($definitiveResult === Postulacion::FINAL_STATUS_APPROVED && isset($validated['proceso_ejercido'])) {
                    $information['proceso_ejercido'] = $validated['proceso_ejercido'];
                } else {
                    unset($information['proceso_ejercido']);
                }

                $postulacion->update([
                    'resultado_final' => $definitiveResult,
                    'resultado_revisado_por' => $request->user()->id,
                    'resultado_revisado_en' => $resolvedAt,
                    'documento_resultado_definitivo_path' => $path,
                    'documento_resultado_definitivo_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
                    'resultado_definitivo_revisado_por' => $request->user()->id,
                    'resultado_definitivo_en' => $resolvedAt,
                    'informacion' => $information,
                ]);

                $applicant = $postulacion->user;
                abort_unless($applicant, 404);

                AuditLog::record('postulacion.inconformidad_resolved', $request->user(), $applicant, [
                    'postulacion_id' => $postulacion->id,
                    'convocatoria_id' => $postulacion->convocatoria_id,
                    'decision' => $decision,
                    'resultado_preliminar' => $inconformidad->resultado_original,
                    'resultado_definitivo' => $definitiveResult,
                ]);

                $resultLabel = $definitiveResult === Postulacion::FINAL_STATUS_APPROVED
                    ? 'Beneficiado(a)'
                    : 'No beneficiado(a)';
                $decisionLabel = $decision === Inconformidad::STATUS_PROCEDENTE
                    ? 'rectificó'
                    : 'ratificó';
                $message = 'La Comisión Dictaminadora '.$decisionLabel.' el dictamen preliminar. Tu dictamen definitivo es: '.$resultLabel.'.';

                if (
                    $decision === Inconformidad::STATUS_PROCEDENTE
                    && $definitiveResult === Postulacion::FINAL_STATUS_NOT_APPROVED
                ) {
                    $message .= ' La rectificación no modificó el resultado de aprobación; consulta la fundamentación y el PDF firmado.';
                }

                $applicant->notify(new PostulacionActualizada(
                    $postulacion->load('convocatoria'),
                    $message,
                ));

                $administrators = User::query()
                    ->whereIn('role', User::ADMINISTRATIVE_ROLES)
                    ->get();

                if ($administrators->isEmpty()) {
                    Log::warning('No hay administradores activos para recibir la copia de una resolución de inconformidad.', [
                        'inconformidad_id' => $inconformidad->id,
                        'postulacion_id' => $postulacion->id,
                    ]);
                } else {
                    Notification::send(
                        $administrators,
                        new InconformidadActualizada(
                            $inconformidad,
                            'Dictamen definitivo emitido',
                            'La Comisión Dictaminadora emitió una resolución para la convocatoria '.$convocatoria->titulo.'.',
                        ),
                    );
                }
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $this->cleanupPdf($path);
            }

            throw $exception;
        }

        return redirect()
            ->route('dictaminador.inconformidades.show', $inconformidad)
            ->with('status', 'La resolución definitiva quedó registrada; se notificó al aspirante y se envió copia a administración.');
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
