<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\PostulacionDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostulacionInconformidadDocumentoControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_applicant_reviewer_and_admin_have_scoped_access_to_the_appeal_pdf(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $otherApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = Convocatoria::create([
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
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'documento_resultado_path' => 'dictamenes/preliminar.pdf',
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);
        $appealPath = 'inconformidades/solicitud.pdf';
        $resolutionPath = 'resultados-inconformidad/resolucion.pdf';
        Storage::disk('local')->put($appealPath, "%PDF-1.4\nInconformidad\n%%EOF");
        Storage::disk('local')->put('dictamenes/preliminar.pdf', "%PDF-1.4\nDictamen preliminar\n%%EOF");
        Storage::disk('local')->put($resolutionPath, "%PDF-1.4\nResolución definitiva\n%%EOF");
        $inconformidad = $postulacion->inconformidad()->create([
            'motivo' => 'Solicito una segunda revisión.',
            'documento_path' => $appealPath,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'estatus' => Inconformidad::STATUS_PROCEDENTE,
            'resultado_original' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'documento_resultado_original_path' => 'dictamenes/preliminar.pdf',
            'documento_resultado_original_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'documento_resolucion_path' => $resolutionPath,
            'documento_resolucion_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'revisado_en' => now(),
        ]);
        $ordinaryDocumentPath = 'postulaciones/documento-privado.pdf';
        Storage::disk('local')->put($ordinaryDocumentPath, "%PDF-1.4\nDocumento privado\n%%EOF");
        PostulacionDocumento::create([
            'postulacion_id' => $postulacion->id,
            'clave' => 'cv_documentado',
            'nombre' => 'Documento ordinario privado',
            'path' => $ordinaryDocumentPath,
            'storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.inconformidades.documento', $postulacion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="inconformidad-postulacion-'.$postulacion->id.'.pdf"');

        $this->get(route('postulaciones.inconformidades.documento', [
            'postulacion' => $postulacion,
            'download' => 1,
        ]))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="inconformidad-postulacion-'.$postulacion->id.'.pdf"');

        $this->get(route('postulaciones.inconformidades.preliminary-result', $inconformidad))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename="dictamen-preliminar-postulacion-'.$postulacion->id.'.pdf"');
        $this->get(route('postulaciones.inconformidades.resolution', $inconformidad))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename="resolucion-definitiva-inconformidad-'.$inconformidad->id.'.pdf"');

        $this->actingAs($otherApplicant)
            ->get(route('postulaciones.inconformidades.documento', $postulacion))
            ->assertNotFound();
        $this->get(route('postulaciones.inconformidades.resolution', $inconformidad))
            ->assertNotFound();

        $this->actingAs($reviewer)
            ->get(route('dictaminador.inconformidades.documento', $postulacion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->get(route('dictaminador.inconformidades.preliminary-result', $inconformidad))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->get(route('dictaminador.inconformidades.resolution', $inconformidad))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($admin)
            ->get(route('admin.postulaciones.index'))
            ->assertOk()
            ->assertSee($inconformidad->motivo)
            ->assertSee(route('admin.postulaciones.inconformidades.documento', $postulacion), false)
            ->assertSee('Descargar PDF de inconformidad')
            ->assertDontSee('Documento ordinario privado');

        $this->get(route('admin.postulaciones.inconformidades.documento', [
            'postulacion' => $postulacion,
            'download' => 1,
        ]))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="inconformidad-postulacion-'.$postulacion->id.'.pdf"');
    }
}
