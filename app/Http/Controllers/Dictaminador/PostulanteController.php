<?php

namespace App\Http\Controllers\Dictaminador;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Notifications\PostulacionActualizada;
use App\Services\OneDriveDocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PostulanteController extends Controller
{
    public function index(Request $request): View
    {
        $convocatoriaId = $request->integer('convocatoria') ?: null;
        $convocatorias = Convocatoria::query()
            ->visibleToReviewer()
            ->withCount([
                'postulaciones',
                'postulaciones as primer_filtro_pendientes_count' => fn ($query) => $query
                    ->where('estatus', Postulacion::STATUS_ADMIN_APPROVED),
                'postulaciones as segundo_filtro_pendientes_count' => fn ($query) => $query
                    ->where('estatus', Postulacion::STATUS_APPROVED)
                    ->whereNull('resultado_final'),
                'postulaciones as postulantes_count' => fn ($query) => $query
                    ->selectRaw('COUNT(DISTINCT postulaciones.user_id)'),
            ])
            ->whereHas('postulaciones')
            ->when($convocatoriaId, fn ($query) => $query->whereKey($convocatoriaId))
            ->orderBy('tipo_personal')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('dictaminador.postulantes.index', [
            'convocatorias' => $convocatorias,
        ]);
    }

    public function firstFilter(Convocatoria $convocatoria): View
    {
        abort_unless($convocatoria->isVisibleToReviewer(), 404);
        abort_unless($convocatoria->isClosed(), 403, 'La documentación estará disponible al cierre de la convocatoria.');

        return view('dictaminador.postulantes.first-filter', [
            'convocatoria' => $convocatoria,
            'postulaciones' => $convocatoria->postulaciones()
                ->where('estatus', Postulacion::STATUS_ADMIN_APPROVED)
                ->with('documentos')
                ->orderBy('id')
                ->paginate(15),
        ]);
    }

    public function show(Postulacion $postulacion): View
    {
        $postulacion->load('convocatoria');
        abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);
        abort_unless($postulacion->convocatoria->isClosed(), 403);
        abort_unless($postulacion->estatus === Postulacion::STATUS_ADMIN_APPROVED, 404);

        return view('dictaminador.postulantes.show', [
            'postulacion' => $postulacion->load('documentos'),
        ]);
    }

    public function review(Request $request, Postulacion $postulacion): RedirectResponse
    {
        $postulacion->loadMissing('convocatoria');
        abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);

        $data = $request->validate([
            'estatus' => ['required', Rule::in([
                Postulacion::STATUS_APPROVED,
                Postulacion::STATUS_REJECTED,
            ])],
            'comentarios_revision' => [
                'required',
                'string',
                'max:5000',
            ],
        ]);
        $actor = $request->user();

        DB::transaction(function () use ($data, $postulacion, $actor): void {
            $convocatoria = Convocatoria::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->convocatoria_id);
            abort_unless($convocatoria->isVisibleToReviewer(), 404);
            $postulacion = Postulacion::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->id);

            if (! $convocatoria->isClosed()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'Solo se pueden revisar postulaciones al cierre de la convocatoria.',
                ]);
            }

            if ($postulacion->estatus !== Postulacion::STATUS_ADMIN_APPROVED) {
                throw ValidationException::withMessages([
                    'estatus' => 'Esta postulación ya fue revisada en el primer filtro.',
                ]);
            }

            $postulacion->update([
                'estatus' => $data['estatus'],
                'revisado_por' => $actor->id,
                'revisado_en' => now(),
                'comentarios_revision' => $data['comentarios_revision'],
            ]);

            $applicant = $postulacion->user;
            abort_unless($applicant, 404);

            AuditLog::record('postulacion.reviewed', $actor, $applicant, [
                'postulacion_id' => $postulacion->id,
                'convocatoria_id' => $postulacion->convocatoria_id,
                'estatus' => $postulacion->estatus,
            ]);

            $applicant->notify(new PostulacionActualizada(
                $postulacion->load('convocatoria'),
                $postulacion->estatus === Postulacion::STATUS_APPROVED
                    ? 'Tu postulación superó el primer filtro y continúa al segundo filtro.'
                    : 'Tu postulación no fue aprobada en el primer filtro. Revisa las observaciones.',
            ));
        });

        return redirect()->route('dictaminador.postulantes.show', $postulacion)
            ->with('status', 'El resultado del primer filtro fue guardado.');
    }

    public function document(
        Postulacion $postulacion,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        $postulacion->loadMissing('convocatoria');
        abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);
        abort_unless($postulacion->convocatoria->isClosed(), 403);
        abort_unless($postulacion->documento_path, 404);

        return $documentStorage->response(
            $postulacion->documento_storage_disk,
            $postulacion->documento_path,
            'expediente-'.$postulacion->id.'.pdf',
        );
    }
}
