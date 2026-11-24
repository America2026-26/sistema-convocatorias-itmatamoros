<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPostulacionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_user_expedients_and_return_pending_application_for_editing(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_PENDING);
        $documentPaths = $this->createDocuments($postulacion, $convocatoria);
        $documento = $postulacion->documentos()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.postulaciones.index'))
            ->assertOk()
            ->assertSee('<details', false)
            ->assertSee($applicant->name)
            ->assertSee($convocatoria->titulo)
            ->assertSee('Devolver expediente para edición')
            ->assertSee('data-return-modal', false)
            ->assertSee('data-return-open', false)
            ->assertSee('aria-modal="true"', false)
            ->assertDontSee('return confirm(', false)
            ->assertDontSee($documento->nombre)
            ->assertDontSee(route('admin.postulaciones.documento-requerido', [$postulacion, $documento]), false);

        $this->get(route('admin.postulaciones.documento-requerido', [$postulacion, $documento]))
            ->assertForbidden();
        $this->get('/admin/expedientes/'.$postulacion->id.'/documento')
            ->assertNotFound();

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Solicitar corrección')
            ->assertSee(route('postulaciones.request-editing', $postulacion), false);

        $this->post(route('postulaciones.request-editing', $postulacion))
            ->assertRedirect(route('postulaciones.show', $postulacion))
            ->assertSessionHas('status');

        $this->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Tu solicitud para corregir el expediente fue enviada')
            ->assertDontSee('Solicitar corrección');

        $this->get(route('postulaciones.documento-requerido', [$postulacion, $documento]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $postulacion->refresh();
        $this->assertNotNull($postulacion->devolucion_solicitada_en);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'type' => 'App\\Notifications\\SolicitudDevolucionPostulacion',
        ]);
        $adminNotification = $admin->notifications()->firstOrFail();
        $this->assertSame(route('admin.postulaciones.index'), $adminNotification->data['url']);

        $this->actingAs($applicant)
            ->from(route('postulaciones.show', $postulacion))
            ->followingRedirects()
            ->post(route('postulaciones.request-editing', $postulacion))
            ->assertOk()
            ->assertSee('Ya enviaste una solicitud de corrección para este expediente.')
            ->assertSee('role="alert"', false);
        $this->assertDatabaseCount('notifications', 1);

        $this->actingAs($admin)
            ->get(route('admin.postulaciones.index'))
            ->assertSee('Solicitud de corrección pendiente')
            ->assertSee('Aceptar solicitud y devolver para edición');

        $this->post(route('admin.postulaciones.return-for-editing', $postulacion))
            ->assertRedirect(route('admin.postulaciones.index'))
            ->assertSessionHas('status');

        $postulacion->refresh();
        $this->assertSame(Postulacion::STATUS_RETURNED, $postulacion->estatus);
        $this->assertSame($admin->id, $postulacion->revisado_por);
        $this->assertNull($postulacion->devolucion_solicitada_en);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);
        $applicantNotification = $applicant->notifications()->firstOrFail();
        $this->assertSame(
            'El administrador devolvió tu expediente para que puedas corregir tus documentos o información.',
            $applicantNotification->data['mensaje'],
        );
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.returned_for_editing',
            'actor_id' => $admin->id,
            'user_id' => $applicant->id,
        ]);

        foreach ($documentPaths as $path) {
            Storage::disk('local')->assertExists($path);
        }

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Editar expediente')
            ->assertSee(route('postulaciones.edit', $postulacion), false);

        $convocatoria->update(['estatus' => 'Cerrada']);
        $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.show', $postulacion))
            ->assertOk()
            ->assertSee('devuelto al usuario')
            ->assertDontSee('name="estatus" value="aprobada"', false)
            ->assertDontSee('name="estatus" value="rechazada"', false);
    }

    public function test_only_admin_can_list_and_return_applications(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_PENDING);

        $this->get(route('admin.postulaciones.index'))->assertRedirect(route('login'));

        foreach ([User::ROLE_USER, User::ROLE_REVIEWER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(route('admin.postulaciones.index'))->assertForbidden();
            $this->post(route('admin.postulaciones.return-for-editing', $postulacion))->assertForbidden();
        }
    }

    public function test_admin_cannot_return_an_already_decided_application(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_APPROVED);

        $this->actingAs($admin)
            ->from(route('admin.postulaciones.index'))
            ->post(route('admin.postulaciones.return-for-editing', $postulacion))
            ->assertRedirect(route('admin.postulaciones.index'))
            ->assertSessionHasErrors('postulacion');

        $this->assertSame(Postulacion::STATUS_APPROVED, $postulacion->refresh()->estatus);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'postulacion.returned_for_editing']);
    }

    public function test_applicant_cannot_request_edits_for_another_users_application(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_USER]);
        $otherApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createPostulacion($owner, $convocatoria, Postulacion::STATUS_PENDING);

        $this->actingAs($otherApplicant)
            ->post(route('postulaciones.request-editing', $postulacion))
            ->assertNotFound();

        $this->assertNull($postulacion->refresh()->devolucion_solicitada_en);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_applicant_cannot_request_edits_after_the_convocatoria_closes(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria([
            'estatus' => 'Cerrada',
            'fecha_fin' => today()->toDateString(),
        ]);
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_PENDING);

        $this->actingAs($applicant)
            ->from(route('postulaciones.show', $postulacion))
            ->followingRedirects()
            ->post(route('postulaciones.request-editing', $postulacion))
            ->assertOk()
            ->assertSee('Solo puedes solicitar correcciones antes del cierre de la convocatoria.')
            ->assertSee('role="alert"', false);

        $this->assertNull($postulacion->refresh()->devolucion_solicitada_en);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_applicant_can_add_a_required_document_missing_from_a_returned_expedient(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_RETURNED);
        $document = UploadedFile::fake()->createWithContent(
            'curriculum.pdf',
            "%PDF-1.4\nContenido de prueba\n%%EOF",
        );

        $this->actingAs($applicant)
            ->patch(route('postulaciones.update', $postulacion), [
                'documentos' => [
                    'cv_documentado' => $document,
                ],
            ])
            ->assertRedirect(route('postulaciones.show', $postulacion))
            ->assertSessionHas('status');

        $savedDocument = $postulacion->documentos()->where('clave', 'cv_documentado')->firstOrFail();
        $this->assertSame('Currículum Vitae documentado en PDF', $savedDocument->nombre);
        Storage::disk('local')->assertExists($savedDocument->path);
    }

    public function test_admin_cannot_return_pending_application_after_the_convocatoria_closes(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria([
            'estatus' => 'Cerrada',
            'fecha_fin' => today()->toDateString(),
        ]);
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_PENDING);

        $this->actingAs($admin)
            ->from(route('admin.postulaciones.index'))
            ->post(route('admin.postulaciones.return-for-editing', $postulacion))
            ->assertRedirect(route('admin.postulaciones.index'))
            ->assertSessionHasErrors('convocatoria');

        $this->assertSame(Postulacion::STATUS_PENDING, $postulacion->refresh()->estatus);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);
    }

    public function test_applicant_cannot_edit_an_expedient_until_an_admin_returns_it(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_PENDING);
        $originalText = data_get($postulacion->informacion, 'texto');

        $this->actingAs($applicant)
            ->get(route('postulaciones.edit', $postulacion))
            ->assertForbidden();

        $this->patch(route('postulaciones.update', $postulacion), [
            'informacion' => 'Cambio no autorizado',
        ])->assertForbidden();

        $this->assertSame(Postulacion::STATUS_PENDING, $postulacion->refresh()->estatus);
        $this->assertSame($originalText, data_get($postulacion->informacion, 'texto'));
    }

    public function test_applicant_cannot_edit_another_users_returned_expedient(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_USER]);
        $otherApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $postulacion = $this->createPostulacion($owner, $convocatoria, Postulacion::STATUS_RETURNED);

        $this->actingAs($otherApplicant)
            ->get(route('postulaciones.edit', $postulacion))
            ->assertNotFound();

        $this->patch(route('postulaciones.update', $postulacion), [
            'informacion' => 'Cambio ajeno',
        ])->assertNotFound();

        $this->assertSame('Información original', data_get($postulacion->refresh()->informacion, 'texto'));
    }

    public function test_applicant_can_replace_documents_and_resubmit_a_returned_expedient(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_RETURNED);
        $oldDocumentPaths = $this->createDocuments($postulacion, $convocatoria);
        $replacement = UploadedFile::fake()->createWithContent(
            'curriculum-corregido.pdf',
            "%PDF-1.4\nContenido de prueba\n%%EOF",
        );

        $this->actingAs($applicant)
            ->get(route('postulaciones.edit', $postulacion))
            ->assertOk()
            ->assertSee('Corregir expediente')
            ->assertSee('Ver PDF actual');

        $this->patch(route('postulaciones.update', $postulacion), [
            'informacion' => 'Información corregida.',
            'documentos' => [
                'cv_documentado' => $replacement,
            ],
        ])
            ->assertRedirect(route('postulaciones.show', $postulacion))
            ->assertSessionHas('status');

        $postulacion->refresh();
        $this->assertSame(Postulacion::STATUS_PENDING, $postulacion->estatus);
        $this->assertSame('Información corregida.', data_get($postulacion->informacion, 'texto'));
        $this->assertSame($applicant->email, data_get($postulacion->informacion, 'perfil.email'));
        $this->assertNull($postulacion->revisado_por);
        $this->assertNull($postulacion->revisado_en);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.resubmitted',
            'actor_id' => $applicant->id,
            'user_id' => $applicant->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $reviewer->id,
            'type' => 'App\\Notifications\\NuevaPostulacion',
        ]);

        $replacedDocument = $postulacion->documentos()->where('clave', 'cv_documentado')->firstOrFail();
        Storage::disk('local')->assertMissing($oldDocumentPaths['cv_documentado']);
        $this->assertSame('local', $replacedDocument->storage_disk);
        Storage::disk('local')->assertExists($replacedDocument->path);

        foreach ($oldDocumentPaths as $key => $path) {
            if ($key !== 'cv_documentado') {
                Storage::disk('local')->assertExists($path);
            }
        }

        $convocatoria->update(['estatus' => 'Cerrada']);
        $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.show', $postulacion))
            ->assertOk()
            ->assertSee('Aprobar')
            ->assertSee('No aprobar en primer filtro');

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertDontSee('Editar expediente')
            ->assertSee('Información corregida.');
    }

    public function test_applicant_must_change_information_or_documents_before_resubmitting(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_RETURNED);
        $documentPaths = $this->createDocuments($postulacion, $convocatoria);

        $this->actingAs($applicant)
            ->from(route('postulaciones.edit', $postulacion))
            ->patch(route('postulaciones.update', $postulacion), [
                'informacion' => 'Información original',
            ])
            ->assertRedirect(route('postulaciones.edit', $postulacion))
            ->assertSessionHasErrors('expediente');

        $this->assertSame(Postulacion::STATUS_RETURNED, $postulacion->refresh()->estatus);

        foreach ($documentPaths as $path) {
            Storage::disk('local')->assertExists($path);
        }
    }

    public function test_applicant_cannot_replace_a_document_with_a_non_pdf_file(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createPostulacion($applicant, $convocatoria, Postulacion::STATUS_RETURNED);
        $documentPaths = $this->createDocuments($postulacion, $convocatoria);

        $this->actingAs($applicant)
            ->patch(route('postulaciones.update', $postulacion), [
                'informacion' => 'Información original',
                'documentos' => [
                    'cv_documentado' => UploadedFile::fake()->create('curriculum.txt', 50, 'text/plain'),
                ],
            ])
            ->assertSessionHasErrors('documentos.cv_documentado');

        $this->assertSame(Postulacion::STATUS_RETURNED, $postulacion->refresh()->estatus);
        Storage::disk('local')->assertExists($documentPaths['cv_documentado']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createConvocatoria(array $overrides = []): Convocatoria
    {
        return Convocatoria::query()->create([
            'titulo' => 'Convocatoria de prueba',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'categoria_nivel' => 'Profesor Asociado',
            'plaza_disponible' => '2 plazas',
            'jornada_horario' => 'Tiempo completo',
            'salario' => '18000.00',
            'fecha_inicio' => today()->toDateString(),
            'fecha_fin' => today()->addMonth()->toDateString(),
            'estatus' => 'Activa',
            'requisitos_especificos' => 'Requisitos de prueba.',
            ...$overrides,
        ]);
    }

    private function createPostulacion(User $applicant, Convocatoria $convocatoria, string $status): Postulacion
    {
        return Postulacion::query()->create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => $status,
            'informacion' => [
                'texto' => 'Información original',
                'perfil' => ['email' => $applicant->email],
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function createDocuments(Postulacion $postulacion, Convocatoria $convocatoria): array
    {
        $paths = [];

        foreach ($convocatoria->applicantDocumentRequirements() as $key => $requirement) {
            $path = UploadedFile::fake()
                ->create($key.'.pdf', 50, 'application/pdf')
                ->store('postulaciones/'.$postulacion->id, 'local');

            $paths[$key] = $path;

            $postulacion->documentos()->create([
                'clave' => $key,
                'nombre' => $requirement['label'],
                'path' => $path,
            ]);
        }

        return $paths;
    }
}
