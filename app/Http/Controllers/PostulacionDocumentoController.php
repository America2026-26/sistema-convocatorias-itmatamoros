<?php

namespace App\Http\Controllers;

use App\Models\Postulacion;
use App\Models\PostulacionDocumento;
use App\Models\PostulacionVersion;
use App\Models\User;
use App\Services\OneDriveDocumentStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PostulacionDocumentoController extends Controller
{
    public function show(
        Request $request,
        Postulacion $postulacion,
        PostulacionDocumento $documento,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        $user = $request->user();

        if ($user->role === User::ROLE_USER) {
            abort_unless((int) $postulacion->user_id === (int) $user->getAuthIdentifier(), 404);
        } elseif ($user->role !== User::ROLE_REVIEWER) {
            abort(403);
        }

        abort_unless((int) $documento->postulacion_id === (int) $postulacion->getKey(), 404);
        if ($user->role === User::ROLE_REVIEWER) {
            abort_unless($postulacion->convocatoria->isVisibleToReviewer(), 404);
            abort_unless($postulacion->convocatoria->isClosed(), 403);
        }

        return $this->documentResponse($documento, $documentStorage);
    }

    public function showForAdministrativeStaff(
        Request $request,
        Postulacion $postulacion,
        PostulacionDocumento $documento,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_unless(in_array($request->user()->role, User::ADMINISTRATIVE_ROLES, true), 403);
        abort_unless((int) $documento->postulacion_id === (int) $postulacion->getKey(), 404);

        return $this->documentResponse($documento, $documentStorage);
    }

    public function showVersionForAdministrativeStaff(
        Request $request,
        Postulacion $postulacion,
        PostulacionVersion $version,
        string $clave,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_unless(in_array($request->user()->role, User::ADMINISTRATIVE_ROLES, true), 403);
        abort_unless((int) $version->postulacion_id === (int) $postulacion->getKey(), 404);

        $documento = collect($version->documentos ?? [])
            ->first(fn (mixed $documento): bool => is_array($documento)
                && ($documento['clave'] ?? null) === $clave);

        abort_unless(
            is_array($documento)
                && is_string($documento['storage_disk'] ?? null)
                && is_string($documento['path'] ?? null),
            404,
        );

        return $documentStorage->response(
            $documento['storage_disk'],
            $documento['path'],
            'version-'.$version->numero_version.'-documento.pdf',
        );
    }

    private function documentResponse(
        PostulacionDocumento $documento,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        return $documentStorage->response(
            $documento->storage_disk,
            $documento->path,
            'documento-'.$documento->id.'.pdf',
        );
    }
}
