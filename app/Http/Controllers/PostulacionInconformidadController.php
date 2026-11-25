<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PostulacionInconformidadController extends Controller
{
    public function store(Request $request, Postulacion $postulacion): RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_USER, 403);
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);

        $validated = $request->validate([
            'motivo' => ['required', 'string', 'max:10000'],
            'documento' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
        ]);

        $path = $validated['documento']->store('inconformidades/'.$postulacion->id, 'local');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo guardar el PDF de inconformidad.');
        }

        try {
            DB::transaction(function () use ($request, $postulacion, $validated, $path): void {
                $postulacion = Postulacion::query()
                    ->lockForUpdate()
                    ->findOrFail($postulacion->id);

                abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);

                if (
                    $postulacion->estatus !== Postulacion::STATUS_APPROVED
                    || $postulacion->resultado_final !== Postulacion::FINAL_STATUS_NOT_APPROVED
                ) {
                    throw ValidationException::withMessages([
                        'inconformidad' => 'Solo puedes presentar una inconformidad si el segundo filtro fue no aprobado.',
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

                $postulacion->inconformidad()->create([
                    'motivo' => $validated['motivo'],
                    'documento_path' => $path,
                    'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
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
            ->with('status', 'Tu inconformidad fue enviada para una segunda revisión.');
    }

    private function cleanupPdf(string $path): void
    {
        try {
            if (! Storage::disk('local')->delete($path)) {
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
