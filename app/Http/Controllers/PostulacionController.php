<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\PostulacionDocumento;
use App\Models\User;
use App\Notifications\NuevaPostulacion;
use App\Notifications\SolicitudDevolucionPostulacion;
use App\Services\OneDriveDocumentStorage;
use App\Services\OneDriveStoragePaths;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PostulacionController extends Controller
{
    public function index(Request $request): View
    {
        return view('postulaciones.index', [
            'postulaciones' => Postulacion::query()
                ->with('convocatoria:id,titulo,tipo_personal,categoria_nivel')
                ->where('user_id', $request->user()->id)
                ->latest()
                ->paginate(15),
        ]);
    }

    public function show(Request $request, Postulacion $postulacion): View
    {
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);

        return view('postulaciones.show', [
            'postulacion' => $postulacion->load(['convocatoria', 'documentos', 'inconformidad']),
        ]);
    }

    public function requestEditing(Request $request, Postulacion $postulacion): RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_USER, 403);
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);

        DB::transaction(function () use ($request, $postulacion): void {
            $convocatoria = Convocatoria::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->convocatoria_id);
            $postulacion = Postulacion::query()
                ->lockForUpdate()
                ->findOrFail($postulacion->id);

            if ($postulacion->estatus !== Postulacion::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Solo puedes solicitar correcciones mientras tu postulación está pendiente.',
                ]);
            }

            if (! $convocatoria->isOpen()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'Solo puedes solicitar correcciones antes del cierre de la convocatoria.',
                ]);
            }

            if (! $convocatoria->acceptsEditingCorrections()) {
                throw ValidationException::withMessages([
                    'convocatoria' => 'El plazo de correcciones terminó dos días antes del cierre de recepción.',
                ]);
            }

            if ($postulacion->devolucion_solicitada_en !== null) {
                throw ValidationException::withMessages([
                    'postulacion' => 'Ya enviaste una solicitud de corrección para este expediente.',
                ]);
            }

            $postulacion->update([
                'devolucion_solicitada_en' => now(),
            ]);

            AuditLog::record('postulacion.editing_requested', $request->user(), $request->user(), [
                'postulacion_id' => $postulacion->id,
                'convocatoria_id' => $postulacion->convocatoria_id,
            ]);

            $postulacion->load(['user', 'convocatoria']);
            User::query()
                ->whereIn('role', User::ADMINISTRATIVE_ROLES)
                ->get()
                ->each(fn (User $admin) => $admin->notify(new SolicitudDevolucionPostulacion($postulacion)));
        });

        return redirect()->route('postulaciones.show', $postulacion)
            ->with('status', 'Tu solicitud de corrección fue enviada al administrador.');
    }

    public function edit(Request $request, Postulacion $postulacion): View
    {
        abort_unless($request->user()->role === User::ROLE_USER, 403);
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);
        abort_unless($postulacion->estatus === Postulacion::STATUS_RETURNED, 403);

        $postulacion->load('convocatoria');
        abort_unless($postulacion->convocatoria->isOpen(), 403);
        abort_unless($postulacion->convocatoria->acceptsEditingCorrections(), 403);
        $postulacion->load('documentos');

        return view('postulaciones.edit', [
            'postulacion' => $postulacion,
            'documentos' => $postulacion->convocatoria->applicantDocumentRequirements(),
        ]);
    }

    public function update(
        Request $request,
        Postulacion $postulacion,
        OneDriveDocumentStorage $documentStorage,
        OneDriveStoragePaths $storagePaths,
    ): RedirectResponse {
        abort_unless($request->user()->role === User::ROLE_USER, 403);
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);
        abort_unless($postulacion->estatus === Postulacion::STATUS_RETURNED, 403);

        $convocatoria = $postulacion->convocatoria;
        abort_unless($convocatoria->isOpen(), 403);
        abort_unless($convocatoria->acceptsEditingCorrections(), 403);

        $requirements = $convocatoria->applicantDocumentRequirements();
        $rules = [
            'informacion' => ['nullable', 'string', 'max:10000'],
            'perfil' => ['nullable', 'array'],
            'perfil.nombre_completo' => ['nullable', 'string', 'max:255'],
            'perfil.clave_presupuestal' => ['nullable', 'string', 'max:100'],
            'perfil.diagonal' => ['nullable', 'string', 'max:100'],
            'perfil.email' => ['nullable', 'email', 'max:255'],
            'perfil.antiguedad' => ['nullable', 'string', 'max:255'],
            'documentos' => ['nullable', 'array:'.implode(',', array_keys($requirements))],
            ...$this->closedProcessSelectionRules($convocatoria),
        ];

        foreach (array_keys($requirements) as $key) {
            $rules['documentos.'.$key] = ['nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'];
        }

        $data = $request->validate($rules);
        $replacementKeys = array_values(array_filter(
            array_keys($requirements),
            fn (string $key): bool => ($data['documentos'][$key] ?? null) instanceof UploadedFile,
        ));
        $information = $data['informacion'] ?? data_get($postulacion->informacion, 'texto');
        $existingProfile = data_get($postulacion->informacion, 'perfil', []);
        $submittedProfile = array_merge([
            'nombre_completo' => trim(collect([
                $request->user()->nombre,
                $request->user()->apellido_paterno,
                $request->user()->apellido_materno,
            ])->filter()->implode(' ')) ?: $request->user()->name,
            'clave_presupuestal' => $request->user()->clave_presupuestal
                ?? $request->user()->plaza_jornada,
            'diagonal' => $request->user()->diagonal,
            'email' => $request->user()->email,
            'antiguedad' => data_get($existingProfile, 'antiguedad', ''),
        ], $existingProfile, $data['perfil'] ?? []);
        $selectedProcesses = $data['procesos_solicitados']
            ?? data_get($postulacion->informacion, 'procesos_solicitados', []);
        $processesUpdated = $selectedProcesses !== data_get($postulacion->informacion, 'procesos_solicitados', []);
        $storedDocuments = [];

        try {
            $postulacion = DB::transaction(function () use (
                $request,
                $postulacion,
                $convocatoria,
                $requirements,
                $data,
                $information,
                $submittedProfile,
                $selectedProcesses,
                $processesUpdated,
                $replacementKeys,
                $documentStorage,
                $storagePaths,
                &$storedDocuments,
            ): Postulacion {
                $convocatoria = Convocatoria::query()
                    ->lockForUpdate()
                    ->findOrFail($convocatoria->id);
                $postulacion = Postulacion::query()
                    ->lockForUpdate()
                    ->findOrFail($postulacion->id);

                abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);

                if ($postulacion->estatus !== Postulacion::STATUS_RETURNED) {
                    throw ValidationException::withMessages([
                        'expediente' => 'Este expediente ya no está habilitado para edición.',
                    ]);
                }

                if (! $convocatoria->isOpen()) {
                    throw ValidationException::withMessages([
                        'expediente' => 'La convocatoria cerró y el expediente ya no se puede corregir.',
                    ]);
                }

                if (
                    $replacementKeys === []
                    && $information === data_get($postulacion->informacion, 'texto')
                    && ! $processesUpdated
                ) {
                    throw ValidationException::withMessages([
                        'expediente' => 'Actualiza al menos un documento o la información adicional antes de reenviar.',
                    ]);
                }

                $postulacion->load(['documentos', 'versiones']);
                $informationUpdated = $information !== data_get($postulacion->informacion, 'texto');
                $currentDocuments = $postulacion->documentos->keyBy('clave');
                $currentVersion = (int) ($postulacion->versiones->max('numero_version') ?? 0);

                if ($currentVersion === 0) {
                    $baselineDocuments = [];

                    foreach ($requirements as $key => $requirement) {
                        $documento = $currentDocuments->get($key);

                        if ($documento === null) {
                            continue;
                        }

                        $baselinePath = $storagePaths->postulacionDocument($postulacion, 1, $key);
                        if ($documentStorage->copyToSync(
                            $documento->storage_disk,
                            $documento->path,
                            $baselinePath,
                        )) {
                            $storedDocuments[] = [
                                'disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                                'path' => $baselinePath,
                            ];
                        }

                        $documento->update([
                            'path' => $baselinePath,
                            'storage_disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                        ]);
                        $baselineDocuments[] = [
                            'clave' => $key,
                            'nombre' => $requirement['label'],
                            'path' => $baselinePath,
                            'storage_disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                        ];
                    }

                    $postulacion->versiones()->create([
                        'numero_version' => 1,
                        'informacion' => $postulacion->informacion,
                        'documentos' => $baselineDocuments,
                        'enviado_por' => $postulacion->user_id,
                        'enviado_en' => $postulacion->created_at ?? now(),
                    ]);
                    $currentVersion = 1;
                }

                $nextVersion = $currentVersion + 1;
                $replacedDocumentKeys = [];
                $versionDocuments = [];

                foreach (array_keys($requirements) as $key) {
                    $file = $data['documentos'][$key] ?? null;
                    $documento = $currentDocuments->get($key);
                    $path = $storagePaths->postulacionDocument($postulacion, $nextVersion, $key);

                    if ($file instanceof UploadedFile) {
                        $path = $storagePaths->upload(
                            $file,
                            $path,
                            PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                        );
                        $storedDocuments[] = [
                            'disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                            'path' => $path,
                        ];
                        $replacedDocumentKeys[] = $key;
                    } elseif ($documento !== null) {
                        if ($documentStorage->copyToSync(
                            $documento->storage_disk,
                            $documento->path,
                            $path,
                        )) {
                            $storedDocuments[] = [
                                'disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                                'path' => $path,
                            ];
                        }
                    } else {
                        continue;
                    }

                    if ($documento) {
                        $documento->update([
                            'path' => $path,
                            'storage_disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                        ]);
                    } else {
                        $postulacion->documentos()->create([
                            'clave' => $key,
                            'nombre' => $requirements[$key]['label'],
                            'path' => $path,
                            'storage_disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                        ]);
                    }

                    $versionDocuments[] = [
                        'clave' => $key,
                        'nombre' => $requirements[$key]['label'],
                        'path' => $path,
                        'storage_disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                    ];
                }

                $updatedInformation = [
                    'texto' => $information,
                    'perfil' => [
                        ...data_get($postulacion->informacion, 'perfil', []),
                        'nombre_completo' => $submittedProfile['nombre_completo'],
                        'clave_presupuestal' => $submittedProfile['clave_presupuestal'],
                        'diagonal' => $submittedProfile['diagonal'],
                        'email' => $submittedProfile['email'],
                        'antiguedad' => $submittedProfile['antiguedad'],
                    ],
                    ...($convocatoria->tipo_concurso === 'Cerrada'
                        ? ['procesos_solicitados' => $selectedProcesses]
                        : []),
                ];
                $postulacion->update([
                    'estatus' => Postulacion::STATUS_PENDING,
                    'informacion' => $updatedInformation,
                    'revisado_por' => null,
                    'revisado_en' => null,
                    'comentarios_revision' => null,
                    'devolucion_solicitada_en' => null,
                    'resultado_final' => null,
                    'documento_resultado_path' => null,
                    'documento_resultado_storage_disk' => null,
                    'resultado_revisado_por' => null,
                    'resultado_revisado_en' => null,
                    'documento_resultado_definitivo_path' => null,
                    'documento_resultado_definitivo_storage_disk' => null,
                    'resultado_definitivo_revisado_por' => null,
                    'resultado_definitivo_en' => null,
                ]);
                $postulacion->versiones()->create([
                    'numero_version' => $nextVersion,
                    'informacion' => $updatedInformation,
                    'documentos' => $versionDocuments,
                    'enviado_por' => $request->user()->id,
                    'enviado_en' => now(),
                ]);

                AuditLog::record('postulacion.resubmitted', $request->user(), $request->user(), [
                    'postulacion_id' => $postulacion->id,
                    'convocatoria_id' => $postulacion->convocatoria_id,
                    'replaced_documents' => $replacedDocumentKeys,
                    'information_updated' => $informationUpdated,
                    'processes_updated' => $processesUpdated,
                ]);

                $postulacion->load(['user', 'convocatoria']);
                $message = 'Se actualizó un expediente de la convocatoria '
                    .$postulacion->convocatoria->titulo.'. Consulta el conteo de postulantes.';

                User::query()
                    ->whereIn('role', User::ADMINISTRATIVE_ROLES)
                    ->get()
                    ->each(fn (User $administrator) => $administrator->notify(new NuevaPostulacion(
                        $postulacion,
                        'Expediente actualizado para validación',
                        $message,
                    )));

                return $postulacion;
            });
        } catch (Throwable $exception) {
            $this->deleteStoredDocuments($storedDocuments, $documentStorage);

            throw $exception;
        }

        return redirect()->route('postulaciones.show', $postulacion)
            ->with('status', 'Tu expediente fue actualizado y enviado para revisión.');
    }

    public function create(Request $request, Convocatoria $convocatoria): View|RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_USER, 403);

        if (! $convocatoria->isOpen()) {
            return redirect()->route('convocatorias.show', $convocatoria)
                ->withErrors(['convocatoria' => 'Esta convocatoria no está recibiendo postulaciones.']);
        }

        $postulacionExistente = $convocatoria->postulaciones()
            ->where('user_id', $request->user()->id)
            ->first();

        if ($postulacionExistente) {
            return redirect()->route('postulaciones.show', $postulacionExistente);
        }

        return view('postulaciones.create', [
            'convocatoria' => $convocatoria,
            'documentos' => $convocatoria->applicantDocumentRequirements(),
        ]);
    }

    public function store(
        Request $request,
        Convocatoria $convocatoria,
        OneDriveDocumentStorage $documentStorage,
        OneDriveStoragePaths $storagePaths,
    ): RedirectResponse {
        abort_unless($request->user()->role === User::ROLE_USER, 403);

        if (! $convocatoria->isOpen()) {
            throw ValidationException::withMessages([
                'convocatoria' => 'Esta convocatoria no se encuentra abierta para recibir postulaciones.',
            ]);
        }

        if (Postulacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('user_id', $request->user()->id)
            ->exists()) {
            throw ValidationException::withMessages([
                'convocatoria' => 'Ya enviaste una postulación a esta convocatoria.',
            ]);
        }

        $requirements = $convocatoria->applicantDocumentRequirements();
        $rules = [
            'informacion' => ['nullable', 'string', 'max:10000'],
            'perfil' => ['required', 'array'],
            'perfil.nombre_completo' => ['required', 'string', 'max:255'],
            'perfil.clave_presupuestal' => ['required', 'string', 'max:100'],
            'perfil.diagonal' => ['required', 'string', 'max:100'],
            'perfil.email' => ['required', 'email', 'max:255'],
            'perfil.antiguedad' => ['required', 'string', 'max:255'],
            'documentos' => ['required', 'array:'.implode(',', array_keys($requirements))],
            ...$this->closedProcessSelectionRules($convocatoria),
        ];

        foreach (array_keys($requirements) as $key) {
            $rules['documentos.'.$key] = ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'];
        }

        $data = $request->validate($rules);
        $storedDocuments = [];
        $information = $data['informacion'] ?? null;
        $submittedProfile = $data['perfil'];
        $selectedProcesses = $data['procesos_solicitados'] ?? [];

        try {
            $postulacion = DB::transaction(function () use (
                $request,
                $convocatoria,
                $requirements,
                $data,
                $information,
                $submittedProfile,
                $selectedProcesses,
                $storagePaths,
                &$storedDocuments,
            ): Postulacion {
                $convocatoria = Convocatoria::query()
                    ->lockForUpdate()
                    ->findOrFail($convocatoria->id);

                if (! $convocatoria->isOpen()) {
                    throw ValidationException::withMessages([
                        'convocatoria' => 'Esta convocatoria ya no está recibiendo postulaciones.',
                    ]);
                }

                if (Postulacion::query()
                    ->where('convocatoria_id', $convocatoria->id)
                    ->where('user_id', $request->user()->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'convocatoria' => 'Ya enviaste una postulación a esta convocatoria.',
                    ]);
                }

                $postulacion = Postulacion::create([
                    'convocatoria_id' => $convocatoria->id,
                    'user_id' => $request->user()->id,
                    'estatus' => Postulacion::STATUS_PENDING,
                    'informacion' => [
                        'texto' => $information,
                        'perfil' => [
                            'nombre_completo' => $submittedProfile['nombre_completo'],
                            'clave_presupuestal' => $submittedProfile['clave_presupuestal'],
                            'diagonal' => $submittedProfile['diagonal'],
                            'email' => $submittedProfile['email'],
                            'antiguedad' => $submittedProfile['antiguedad'],
                            ...$request->user()->only([
                                'nombre',
                                'apellido_paterno',
                                'apellido_materno',
                                'curp',
                                'rfc',
                                'tipo_usuario',
                            ]),
                        ],
                        ...($convocatoria->tipo_concurso === 'Cerrada'
                            ? ['procesos_solicitados' => $selectedProcesses]
                            : []),
                    ],
                ]);

                $versionDocuments = [];

                foreach ($requirements as $key => $requirement) {
                    $path = $storagePaths->postulacionDocument($postulacion, 1, $key);
                    $path = $storagePaths->upload(
                        $data['documentos'][$key],
                        $path,
                        PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                    );
                    $storedDocuments[] = [
                        'disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                        'path' => $path,
                    ];

                    $postulacion->documentos()->create([
                        'clave' => $key,
                        'nombre' => $requirement['label'],
                        'path' => $path,
                        'storage_disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                    ]);
                    $versionDocuments[] = [
                        'clave' => $key,
                        'nombre' => $requirement['label'],
                        'path' => $path,
                        'storage_disk' => PostulacionDocumento::STORAGE_DISK_ONEDRIVE_SYNC,
                    ];
                }

                $postulacion->versiones()->create([
                    'numero_version' => 1,
                    'informacion' => $postulacion->informacion,
                    'documentos' => $versionDocuments,
                    'enviado_por' => $request->user()->id,
                    'enviado_en' => now(),
                ]);

                AuditLog::record('postulacion.created', $request->user(), $request->user(), [
                    'postulacion_id' => $postulacion->id,
                    'convocatoria_id' => $convocatoria->id,
                    'convocatoria' => $convocatoria->titulo,
                ]);

                User::query()
                    ->whereIn('role', User::ADMINISTRATIVE_ROLES)
                    ->get()
                    ->each(fn (User $administrator) => $administrator->notify(new NuevaPostulacion(
                        $postulacion,
                        'Nueva postulación para validación administrativa',
                        'Se recibió una nueva postulación pendiente de validación administrativa.',
                    )));

                return $postulacion;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->deleteStoredDocuments($storedDocuments, $documentStorage);

            throw ValidationException::withMessages([
                'convocatoria' => 'Ya enviaste una postulación a esta convocatoria.',
            ]);
        } catch (Throwable $exception) {
            $this->deleteStoredDocuments($storedDocuments, $documentStorage);

            throw $exception;
        }

        return redirect()->route('dashboard')
            ->with('status', 'Tu postulación fue enviada.');
    }

    /**
     * @param  list<array{disk: string, path: string}>  $documents
     */
    private function deleteStoredDocuments(
        array $documents,
        OneDriveDocumentStorage $documentStorage,
    ): void {
        foreach ($documents as $document) {
            try {
                if (! $documentStorage->delete($document['disk'], $document['path'])) {
                    Log::warning('No se pudo eliminar un documento de postulación.', $document);
                }
            } catch (Throwable $exception) {
                Log::warning('No se pudo eliminar un documento de postulación.', [
                    ...$document,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function closedProcessSelectionRules(Convocatoria $convocatoria): array
    {
        if ($convocatoria->tipo_concurso !== 'Cerrada') {
            return [];
        }

        return [
            'procesos_solicitados' => ['required', 'array', 'min:1', 'max:2'],
            'procesos_solicitados.*' => [
                'required',
                'string',
                'distinct:strict',
                Rule::in($convocatoria->availableClosedProcesses()),
            ],
        ];
    }

    public function document(
        Request $request,
        Postulacion $postulacion,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);
        abort_unless($postulacion->documento_path, 404);

        return $documentStorage->response(
            $postulacion->documento_storage_disk,
            $postulacion->documento_path,
            'expediente-'.$postulacion->id.'.pdf',
        );
    }

    public function resultDocument(
        Request $request,
        Postulacion $postulacion,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);
        abort_unless($postulacion->documento_resultado_path && $postulacion->documento_resultado_storage_disk, 404);

        return $documentStorage->response(
            $postulacion->documento_resultado_storage_disk,
            $postulacion->documento_resultado_path,
            'resultado-postulacion-'.$postulacion->id.'.pdf',
            true,
        );
    }

    public function definitiveResultDocument(
        Request $request,
        Postulacion $postulacion,
        OneDriveDocumentStorage $documentStorage,
    ): Response {
        abort_unless((int) $postulacion->user_id === (int) $request->user()->getAuthIdentifier(), 404);
        abort_unless(
            $postulacion->documento_resultado_definitivo_path
                && $postulacion->documento_resultado_definitivo_storage_disk,
            404,
        );

        return $documentStorage->response(
            $postulacion->documento_resultado_definitivo_storage_disk,
            $postulacion->documento_resultado_definitivo_path,
            'dictamen-definitivo-postulacion-'.$postulacion->id.'.pdf',
            true,
        );
    }
}
