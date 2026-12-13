<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Notifications\PostulacionActualizada;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('postulaciones:close-reception')]
#[Description('Cierra automáticamente el periodo de recepción y rechaza expedientes pendientes')]
class ClosePostulacionReception extends Command
{
    public function handle(): int
    {
        $rejectedCount = 0;

        Convocatoria::query()
            ->whereDate('fecha_fin', '<=', today())
            ->with(['postulaciones' => fn ($query) => $query
                ->whereIn('estatus', [
                    Postulacion::STATUS_PENDING,
                    Postulacion::STATUS_RETURNED,
                ])])
            ->chunkById(100, function ($convocatorias) use (&$rejectedCount): void {
                foreach ($convocatorias as $convocatoria) {
                    foreach ($convocatoria->postulaciones as $postulacion) {
                        DB::transaction(function () use ($convocatoria, $postulacion, &$rejectedCount): void {
                            $postulacion = Postulacion::query()
                                ->lockForUpdate()
                                ->findOrFail($postulacion->id);

                            if (! in_array($postulacion->estatus, [
                                Postulacion::STATUS_PENDING,
                                Postulacion::STATUS_RETURNED,
                            ], true)) {
                                return;
                            }

                            $postulacion->update([
                                'estatus' => Postulacion::STATUS_ADMIN_REJECTED,
                                'revisado_en' => now(),
                                'comentarios_revision' => 'Expediente rechazado automáticamente al concluir el periodo de recepción sin validación administrativa.',
                                'devolucion_solicitada_en' => null,
                            ]);

                            $applicant = $postulacion->user;
                            if ($applicant) {
                                $applicant->notify(new PostulacionActualizada(
                                    $postulacion->load('convocatoria'),
                                    'Tu expediente fue rechazado automáticamente porque finalizó el periodo de recepción sin validación administrativa.',
                                ));
                            }

                            AuditLog::record('postulacion.administratively_rejected_on_close', null, $applicant, [
                                'postulacion_id' => $postulacion->id,
                                'convocatoria_id' => $convocatoria->id,
                            ]);
                            $rejectedCount++;
                        });
                    }
                }
            });

        $this->info("Expedientes rechazados automáticamente: {$rejectedCount}.");

        return self::SUCCESS;
    }
}
