<?php

namespace Tests\Feature\Admin;

use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InconformidadControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_consult_the_copy_and_both_official_documents(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $preliminaryPath = 'dictamenes/preliminar.pdf';
        $appealPath = 'inconformidades/solicitud.pdf';
        $resolutionPath = 'resultados-inconformidad/resolucion.pdf';
        Storage::disk('local')->put($preliminaryPath, "%PDF-1.4\nDictamen preliminar\n%%EOF");
        Storage::disk('local')->put($appealPath, "%PDF-1.4\nEscrito de inconformidad\n%%EOF");
        Storage::disk('local')->put($resolutionPath, "%PDF-1.4\nResolución definitiva\n%%EOF");
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
            'documento_resultado_path' => $preliminaryPath,
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);
        $inconformidad = $postulacion->inconformidad()->create([
            'motivo' => 'Solicito reconsiderar el dictamen preliminar.',
            'documento_path' => $appealPath,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'estatus' => Inconformidad::STATUS_PROCEDENTE,
            'resultado_original' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'documento_resultado_original_path' => $preliminaryPath,
            'documento_resultado_original_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'comentarios_resolucion' => 'La Comisión rectifica el dictamen.',
            'revisado_por' => $reviewer->id,
            'revisado_en' => now(),
            'documento_resolucion_path' => $resolutionPath,
            'documento_resolucion_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.inconformidades.index'))
            ->assertOk()
            ->assertSee('Seguimiento de inconformidades')
            ->assertSee('Rectificado')
            ->assertSee('Decisión del dictaminador:')
            ->assertSee('Rectificar el dictamen')
            ->assertSee('Responsable: '.$reviewer->name)
            ->assertSee(route('admin.inconformidades.show', $inconformidad), false);

        $this->get(route('admin.inconformidades.show', $inconformidad))
            ->assertOk()
            ->assertSee($applicant->name)
            ->assertSee('Dictamen preliminar impugnado')
            ->assertSee('Resolución definitiva de la Comisión')
            ->assertSee('Decisión adoptada:')
            ->assertSee('Dictaminador responsable: '.$reviewer->name)
            ->assertSee(route('admin.inconformidades.preliminary-result', $inconformidad), false)
            ->assertSee(route('admin.inconformidades.resolution', $inconformidad), false);

        $this->get(route('admin.inconformidades.preliminary-result', $inconformidad))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="dictamen-preliminar-postulacion-'.$postulacion->id.'.pdf"');

        $this->get(route('admin.inconformidades.resolution', $inconformidad))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="resolucion-definitiva-inconformidad-'.$inconformidad->id.'.pdf"');
    }

    public function test_non_admin_roles_cannot_access_administrative_copies(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $this->createConvocatoria()->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
        ]);
        $inconformidad = $postulacion->inconformidad()->create([
            'motivo' => 'Solicitud de revisión.',
            'documento_path' => 'inconformidades/solicitud.pdf',
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'estatus' => Inconformidad::STATUS_PENDING,
            'resultado_original' => Postulacion::FINAL_STATUS_NOT_APPROVED,
        ]);

        $this->get(route('admin.inconformidades.index'))->assertRedirect(route('login'));

        foreach ([$applicant, $reviewer] as $user) {
            $this->actingAs($user)
                ->get(route('admin.inconformidades.show', $inconformidad))
                ->assertForbidden();
        }
    }

    public function test_closed_call_resolution_deadline_uses_sixty_days_from_publication(): void
    {
        $this->travelTo('2026-01-02 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $convocatoria->forceFill([
            'tipo_concurso' => 'Cerrada',
            'fecha_publicacion' => '2026-01-01 08:00:00',
        ])->save();
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'resultado_revisado_en' => '2026-01-02 10:00:00',
        ]);
        $inconformidad = $postulacion->inconformidad()->create([
            'motivo' => 'Solicito revisar la aplicación del criterio.',
            'documento_path' => 'inconformidades/solicitud.pdf',
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'estatus' => Inconformidad::STATUS_PENDING,
            'resultado_original' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'resultado_original_revisado_en' => $postulacion->resultado_revisado_en,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.inconformidades.show', $inconformidad))
            ->assertOk()
            ->assertSee('La resolución debe emitirse dentro de los 60 días naturales siguientes a la publicación inicial de la convocatoria.')
            ->assertSee('Fecha límite: 02/03/2026');
    }

    private function createConvocatoria(): Convocatoria
    {
        return Convocatoria::create([
            'titulo' => 'Convocatoria para revisión administrativa',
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
