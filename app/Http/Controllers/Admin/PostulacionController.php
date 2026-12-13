<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use App\Notifications\NuevaPostulacion;
use App\Notifications\PostulacionActualizada;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PostulacionController extends Controller
{
    public function index(): View
    {
        $postulacionRelations = [
            'convocatoria:id,titulo,fecha_inicio,fecha_fin,estatus',
            'inconformidad',
        ];

        if (in_array(auth()->user()->role, User::ADMINISTRATIVE_ROLES, true)) {
            $postulacionRelations[] = 'documentos';
            $postulacionRelations[] = 'versiones';
        }

        return view('admin.postulaciones.index', [
            'users' => User::query()
                ->where('role', User::ROLE_USER)
                ->whereHas('postulaciones')
                ->with([
                    'postulaciones' => fn ($query) => $query
                        ->with($postulacionRelations)
                        ->latest(),
                ])
                ->orderBy('name')
                ->paginate(20),
        ]);
    }

    public function returnForEditing(Request $request, Postulacion $postulacion): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'comentarios_revision' => ['required', 'string', 'min:3', 'max:5000'],
        ]);

        DB::transaction(function () use ($actor, $postulacion, $data): void {
            $convocatoria = Convocatoria::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->convocatoria_id);
            $postulacion = Postulacion::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->id);

            if ($postulacion->estatus !== Postulacion::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Solo se pueden devolver expedientes pendientes de dictamen.',
                ]);
            }

            if (! $convocatoria->isOpen()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'Solo se pueden devolver expedientes antes del cierre de la convocatoria.',
                ]);
            }

            if (! $convocatoria->acceptsEditingCorrections()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'El plazo para solicitar correcciones terminó dos días antes del cierre de recepción.',
                ]);
            }

            $applicant = $postulacion->user;
            abort_unless($applicant, 404);

            $postulacion->update([
                'estatus' => Postulacion::STATUS_RETURNED,
                'revisado_por' => $actor->id,
                'revisado_en' => now(),
                'comentarios_revision' => $data['comentarios_revision'],
                'devolucion_solicitada_en' => null,
            ]);

            AuditLog::record('postulacion.returned_for_editing', $actor, $applicant, [
                'postulacion_id' => $postulacion->id,
                'convocatoria_id' => $postulacion->convocatoria_id,
                'comentarios_revision' => $data['comentarios_revision'],
            ]);

            $applicant->notify(new PostulacionActualizada(
                $postulacion->load('convocatoria'),
                'Administración devolvió tu expediente para correcciones. Observaciones: '.$data['comentarios_revision'],
            ));

        });

        return redirect()->route('admin.postulaciones.index')
            ->with('status', 'El expediente fue devuelto al usuario para su edición.');
    }

    public function approveForDictaminador(
        Request $request,
        Postulacion $postulacion,
    ): RedirectResponse {
        $actor = $request->user();

        DB::transaction(function () use ($actor, $postulacion): void {
            $convocatoria = Convocatoria::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->convocatoria_id);
            $postulacion = Postulacion::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->id);

            if (! $convocatoria->isOpen()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'Solo se pueden validar expedientes durante el periodo de recepción.',
                ]);
            }

            if ($postulacion->estatus !== Postulacion::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Solo se pueden validar expedientes pendientes de revisión administrativa.',
                ]);
            }

            $postulacion->update([
                'estatus' => Postulacion::STATUS_ADMIN_APPROVED,
                'revisado_por' => $actor->id,
                'revisado_en' => now(),
                'comentarios_revision' => 'Expediente aprobado por Administración y enviado al primer filtro del dictaminador.',
                'devolucion_solicitada_en' => null,
            ]);

            $applicant = $postulacion->user;
            abort_unless($applicant, 404);

            AuditLog::record('postulacion.administratively_approved', $actor, $applicant, [
                'postulacion_id' => $postulacion->id,
                'convocatoria_id' => $convocatoria->id,
            ]);

            $applicant->notify(new PostulacionActualizada(
                $postulacion->load('convocatoria'),
                'Administración aprobó tu expediente. Ya quedó preparado para el primer filtro del dictaminador.',
            ));

            User::query()
                ->where('role', User::ROLE_REVIEWER)
                ->get()
                ->each(fn (User $reviewer) => $reviewer->notify(new NuevaPostulacion(
                    $postulacion,
                    'Expediente validado por Administración',
                    'Se recibió un expediente validado por Administración para la convocatoria '.$convocatoria->titulo.'.',
                )));
        });

        return redirect()->route('admin.postulaciones.index')
            ->with('status', 'El expediente fue aprobado y quedará disponible para el dictaminador al cierre de recepción.');
    }

    public function rejectForDictaminador(
        Request $request,
        Postulacion $postulacion,
    ): RedirectResponse {
        $actor = $request->user();
        $data = $request->validate([
            'comentarios_revision' => ['required', 'string', 'min:3', 'max:5000'],
        ]);

        DB::transaction(function () use ($actor, $postulacion, $data): void {
            $convocatoria = Convocatoria::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->convocatoria_id);
            $postulacion = Postulacion::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->id);

            if (! $convocatoria->isOpen()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'Solo se pueden rechazar expedientes durante el periodo de recepción.',
                ]);
            }

            if ($postulacion->estatus !== Postulacion::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Solo se pueden rechazar expedientes pendientes de revisión administrativa.',
                ]);
            }

            $postulacion->update([
                'estatus' => Postulacion::STATUS_ADMIN_REJECTED,
                'revisado_por' => $actor->id,
                'revisado_en' => now(),
                'comentarios_revision' => $data['comentarios_revision'],
                'devolucion_solicitada_en' => null,
            ]);

            $applicant = $postulacion->user;
            abort_unless($applicant, 404);

            AuditLog::record('postulacion.administratively_rejected', $actor, $applicant, [
                'postulacion_id' => $postulacion->id,
                'convocatoria_id' => $convocatoria->id,
                'comentarios_revision' => $data['comentarios_revision'],
            ]);

            $applicant->notify(new PostulacionActualizada(
                $postulacion->load('convocatoria'),
                'Administración rechazó tu expediente. Observaciones: '.$data['comentarios_revision'],
            ));
        });

        return redirect()->route('admin.postulaciones.index')
            ->with('status', 'El expediente fue rechazado administrativamente.');
    }
}
