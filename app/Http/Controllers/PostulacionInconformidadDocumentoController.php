<?php

namespace App\Http\Controllers;

use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\OneDriveDocumentStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PostulacionInconformidadDocumentoController extends Controller
{
    public function show(
        Request $request,
        Postulacion $postulacion,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        $role = $request->user()->role;

        if ($role === User::ROLE_USER) {
            abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);
        } else {
            abort_unless(
                $request->user()->hasAdministrativeAccess() || $role === User::ROLE_REVIEWER,
                403,
            );
        }

        $inconformidad = $postulacion->inconformidad()->firstOrFail();
        if ($role === User::ROLE_REVIEWER) {
            abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);
        }

        return $documentStorage->response(
            $inconformidad->documento_storage_disk,
            $inconformidad->documento_path,
            'inconformidad-postulacion-'.$postulacion->id.'.pdf',
            $request->boolean('download'),
        );
    }

    public function preliminaryResult(
        Request $request,
        Inconformidad $inconformidad,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        $this->authorizeDocumentAccess($request, $inconformidad);
        abort_unless(
            $inconformidad->documento_resultado_original_path
                && $inconformidad->documento_resultado_original_storage_disk,
            404,
        );

        return $documentStorage->response(
            $inconformidad->documento_resultado_original_storage_disk,
            $inconformidad->documento_resultado_original_path,
            'dictamen-preliminar-postulacion-'.$inconformidad->postulacion_id.'.pdf',
            $request->boolean('download'),
        );
    }

    public function resolution(
        Request $request,
        Inconformidad $inconformidad,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        $this->authorizeDocumentAccess($request, $inconformidad);
        abort_unless(
            $inconformidad->documento_resolucion_path
                && $inconformidad->documento_resolucion_storage_disk,
            404,
        );

        return $documentStorage->response(
            $inconformidad->documento_resolucion_storage_disk,
            $inconformidad->documento_resolucion_path,
            'resolucion-definitiva-inconformidad-'.$inconformidad->id.'.pdf',
            $request->boolean('download'),
        );
    }

    private function authorizeDocumentAccess(Request $request, Inconformidad $inconformidad): void
    {
        $role = $request->user()->role;

        if ($role === User::ROLE_USER) {
            abort_unless(
                (int) $inconformidad->postulacion->user_id === (int) $request->user()->getAuthIdentifier(),
                404,
            );
        } else {
            abort_unless(
                $request->user()->hasAdministrativeAccess() || $role === User::ROLE_REVIEWER,
                403,
            );
        }

        if ($role === User::ROLE_REVIEWER) {
            abort_unless($inconformidad->postulacion->convocatoria->isVisibleToReviewer(), 404);
        }
    }
}
