<?php

namespace App\Http\Controllers\Dictaminador;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Notifications\PostulacionActualizada;
use App\Services\ConvocatoriaScheduleService;
use App\Services\OneDriveDocumentStorage;
use App\Services\OneDriveStoragePaths;
use Carbon\Carbon;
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
use Symfony\Component\HttpFoundation\Response;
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

        $awaitingDefinitiveResults = Postulacion::query()
            ->where('estatus', Postulacion::STATUS_APPROVED)
            ->where('resultado_final', Postulacion::FINAL_STATUS_NOT_APPROVED)
            ->whereNull('resultado_definitivo_en')
            ->whereNotNull('resultado_revisado_en')
            ->whereDate(
                'resultado_revisado_en',
                '<',
                today()->subDays(Postulacion::INCONFORMITY_PERIOD_DAYS)->toDateString(),
            )
            ->whereDoesntHave('inconformidad')
            ->whereHas('convocatoria', fn (Builder $query) => $query
                ->visibleToReviewer()
                ->where(function (Builder $query): void {
                    $query->where('estatus', 'Cerrada')
                        ->orWhereDate('fecha_fin', '<', today());
                }))
            ->with('convocatoria:id,titulo')
            ->orderBy('resultado_revisado_en')
            ->paginate(15, ['*'], 'definitiveResultsPage');

        return view('dictaminador.segundo-filtro.index', [
            'convocatorias' => $convocatorias,
            'awaitingDefinitiveResults' => $awaitingDefinitiveResults,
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
        $awaitingDefinitiveResult = $postulacion->awaitsDefinitiveResult();
        abort_unless($awaitingDefinitiveResult || (
            $postulacion->estatus === Postulacion::STATUS_APPROVED
            && $postulacion->resultado_final === null
        ), 404);

        return view('dictaminador.segundo-filtro.postulacion', [
            'postulacion' => $postulacion->load('documentos'),
            'awaitingDefinitiveResult' => $awaitingDefinitiveResult,
        ]);
    }

    public function preliminaryResultDocument(
        Postulacion $postulacion,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        $postulacion->loadMissing('convocatoria');
        abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);
        abort_unless($postulacion->convocatoria->isClosed(), 403);
        abort_unless(
            $postulacion->documento_resultado_path
                && $postulacion->documento_resultado_storage_disk
                && $postulacion->resultado_final === Postulacion::FINAL_STATUS_NOT_APPROVED,
            404,
        );

        return $documentStorage->response(
            $postulacion->documento_resultado_storage_disk,
            $postulacion->documento_resultado_path,
            'dictamen-preliminar-postulacion-'.$postulacion->id.'.pdf',
        );
    }

    public function storeResult(
        Request $request,
        Postulacion $postulacion,
        OneDriveStoragePaths $storagePaths,
        ConvocatoriaScheduleService $scheduleService,
    ): RedirectResponse {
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
        $path = $storagePaths->postulacionResult(
            $postulacion,
            'preliminar',
            'Resultado-'.$postulacion->id.'-'.Str::uuid().'.pdf',
        );
        $path = $this->storePdf(
            $data['documento_resultado'],
            $path,
        );

        try {
            $this->recordResult(
                $request,
                $postulacion,
                $data['resultado_final'],
                $path,
                $data['proceso_ejercido'] ?? null,
                $scheduleService,
            );
        } catch (Throwable $exception) {
            $this->cleanupPdf($path);

            throw $exception;
        }

        $statusMessage = $data['resultado_final'] === Postulacion::FINAL_STATUS_APPROVED
            ? 'El dictamen definitivo para persona beneficiada quedó registrado y se notificó al aspirante. Está sujeto a la verificación del proceso administrativo ante el Tecnológico Nacional de México.'
            : 'El dictamen preliminar no favorable quedó registrado y se notificó al aspirante. Puede presentar una inconformidad dentro de los 10 días naturales posteriores a la notificación.';

        return redirect()
            ->route('dictaminador.segundo-filtro.show', $postulacion->convocatoria_id)
            ->with('status', $statusMessage);
    }

    public function storeDefinitiveResult(
        Request $request,
        Postulacion $postulacion,
        OneDriveStoragePaths $storagePaths,
        ConvocatoriaScheduleService $scheduleService,
    ): RedirectResponse {
        $postulacion->loadMissing('convocatoria');
        abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);

        $data = $request->validate([
            'documento_resultado' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
        ]);
        $path = $storagePaths->postulacionResult(
            $postulacion,
            'definitivo',
            'Resultado-definitivo-'.$postulacion->id.'-'.Str::uuid().'.pdf',
        );
        $path = $this->storePdf(
            $data['documento_resultado'],
            $path,
        );

        try {
            $this->recordDefinitiveResult($request, $postulacion, $path, $scheduleService);
        } catch (Throwable $exception) {
            $this->cleanupPdf($path);

            throw $exception;
        }

        return redirect()
            ->route('dictaminador.segundo-filtro.index')
            ->with('status', 'El dictamen definitivo firmado quedó registrado y se notificó al aspirante. El resultado preliminar no se convirtió automáticamente.');
    }

    private function recordResult(
        Request $request,
        Postulacion $postulacion,
        string $resultadoFinal,
        string $path,
        ?string $procesoEjercido,
        ConvocatoriaScheduleService $scheduleService,
    ): void {
        DB::transaction(function () use ($request, $postulacion, $resultadoFinal, $path, $procesoEjercido, $scheduleService): void {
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

            $preliminaryDeadline = $scheduleService->calculate(
                $convocatoria,
                now(),
            );
            $preliminaryMinimum = Carbon::parse($preliminaryDeadline['fecha_preliminar_minima'])->startOfDay();
            $preliminaryMaximum = Carbon::parse($preliminaryDeadline['fecha_preliminar_maxima'])->startOfDay();
            $globalLimit = Carbon::parse($preliminaryDeadline['fecha_limite_global'])->startOfDay();
            $today = today()->startOfDay();

            if ($today->greaterThan($globalLimit)) {
                throw ValidationException::withMessages([
                    'resultado_final' => 'El dictamen preliminar no puede emitirse después de los 60 días naturales desde la publicación.',
                ]);
            }

            if ($today->lessThan($preliminaryMinimum)) {
                throw ValidationException::withMessages([
                    'resultado_final' => 'El dictamen preliminar no puede emitirse antes de los 15 días hábiles posteriores al cierre de recepción.',
                ]);
            }

            if ($today->greaterThan($preliminaryMaximum)) {
                throw ValidationException::withMessages([
                    'resultado_final' => 'El dictamen preliminar no puede emitirse después de los 30 días hábiles posteriores al cierre de recepción.',
                ]);
            }

            if ($postulacion->estatus !== Postulacion::STATUS_APPROVED || $postulacion->resultado_final !== null) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Esta postulación ya no está pendiente en el segundo filtro.',
                ]);
            }

            if ($resultadoFinal === Postulacion::FINAL_STATUS_APPROVED) {
                $benefitedCount = $convocatoria->postulaciones()
                    ->where('estatus', Postulacion::STATUS_APPROVED)
                    ->where('resultado_final', Postulacion::FINAL_STATUS_APPROVED)
                    ->count();

                if ($benefitedCount >= $convocatoria->availablePositionsCount()) {
                    throw ValidationException::withMessages([
                        'resultado_final' => 'La convocatoria ya cubrió todas sus plazas disponibles. No se sustituirá automáticamente a otra persona; la Comisión debe registrar una decisión expresa que respete el cupo.',
                    ]);
                }
            }

            $this->saveResult($request, $postulacion, $resultadoFinal, $path, $procesoEjercido, $scheduleService);
        });
    }

    private function saveResult(
        Request $request,
        Postulacion $postulacion,
        string $resultadoFinal,
        string $path,
        ?string $procesoEjercido,
        ConvocatoriaScheduleService $scheduleService,
    ): void {
        $information = $postulacion->informacion ?? [];

        if ($procesoEjercido !== null) {
            $information['proceso_ejercido'] = $procesoEjercido;
        } else {
            unset($information['proceso_ejercido']);
        }

        $resultedAt = now();
        $postulacion->update([
            'resultado_final' => $resultadoFinal,
            'documento_resultado_path' => $path,
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC,
            'resultado_revisado_por' => $request->user()->id,
            'resultado_revisado_en' => $resultedAt,
            'documento_resultado_definitivo_path' => $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
                ? $path
                : null,
            'documento_resultado_definitivo_storage_disk' => $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
                ? Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC
                : null,
            'resultado_definitivo_revisado_por' => $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
                ? $request->user()->id
                : null,
            'resultado_definitivo_en' => $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
                ? $resultedAt
                : null,
            'informacion' => $information,
        ]);

        $convocatoria = $postulacion->convocatoria()->first();
        if ($convocatoria) {
            $details = $convocatoria->detalles_especificos ?? [];
            $details['cronograma'] = $scheduleService->calculate(
                $convocatoria,
                $resultedAt,
            );
            $convocatoria->update(['detalles_especificos' => $details]);
        }

        $applicant = $postulacion->user;
        abort_unless($applicant, 404);

        AuditLog::record('postulacion.final_result_recorded', $request->user(), $applicant, [
            'postulacion_id' => $postulacion->id,
            'convocatoria_id' => $postulacion->convocatoria_id,
            'resultado_final' => $resultadoFinal,
            'tipo_dictamen' => $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
                ? 'definitivo_beneficiado'
                : 'preliminar_no_beneficiado',
        ]);

        $message = $resultadoFinal === Postulacion::FINAL_STATUS_APPROVED
            ? 'El dictamen definitivo de la Comisión determina que resultaste beneficiado(a) para ocupar la plaza. Está sujeto a la verificación del proceso administrativo que se realiza ante el Tecnológico Nacional de México.'
            : 'El dictamen preliminar de la Comisión no resultó favorable: no resultaste beneficiado(a). Puedes presentar una inconformidad ante la Comisión Dictaminadora dentro de los 10 días naturales posteriores a esta notificación.';

        $applicant->notify(new PostulacionActualizada(
            $postulacion->load('convocatoria'),
            $message,
        ));
    }

    private function recordDefinitiveResult(
        Request $request,
        Postulacion $postulacion,
        string $path,
        ConvocatoriaScheduleService $scheduleService,
    ): void {
        DB::transaction(function () use ($request, $postulacion, $path, $scheduleService): void {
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
                    'convocatoria' => 'El dictamen definitivo se registra después del cierre de la convocatoria.',
                ]);
            }

            $schedule = $scheduleService->calculate(
                $convocatoria,
                $postulacion->resultado_revisado_en,
                now(),
            );
            $globalLimit = Carbon::parse($schedule['fecha_limite_global'])->startOfDay();

            if (today()->greaterThan($globalLimit)) {
                throw ValidationException::withMessages([
                    'documento_resultado' => 'El dictamen definitivo no puede registrarse después de los 60 días naturales desde la publicación.',
                ]);
            }

            if (! $postulacion->awaitsDefinitiveResult()) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Este expediente no está pendiente de dictamen definitivo sin inconformidad.',
                ]);
            }

            $finalizedAt = now();
            $postulacion->update([
                'documento_resultado_definitivo_path' => $path,
                'documento_resultado_definitivo_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC,
                'resultado_definitivo_revisado_por' => $request->user()->id,
                'resultado_definitivo_en' => $finalizedAt,
            ]);

            $details = $convocatoria->detalles_especificos ?? [];
            $preliminaryDate = $postulacion->resultado_revisado_en;
            $details['cronograma'] = $scheduleService->calculate(
                $convocatoria,
                $preliminaryDate,
                $finalizedAt,
            );
            $convocatoria->update([
                'estatus' => 'Cerrada',
                'detalles_especificos' => $details,
            ]);

            $applicant = $postulacion->user;
            abort_unless($applicant, 404);

            AuditLog::record('postulacion.definitive_result_recorded', $request->user(), $applicant, [
                'postulacion_id' => $postulacion->id,
                'convocatoria_id' => $postulacion->convocatoria_id,
                'resultado_final' => $postulacion->resultado_final,
                'tipo_dictamen' => 'definitivo_no_beneficiado_sin_inconformidad',
            ]);

            $applicant->notify(new PostulacionActualizada(
                $postulacion->load('convocatoria'),
                'La Comisión registró el dictamen definitivo firmado para tu expediente. No resultaste beneficiado(a); el dictamen preliminar no se convirtió automáticamente al concluir el plazo de inconformidad.',
            ));
        });
    }

    private function storePdf(UploadedFile $file, string $path): string
    {
        $path = $file->storeAs(
            dirname($path),
            basename($path),
            Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC,
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo guardar el PDF del resultado.');
        }

        return $path;
    }

    private function cleanupPdf(string $path): void
    {
        try {
            if (! Storage::disk(Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC)->delete($path)) {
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
