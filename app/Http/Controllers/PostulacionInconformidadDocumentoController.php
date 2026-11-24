<?php

namespace App\Http\Controllers;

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
            abort_unless(in_array($role, [User::ROLE_ADMIN, User::ROLE_REVIEWER], true), 403);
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
}
