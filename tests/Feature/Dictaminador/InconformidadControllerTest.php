<?php

namespace Tests\Feature\Dictaminador;

use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InconformidadControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewer_can_rectify_a_preliminary_decision_and_publish_a_signed_definitive_result(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'name' => 'Nombre privado del aspirante',
        ]);
        $convocatoria = $this->createConvocatoria();
        $originalResultPath = 'dictamenes/resultado-no-aprobado.pdf';
        Storage::disk('local')->put($originalResultPath, "%PDF-1.4\nResultado original\n%%EOF");
        $postulacion = $this->createRejectedPostulacion($applicant, $convocatoria, $originalResultPath);
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.inconformidades.index'))
            ->assertOk()
            ->assertSee('Seguimiento de inconformidades')
            ->assertSee('Pendiente')
            ->assertSee('Expediente #'.$postulacion->id)
            ->assertDontSee($applicant->name);

        $this->get(route('dictaminador.inconformidades.show', $inconformidad))
            ->assertOk()
            ->assertSee('Motivo de inconformidad')
            ->assertSee($inconformidad->motivo)
            ->assertSee('Dictamen preliminar que se revisa')
            ->assertSee(route('dictaminador.inconformidades.preliminary-result', $inconformidad), false)
            ->assertSee('data-pdf-viewer', false)
            ->assertSee('Pantalla completa')
            ->assertSee('documento_resultado')
            ->assertDontSee($applicant->name);

        $this->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
            'decision' => Inconformidad::STATUS_PROCEDENTE,
            'comentarios_resolucion' => 'Se confirma la procedencia de la inconformidad.',
        ])->assertSessionHasErrors('documento_resultado');

        $newOfficialPdf = UploadedFile::fake()->createWithContent(
            'resultado-actualizado.pdf',
            "%PDF-1.4\nNuevo resultado oficial\n%%EOF",
        );

        $this->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
            'decision' => Inconformidad::STATUS_PROCEDENTE,
            'resultado_definitivo' => Postulacion::FINAL_STATUS_APPROVED,
            'comentarios_resolucion' => 'Se confirma la procedencia de la inconformidad.',
            'documento_resultado' => $newOfficialPdf,
        ])
            ->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad))
            ->assertSessionHas('status');

        $inconformidad->refresh();
        $postulacion->refresh();
        $this->assertSame(Inconformidad::STATUS_PROCEDENTE, $inconformidad->estatus);
        $this->assertSame($reviewer->id, $inconformidad->revisado_por);
        $this->assertSame(Postulacion::FINAL_STATUS_APPROVED, $postulacion->resultado_final);
        $this->assertSame($originalResultPath, $postulacion->documento_resultado_path);
        $this->assertSame($originalResultPath, $inconformidad->documento_resultado_original_path);
        $this->assertSame($inconformidad->documento_resolucion_path, $postulacion->documento_resultado_definitivo_path);
        $this->assertSame($reviewer->id, $postulacion->resultado_definitivo_revisado_por);
        $this->assertNotNull($postulacion->resultado_definitivo_en);
        Storage::disk('local')->assertExists($originalResultPath);
        $this->assertSame('onedrive_sync', $inconformidad->documento_resolucion_storage_disk);
        Storage::disk('onedrive_sync')->assertExists($inconformidad->documento_resolucion_path);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);
        $adminNotification = $admin->notifications()->firstOrFail();
        $this->assertSame(
            route('admin.inconformidades.show', $inconformidad),
            $adminNotification->data['url'],
        );
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.inconformidad_resolved',
            'actor_id' => $reviewer->id,
            'user_id' => $applicant->id,
        ]);
        $auditLog = AuditLog::query()
            ->where('event', 'postulacion.inconformidad_resolved')
            ->firstOrFail();
        $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $auditLog->details['resultado_preliminar']);
        $this->assertSame(Postulacion::FINAL_STATUS_APPROVED, $auditLog->details['resultado_definitivo']);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Beneficiado(a)')
            ->assertSee(route('postulaciones.resultado', $postulacion), false)
            ->assertSee(route('postulaciones.resultado-definitivo', $postulacion), false)
            ->assertSee('Dictamen rectificado');

        $this->get(route('postulaciones.inconformidades.resolution', $inconformidad))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="resolucion-definitiva-inconformidad-'.$inconformidad->id.'.pdf"');
    }

    public function test_procedent_appeal_can_only_exercise_a_process_requested_by_the_applicant(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $convocatoria->update([
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'procesos_cerrados' => ['promocion', 'regularizacion'],
            ],
        ]);
        $postulacion = $this->createRejectedPostulacion($applicant, $convocatoria);
        $postulacion->update([
            'informacion' => ['procesos_solicitados' => ['promocion', 'regularizacion']],
        ]);
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
                'decision' => Inconformidad::STATUS_PROCEDENTE,
                'resultado_definitivo' => Postulacion::FINAL_STATUS_APPROVED,
                'comentarios_resolucion' => 'La inconformidad procede.',
                'proceso_ejercido' => 'compactacion',
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'resultado-invalido.pdf',
                    "%PDF-1.4\nResultado\n%%EOF",
                ),
            ])
            ->assertSessionHasErrors('proceso_ejercido');

        $this->assertSame(
            Postulacion::FINAL_STATUS_NOT_APPROVED,
            $postulacion->refresh()->resultado_final,
        );
        $this->assertSame([], Storage::disk('onedrive_sync')->allFiles('resultados-inconformidad'));

        $this->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
            'decision' => Inconformidad::STATUS_PROCEDENTE,
            'resultado_definitivo' => Postulacion::FINAL_STATUS_APPROVED,
            'comentarios_resolucion' => 'La inconformidad procede.',
            'proceso_ejercido' => 'promocion',
            'documento_resultado' => UploadedFile::fake()->createWithContent(
                'resultado-valido.pdf',
                "%PDF-1.4\nResultado\n%%EOF",
            ),
        ])
            ->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad))
            ->assertSessionHas('status');

        $this->assertSame(
            'promocion',
            $postulacion->refresh()->informacion['proceso_ejercido'],
        );
    }

    public function test_reviewer_can_ratify_a_preliminary_decision_with_a_signed_definitive_result(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $originalResultPath = 'dictamenes/resultado-no-aprobado.pdf';
        Storage::disk('local')->put($originalResultPath, "%PDF-1.4\nResultado original\n%%EOF");
        $postulacion = $this->createRejectedPostulacion($applicant, $convocatoria, $originalResultPath);
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
                'decision' => Inconformidad::STATUS_NO_PROCEDENTE,
                'comentarios_resolucion' => 'No se encontraron elementos para cambiar el resultado.',
            ])
            ->assertSessionHasErrors('documento_resultado');

        $resolutionPdf = UploadedFile::fake()->createWithContent(
            'resolucion-ratificada.pdf',
            "%PDF-1.4\nResolución definitiva\n%%EOF",
        );

        $this->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
            'decision' => Inconformidad::STATUS_NO_PROCEDENTE,
            'resultado_definitivo' => Postulacion::FINAL_STATUS_APPROVED,
            'comentarios_resolucion' => 'No se encontraron elementos para cambiar el resultado.',
            'documento_resultado' => $resolutionPdf,
        ])->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad));

        $inconformidad->refresh();
        $postulacion->refresh();
        $this->assertSame(Inconformidad::STATUS_NO_PROCEDENTE, $inconformidad->estatus);
        $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $postulacion->resultado_final);
        $this->assertSame($originalResultPath, $postulacion->documento_resultado_path);
        $this->assertNotNull($inconformidad->documento_resolucion_path);
        Storage::disk('local')->assertExists($originalResultPath);
        Storage::disk('onedrive_sync')->assertExists($inconformidad->documento_resolucion_path);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('No beneficiado(a)')
            ->assertSee('Dictamen ratificado');
    }

    public function test_procedent_appeal_can_leave_the_final_result_not_approved(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = $this->createRejectedPostulacion($applicant, $convocatoria);
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
                'decision' => Inconformidad::STATUS_PROCEDENTE,
                'resultado_definitivo' => Postulacion::FINAL_STATUS_NOT_APPROVED,
                'comentarios_resolucion' => 'Se rectifica el fundamento, pero se conserva el resultado no aprobado.',
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'resolucion-rectificada.pdf',
                    "%PDF-1.4\nResolución definitiva\n%%EOF",
                ),
            ])
            ->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad));

        $this->assertSame(
            Postulacion::FINAL_STATUS_NOT_APPROVED,
            $postulacion->refresh()->resultado_final,
        );

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Dictamen rectificado')
            ->assertSee('La Comisión rectificó el dictamen, pero la resolución definitiva mantiene el resultado no aprobado.');
    }

    public function test_open_call_shows_the_commission_deadline_and_allows_late_resolution(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $this->travelTo('2026-01-22 12:00:00');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $convocatoria->forceFill(['fecha_publicacion' => '2026-01-01 08:00:00'])->save();
        $postulacion = $this->createRejectedPostulacion($applicant, $convocatoria);
        $postulacion->update(['resultado_revisado_en' => '2026-01-01 10:00:00']);
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.inconformidades.show', $inconformidad))
            ->assertOk()
            ->assertSee('La Comisión dispone de 10 días naturales después del cierre del periodo de inconformidad.')
            ->assertSee('Fecha límite: 21/01/2026')
            ->assertSee('El plazo venció; la Comisión debe registrar la resolución pendiente cuanto antes.');

        $this->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
            'decision' => Inconformidad::STATUS_NO_PROCEDENTE,
            'comentarios_resolucion' => 'Se ratifica el dictamen con fundamento en los criterios publicados.',
            'documento_resultado' => UploadedFile::fake()->createWithContent(
                'resolucion-tardia.pdf',
                "%PDF-1.4\nResolución definitiva\n%%EOF",
            ),
        ])->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad));

        $this->assertSame(Inconformidad::STATUS_NO_PROCEDENTE, $inconformidad->refresh()->estatus);
    }

    public function test_reviewer_cannot_benefit_an_appeal_after_all_positions_are_filled(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $alreadyApprovedApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $alreadyApprovedApplicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
        ]);
        $postulacion = $this->createRejectedPostulacion($applicant, $convocatoria);
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
                'decision' => Inconformidad::STATUS_PROCEDENTE,
                'resultado_definitivo' => Postulacion::FINAL_STATUS_APPROVED,
                'comentarios_resolucion' => 'La inconformidad procede.',
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'resultado.pdf',
                    "%PDF-1.4\nNuevo resultado\n%%EOF",
                ),
            ])
            ->assertSessionHasErrors('resultado_definitivo');

        $this->assertSame(Inconformidad::STATUS_PENDING, $inconformidad->refresh()->estatus);
        $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $postulacion->refresh()->resultado_final);
        $this->assertSame([], Storage::disk('onedrive_sync')->allFiles('resultados-inconformidad'));
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_reviewer_can_benefit_an_appeal_when_the_convocatoria_has_an_unfilled_position(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $alreadyBenefitedApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $convocatoria->forceFill([
            'plaza_disponible' => '2 plazas',
            'detalles_especificos' => ['plazas_disponibles' => 2],
        ])->save();
        Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $alreadyBenefitedApplicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
        ]);
        $postulacion = $this->createRejectedPostulacion($applicant, $convocatoria);
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
                'decision' => Inconformidad::STATUS_PROCEDENTE,
                'resultado_definitivo' => Postulacion::FINAL_STATUS_APPROVED,
                'comentarios_resolucion' => 'La Comisión rectifica el dictamen y beneficia al aspirante.',
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'resultado-segunda-plaza.pdf',
                    "%PDF-1.4\nResolución definitiva\n%%EOF",
                ),
            ])
            ->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad));

        $this->assertSame(
            Postulacion::FINAL_STATUS_APPROVED,
            $postulacion->refresh()->resultado_final,
        );
        $this->assertSame(Inconformidad::STATUS_PROCEDENTE, $inconformidad->refresh()->estatus);
    }

    public function test_a_procedent_appeal_can_rectify_reasons_without_approving_the_application(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $postulacion = $this->createRejectedPostulacion($applicant, $this->createConvocatoria());
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
                'decision' => Inconformidad::STATUS_PROCEDENTE,
                'resultado_definitivo' => Postulacion::FINAL_STATUS_NOT_APPROVED,
                'comentarios_resolucion' => 'Se rectifica la motivación y se conserva el resultado.',
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'resolucion-rectificada.pdf',
                    "%PDF-1.4\nResolución definitiva\n%%EOF",
                ),
            ])
            ->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad));

        $this->assertSame(
            Postulacion::FINAL_STATUS_NOT_APPROVED,
            $postulacion->refresh()->resultado_final,
        );
        $this->assertSame(Inconformidad::STATUS_PROCEDENTE, $inconformidad->refresh()->estatus);
        Storage::disk('onedrive_sync')->assertExists($inconformidad->documento_resolucion_path);
    }

    public function test_dashboard_links_to_the_pending_appeals_queue(): void
    {
        Storage::fake('local');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $postulacion = $this->createRejectedPostulacion($applicant, $this->createConvocatoria());
        $this->createInconformidad($postulacion);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.dashboard'))
            ->assertOk()
            ->assertSee('Inconformidades pendientes')
            ->assertSee('>1<', false)
            ->assertSee(route('dictaminador.inconformidades.index'), false);
    }

    public function test_reviewer_queue_groups_appeals_by_call_and_orders_anonymous_applications(): void
    {
        Storage::fake('local');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $betaCall = $this->createConvocatoria();
        $betaCall->update(['titulo' => 'Convocatoria Beta']);
        $alphaCall = $this->createConvocatoria();
        $alphaCall->update(['titulo' => 'Convocatoria Alfa']);

        $betaApplicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'name' => 'Nombre confidencial Beta',
        ]);
        $alphaFirstApplicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'name' => 'Nombre confidencial Alfa 1',
        ]);
        $alphaSecondApplicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'name' => 'Nombre confidencial Alfa 2',
        ]);
        $betaPostulacion = $this->createRejectedPostulacion($betaApplicant, $betaCall);
        $alphaFirstPostulacion = $this->createRejectedPostulacion($alphaFirstApplicant, $alphaCall);
        $alphaSecondPostulacion = $this->createRejectedPostulacion($alphaSecondApplicant, $alphaCall);
        $this->createInconformidad($betaPostulacion);
        $this->createInconformidad($alphaSecondPostulacion);
        $this->createInconformidad($alphaFirstPostulacion);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.inconformidades.index'))
            ->assertOk()
            ->assertSee(route('dictaminador.inconformidades.index'), false)
            ->assertSeeTextInOrder([
                'Convocatoria Alfa',
                'Expediente #'.$alphaFirstPostulacion->id,
                'Expediente #'.$alphaSecondPostulacion->id,
                'Convocatoria Beta',
                'Expediente #'.$betaPostulacion->id,
            ])
            ->assertDontSee($betaApplicant->name)
            ->assertDontSee($alphaFirstApplicant->name)
            ->assertDontSee($alphaSecondApplicant->name);
    }

    public function test_admin_can_view_but_cannot_resolve_an_appeal(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $postulacion = $this->createRejectedPostulacion($applicant, $this->createConvocatoria());
        $inconformidad = $this->createInconformidad($postulacion);

        $this->actingAs($admin)
            ->get(route('admin.inconformidades.show', $inconformidad))
            ->assertOk()
            ->assertSee('Solo lectura')
            ->assertSee($inconformidad->motivo)
            ->assertDontSee('Guardar resolución');

        $this->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
            'decision' => Inconformidad::STATUS_NO_PROCEDENTE,
            'comentarios_resolucion' => 'La decisión administrativa no debe ser aceptada.',
        ])->assertForbidden();

        $this->assertSame(Inconformidad::STATUS_PENDING, $inconformidad->refresh()->estatus);
    }

    private function createConvocatoria(): Convocatoria
    {
        return Convocatoria::create([
            'titulo' => 'Convocatoria para inconformidades',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'categoria_nivel' => 'Profesor Asociado',
            'plaza_disponible' => '1 plaza',
            'jornada_horario' => 'Tiempo completo',
            'salario' => '18000.00',
            'fecha_inicio' => today()->subDays(30)->toDateString(),
            'fecha_fin' => today()->subDays(1)->toDateString(),
            'estatus' => 'Cerrada',
            'requisitos_especificos' => 'Título profesional.',
            'detalles_especificos' => [],
        ]);
    }

    private function createRejectedPostulacion(
        User $applicant,
        Convocatoria $convocatoria,
        ?string $resultPath = null,
    ): Postulacion {
        return Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'resultado_revisado_en' => now()->subDays(11),
            'documento_resultado_path' => $resultPath,
            'documento_resultado_storage_disk' => $resultPath
                ? Postulacion::DOCUMENT_STORAGE_DISK_LOCAL
                : null,
        ]);
    }

    private function createInconformidad(Postulacion $postulacion): Inconformidad
    {
        $path = UploadedFile::fake()->createWithContent(
            'inconformidad.pdf',
            "%PDF-1.4\nSolicitud de segunda revisión\n%%EOF",
        )->store('inconformidades', 'local');

        return $postulacion->inconformidad()->create([
            'motivo' => 'Solicito revisar nuevamente el resultado.',
            'documento_path' => $path,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'estatus' => Inconformidad::STATUS_PENDING,
            'resultado_original' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'resultado_original_revisado_en' => $postulacion->resultado_revisado_en,
            'documento_resultado_original_path' => $postulacion->documento_resultado_path,
            'documento_resultado_original_storage_disk' => $postulacion->documento_resultado_storage_disk,
        ]);
    }
}
