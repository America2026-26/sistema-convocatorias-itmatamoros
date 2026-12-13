<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Notifications\InconformidadActualizada;
use App\Services\OneDriveStoragePaths;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PostulacionInconformidadController extends Controller
{
    public function store(
        Request $request,
        Postulacion $postulacion,
        OneDriveStoragePaths $storagePaths,
    ): RedirectResponse {
        abort_unless($request->user()->role === User::ROLE_USER, 403);
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);

        $validated = $request->validate([
            'motivo' => ['required', 'string', 'max:10000'],
            'documento' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
        ]);

        $path = $storagePaths->inconformidadDocument(
            $postulacion,
            'Escrito-'.Str::uuid().'.pdf',
        );
        $path = $validated['documento']->storeAs(
            dirname($path),
            basename($path),
            Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC,
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo guardar el PDF de inconformidad.');
        }

        try {
            DB::transaction(function () use ($request, $postulacion, $validated, $path): void {
                $postulacion = Postulacion::query()
                    ->lockForUpdate()
                    ->findOrFail($postulacion->id);

                abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);

                if (! $postulacion->hasAppealablePreliminaryResult()) {
                    throw ValidationException::withMessages([
                        'inconformidad' => 'La inconformidad se presenta únicamente contra el dictamen preliminar no aprobado emitido en el segundo filtro; la revisión documental del primer filtro no abre este plazo.',
                    ]);
                }

                if ($postulacion->inconformidad()->exists()) {
                    throw ValidationException::withMessages([
                        'inconformidad' => 'Este expediente ya tiene una inconformidad registrada.',
                    ]);
                }

                if (! $postulacion->isInconformidadPeriodOpen()) {
                    throw ValidationException::withMessages([
                        'inconformidad' => $this->inconformidadDeadlineMessage($postulacion),
                    ]);
                }

                $inconformidad = $postulacion->inconformidad()->create([
                    'motivo' => $validated['motivo'],
                    'documento_path' => $path,
                    'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC,
                    'estatus' => Inconformidad::STATUS_PENDING,
                    'resultado_original' => $postulacion->resultado_final,
                    'documento_resultado_original_path' => $postulacion->documento_resultado_path,
                    'documento_resultado_original_storage_disk' => $postulacion->documento_resultado_storage_disk,
                    'resultado_original_revisado_por' => $postulacion->resultado_revisado_por,
                    'resultado_original_revisado_en' => $postulacion->resultado_revisado_en,
                ]);

                AuditLog::record('postulacion.inconformidad_submitted', $request->user(), $request->user(), [
                    'postulacion_id' => $postulacion->id,
                    'convocatoria_id' => $postulacion->convocatoria_id,
                ]);

                $administrators = User::query()
                    ->whereIn('role', User::ADMINISTRATIVE_ROLES)
                    ->get();

                if ($administrators->isEmpty()) {
                    Log::warning('No hay administradores activos para recibir la copia de una inconformidad.', [
                        'inconformidad_id' => $inconformidad->id,
                        'postulacion_id' => $postulacion->id,
                    ]);
                } else {
                    Notification::send(
                        $administrators,
                        new InconformidadActualizada(
                            $inconformidad,
                            'Nueva inconformidad recibida',
                            'Se recibió una inconformidad para la convocatoria '.$postulacion->convocatoria->titulo.'.',
                        ),
                    );
                }
            });
        } catch (UniqueConstraintViolationException) {
            $this->cleanupPdf($path);

            throw ValidationException::withMessages([
                'inconformidad' => 'Este expediente ya tiene una inconformidad registrada.',
            ]);
        } catch (Throwable $exception) {
            $this->cleanupPdf($path);

            throw $exception;
        }

        return redirect()
            ->route('postulaciones.show', $postulacion)
            ->with('status', 'Tu escrito fue enviado a la Comisión Dictaminadora para su revisión.');
    }

    private function cleanupPdf(string $path): void
    {
        try {
            if (! Storage::disk(Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC)->delete($path)) {
                Log::warning('No se pudo limpiar un PDF de inconformidad temporal.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('No se pudo limpiar un PDF de inconformidad temporal.', [
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);
        }

    }

    private function inconformidadDeadlineMessage(Postulacion $postulacion): string
    {
        $deadline = $postulacion->inconformidadDeadline();

        return $deadline === null
            ? 'No se encontró la fecha del dictamen para determinar el plazo de inconformidad.'
            : 'El plazo de 10 días naturales para presentar una inconformidad venció el '.$deadline->format('d/m/Y').'.';
    }
}
