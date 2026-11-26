<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Inconformidad;
use App\Services\OneDriveDocumentStorage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class InconformidadController extends Controller
{
    public function index(): View
    {
        $inconformidades = Inconformidad::query()
            ->select('inconformidades.*')
            ->join('postulaciones', 'postulaciones.id', '=', 'inconformidades.postulacion_id')
            ->join('convocatorias', 'convocatorias.id', '=', 'postulaciones.convocatoria_id')
            ->leftJoin('users', 'users.id', '=', 'postulaciones.user_id')
            ->with(['postulacion.user', 'postulacion.convocatoria', 'revisor'])
            ->orderBy('convocatorias.titulo')
            ->orderBy('users.name')
            ->orderBy('inconformidades.postulacion_id')
            ->orderByDesc('inconformidades.created_at')
            ->paginate(15);

        return view('admin.inconformidades.index', [
            'inconformidades' => $inconformidades,
            'inconformidadesPorConvocatoria' => $inconformidades->getCollection()
                ->groupBy(fn (Inconformidad $inconformidad): int => (int) $inconformidad->postulacion->convocatoria_id),
            'pendientesCount' => Inconformidad::query()
                ->where('estatus', Inconformidad::STATUS_PENDING)
                ->count(),
        ]);
    }

    public function show(Inconformidad $inconformidad): View
    {
        return view('admin.inconformidades.show', [
            'inconformidad' => $inconformidad->load([
                'postulacion.user',
                'postulacion.convocatoria',
                'revisor',
            ]),
        ]);
    }

    public function preliminaryResult(
        Inconformidad $inconformidad,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_unless(
            $inconformidad->documento_resultado_original_path
                && $inconformidad->documento_resultado_original_storage_disk,
            404,
        );

        return $documentStorage->response(
            $inconformidad->documento_resultado_original_storage_disk,
            $inconformidad->documento_resultado_original_path,
            'dictamen-preliminar-postulacion-'.$inconformidad->postulacion_id.'.pdf',
        );
    }

    public function resolution(
        Inconformidad $inconformidad,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_unless(
            $inconformidad->documento_resolucion_path
                && $inconformidad->documento_resolucion_storage_disk,
            404,
        );

        return $documentStorage->response(
            $inconformidad->documento_resolucion_storage_disk,
            $inconformidad->documento_resolucion_path,
            'resolucion-definitiva-inconformidad-'.$inconformidad->id.'.pdf',
        );
    }
}
