<?php

namespace Tests\Feature\Dictaminador;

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

    public function test_reviewer_can_view_an_appeal_and_resolve_it_as_procedent_with_a_new_pdf(): void
    {
        Storage::fake('local');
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
        $this->assertSame($inconformidad->documento_resolucion_path, $postulacion->documento_resultado_path);
        $this->assertSame($originalResultPath, $inconformidad->documento_resultado_original_path);
        Storage::disk('local')->assertExists($originalResultPath);
        Storage::disk('local')->assertExists($inconformidad->documento_resolucion_path);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.inconformidad_resolved',
            'actor_id' => $reviewer->id,
            'user_id' => $applicant->id,
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Aprobado')
            ->assertSee(route('postulaciones.resultado', $postulacion), false)
            ->assertSee('Procedente');
    }

    public function test_procedent_appeal_can_only_exercise_a_process_requested_by_the_applicant(): void
    {
        Storage::fake('local');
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
        $this->assertSame([], Storage::disk('local')->allFiles('resultados-inconformidad'));

        $this->patch(route('dictaminador.inconformidades.resolve', $inconformidad), [
            'decision' => Inconformidad::STATUS_PROCEDENTE,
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

    public function test_reviewer_can_resolve_an_appeal_as_not_procedent_without_changing_the_result_pdf(): void
    {
        Storage::fake('local');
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
            ->assertRedirect(route('dictaminador.inconformidades.show', $inconformidad));

        $inconformidad->refresh();
        $postulacion->refresh();
        $this->assertSame(Inconformidad::STATUS_NO_PROCEDENTE, $inconformidad->estatus);
        $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $postulacion->resultado_final);
        $this->assertSame($originalResultPath, $postulacion->documento_resultado_path);
        $this->assertNull($inconformidad->documento_resolucion_path);
        Storage::disk('local')->assertExists($originalResultPath);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('No aprobado')
            ->assertSee('No procedente');
    }

    public function test_reviewer_cannot_make_a_second_approval_for_a_convocatoria(): void
    {
        Storage::fake('local');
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
                'comentarios_resolucion' => 'La inconformidad procede.',
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'resultado.pdf',
                    "%PDF-1.4\nNuevo resultado\n%%EOF",
                ),
            ])
            ->assertSessionHasErrors('decision');

        $this->assertSame(Inconformidad::STATUS_PENDING, $inconformidad->refresh()->estatus);
        $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $postulacion->refresh()->resultado_final);
        $this->assertSame([], Storage::disk('local')->allFiles('resultados-inconformidad'));
        $this->assertDatabaseCount('notifications', 0);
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
            'documento_resultado_original_path' => $postulacion->documento_resultado_path,
            'documento_resultado_original_storage_disk' => $postulacion->documento_resultado_storage_disk,
        ]);
    }
}
