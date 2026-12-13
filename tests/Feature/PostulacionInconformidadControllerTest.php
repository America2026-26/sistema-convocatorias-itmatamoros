<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostulacionInconformidadControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_applicant_can_submit_one_appeal_and_administrators_receive_a_copy(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria();
        $originalResultPath = 'dictamenes/resultado-original.pdf';
        Storage::disk('local')->put($originalResultPath, "%PDF-1.4\nResultado original\n%%EOF");
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'documento_resultado_path' => $originalResultPath,
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'resultado_revisado_por' => $reviewer->id,
            'resultado_revisado_en' => now(),
        ]);
        $pdf = UploadedFile::fake()->createWithContent(
            'inconformidad.pdf',
            "%PDF-1.4\nSolicitud de segunda revisión\n%%EOF",
        );

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Presentar inconformidad');

        $this->post(route('postulaciones.inconformidades.store', $postulacion), [
            'motivo' => 'Solicito revisar nuevamente el resultado y adjunto las razones.',
            'documento' => $pdf,
        ])
            ->assertRedirect(route('postulaciones.show', $postulacion))
            ->assertSessionHas('status');

        $inconformidad = $postulacion->inconformidad()->firstOrFail();
        $this->assertSame(Inconformidad::STATUS_PENDING, $inconformidad->estatus);
        $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $inconformidad->resultado_original);
        $this->assertSame($originalResultPath, $inconformidad->documento_resultado_original_path);
        $this->assertSame($reviewer->id, $inconformidad->resultado_original_revisado_por);
        $this->assertSame('onedrive_sync', $inconformidad->documento_storage_disk);
        Storage::disk('onedrive_sync')->assertExists($inconformidad->documento_path);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.inconformidad_submitted',
            'actor_id' => $applicant->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'type' => 'App\\Notifications\\InconformidadActualizada',
        ]);
        $adminNotification = $admin->notifications()->firstOrFail();
        $this->assertSame(
            route('admin.inconformidades.show', $inconformidad),
            $adminNotification->data['url'],
        );
        $this->assertSame('Nueva inconformidad recibida', $adminNotification->data['titulo']);

        $this->actingAs($admin)
            ->get(route('admin.inconformidades.show', $inconformidad))
            ->assertOk()
            ->assertSee('Copia administrativa')
            ->assertSee('Solicitud de inconformidad')
            ->assertSee($inconformidad->motivo)
            ->assertDontSee('Registrar resolución');

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Seguimiento de inconformidad')
            ->assertSee('Pendiente de revisión por la Comisión')
            ->assertSee('La Comisión dispone de 10 días naturales después del cierre del periodo de inconformidad.')
            ->assertSee('Fecha límite')
            ->assertSee(route('postulaciones.inconformidades.documento', $postulacion), false)
            ->assertSee('Descargar PDF de inconformidad');
    }

    public function test_applicant_can_submit_an_appeal_on_the_tenth_natural_day_after_the_decision(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $this->travelTo('2026-12-11 12:00:00');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $this->createConvocatoria()->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'resultado_revisado_en' => '2026-12-01 10:00:00',
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('11/12/2026');

        $this->post(route('postulaciones.inconformidades.store', $postulacion), [
            'motivo' => 'Solicito revisar nuevamente el resultado.',
            'documento' => UploadedFile::fake()->createWithContent(
                'inconformidad.pdf',
                "%PDF-1.4\nSolicitud\n%%EOF",
            ),
        ])
            ->assertRedirect(route('postulaciones.show', $postulacion))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('inconformidades', 1);
    }

    public function test_applicant_cannot_submit_an_appeal_after_ten_natural_days(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $this->travelTo('2026-12-12 12:00:00');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $this->createConvocatoria()->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'resultado_revisado_en' => '2026-12-01 10:00:00',
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('venció el 11/12/2026')
            ->assertSee('Plazo de inconformidad vencido')
            ->assertSee('disabled', false);

        $this->post(route('postulaciones.inconformidades.store', $postulacion), [
            'motivo' => 'Solicito revisar nuevamente el resultado.',
            'documento' => UploadedFile::fake()->createWithContent(
                'inconformidad.pdf',
                "%PDF-1.4\nSolicitud\n%%EOF",
            ),
        ])
            ->assertRedirect(route('postulaciones.show', $postulacion))
            ->assertSessionHasErrors('inconformidad');

        $this->assertDatabaseCount('inconformidades', 0);
        $this->assertSame([], Storage::disk('onedrive_sync')->allFiles('inconformidades'));
    }

    public function test_applicant_cannot_submit_an_appeal_after_approval_or_submit_a_second_appeal(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $approvedPostulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
        ]);

        $this->actingAs($applicant)
            ->post(route('postulaciones.inconformidades.store', $approvedPostulacion), [
                'motivo' => 'Quiero inconformarme.',
                'documento' => UploadedFile::fake()->createWithContent(
                    'inconformidad.pdf',
                    "%PDF-1.4\nSolicitud\n%%EOF",
                ),
            ])
            ->assertSessionHasErrors('inconformidad');

        $rejectedApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $rejectedPostulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $rejectedApplicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
        ]);
        $originalPath = UploadedFile::fake()->createWithContent(
            'inconformidad-original.pdf',
            "%PDF-1.4\nSolicitud original\n%%EOF",
        )->store('inconformidades', 'local');
        $rejectedPostulacion->inconformidad()->create([
            'motivo' => 'Solicitud original',
            'documento_path' => $originalPath,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'estatus' => Inconformidad::STATUS_PENDING,
            'resultado_original' => Postulacion::FINAL_STATUS_NOT_APPROVED,
        ]);

        $this->actingAs($rejectedApplicant)
            ->post(route('postulaciones.inconformidades.store', $rejectedPostulacion), [
                'motivo' => 'Una segunda solicitud.',
                'documento' => UploadedFile::fake()->createWithContent(
                    'segunda-inconformidad.pdf',
                    "%PDF-1.4\nSegunda solicitud\n%%EOF",
                ),
            ])
            ->assertSessionHasErrors('inconformidad');

        $this->assertDatabaseCount('inconformidades', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('inconformidades'));
    }

    public function test_first_filter_rejection_does_not_open_inconformity_period(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $this->createConvocatoria()->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_REJECTED,
            'revisado_en' => now(),
            'comentarios_revision' => 'No se integró el documento requerido.',
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Revisión documental del primer filtro')
            ->assertSee('El rechazo documental del primer filtro no inicia ese plazo.')
            ->assertDontSee('name="motivo"', false);

        $this->post(route('postulaciones.inconformidades.store', $postulacion), [
            'motivo' => 'Solicito revisar el rechazo documental.',
            'documento' => UploadedFile::fake()->createWithContent(
                'inconformidad.pdf',
                "%PDF-1.4\nSolicitud\n%%EOF",
            ),
        ])
            ->assertSessionHasErrors([
                'inconformidad' => 'La inconformidad se presenta únicamente contra el dictamen preliminar no aprobado emitido en el segundo filtro; la revisión documental del primer filtro no abre este plazo.',
            ]);

        $this->assertDatabaseCount('inconformidades', 0);
        $this->assertSame([], Storage::disk('onedrive_sync')->allFiles('inconformidades'));
    }

    public function test_appeal_requires_a_reason_and_a_valid_pdf(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $this->createConvocatoria()->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
        ]);

        $this->actingAs($applicant)
            ->post(route('postulaciones.inconformidades.store', $postulacion), [
                'motivo' => '',
                'documento' => UploadedFile::fake()->create('inconformidad.txt', 10, 'text/plain'),
            ])
            ->assertSessionHasErrors(['motivo', 'documento']);

        $this->assertDatabaseCount('inconformidades', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame([], Storage::disk('onedrive_sync')->allFiles('inconformidades'));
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
}
