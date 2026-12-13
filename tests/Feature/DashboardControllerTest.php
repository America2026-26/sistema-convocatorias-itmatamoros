<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use App\Notifications\PostulacionActualizada;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_applicant_dashboard_shows_their_postulation_and_expedient_link(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria('No docente');
        $postulacion = Postulacion::query()->create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);
        $applicant->notify(new PostulacionActualizada($postulacion, 'Tu expediente está en revisión.'));

        $this->actingAs($applicant)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Mis postulaciones')
            ->assertSeeInOrder([
                'Mis postulaciones',
                '1',
                'Expedientes enviados',
                'Notificaciones nuevas',
                '1',
                'Consultar notificaciones',
            ])
            ->assertSee($convocatoria->titulo)
            ->assertSee('Pendiente')
            ->assertSee('Ver expediente')
            ->assertSee('Convocatoria 1 de 1')
            ->assertDontSee('data-application-next', false)
            ->assertSee(route('postulaciones.show', $postulacion))
            ->assertViewHas('unreadNotificationsCount', 1)
            ->assertViewHas(
                'postulaciones',
                fn (Collection $postulaciones): bool => $postulaciones->count() === 1,
            );
    }

    public function test_applicant_dashboard_groups_teaching_plazas_and_shows_only_three_statuses(): void
    {
        $applicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3817',
        ]);

        User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3817',
        ]);
        User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3815',
        ]);

        $this->createConvocatoria('Docente', ['E3617']);
        $this->createConvocatoria('Docente', ['E3815']);

        $response = $this->actingAs($applicant)->get(route('dashboard'));

        $response->assertOk()
            ->assertSeeInOrder([
                'Nivel 17',
                'E3617',
                'E3717',
                'E3817',
                'Nivel 15',
                'E3615',
                'E3715',
                'E3815',
            ])
            ->assertSee('data-plaza-code="E3817"', false)
            ->assertSee('data-plaza-status="occupied"', false)
            ->assertSee('aria-label="Plaza E3817: Ocupada"', false)
            ->assertSee('data-plaza-code="E3815"', false)
            ->assertSee('data-plaza-status="occupied"', false)
            ->assertSee('aria-label="Plaza E3815: Ocupada"', false)
            ->assertSee('data-plaza-code="E3617"', false)
            ->assertSee('data-plaza-status="offered"', false)
            ->assertSee('aria-label="Plaza E3617: Ofertada en convocatoria vigente"', false)
            ->assertSee('data-plaza-code="E3607"', false)
            ->assertSee('data-plaza-status="none"', false)
            ->assertSee('aria-label="Plaza E3607: Sin oferta vigente"', false)
            ->assertDontSee('data-plaza-status="own"', false)
            ->assertDontSee('data-plaza-status="upcoming"', false)
            ->assertDontSee('data-plaza-status="available"', false)
            ->assertSee('bg-emerald-100', false)
            ->assertSee('bg-slate-200', false)
            ->assertSee('Significado de los colores')
            ->assertSee('Verde: ofertada en convocatoria vigente')
            ->assertSee('Gris: plaza ocupada')
            ->assertSee('Neutro: sin ocupante ni oferta vigente');
    }

    public function test_only_currently_active_convocatorias_mark_a_plaza_as_offered(): void
    {
        $this->travelTo('2026-11-25 12:00:00');
        $applicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
        ]);

        $this->createConvocatoria('Docente', ['E3617']);

        $futureConvocatoria = $this->createConvocatoria('Docente', ['E3717']);
        $futureConvocatoria->update([
            'fecha_inicio' => today()->addDay()->toDateString(),
        ]);

        $expiredConvocatoria = $this->createConvocatoria('Docente', ['E3817']);
        $expiredConvocatoria->update([
            'fecha_inicio' => today()->subMonth()->toDateString(),
            'fecha_fin' => today()->subDay()->toDateString(),
        ]);

        $closedConvocatoria = $this->createConvocatoria('Docente', ['E3615']);
        $closedConvocatoria->update(['estatus' => 'Cerrada']);

        $response = $this->actingAs($applicant)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('data-plaza-code="E3617"', false)
            ->assertSee('data-plaza-status="offered"', false)
            ->assertSee('data-plaza-code="E3717"', false)
            ->assertSee('data-plaza-code="E3817"', false)
            ->assertSee('data-plaza-code="E3615"', false)
            ->assertSee('Significado de los colores');

        foreach (['E3717', 'E3817', 'E3615'] as $code) {
            $response->assertSee('aria-label="Plaza '.$code.': Sin oferta vigente"', false);
        }

        $this->assertSame(
            count(Convocatoria::TEACHING_POSITIONS),
            preg_match_all('/data-plaza-status="(?:offered|occupied|none)"/', (string) $response->getContent()),
        );
    }

    public function test_applicant_can_view_their_returned_expedient_when_sql_server_returns_the_foreign_key_as_a_string(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria('No docente');
        $postulacion = Postulacion::query()->create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_RETURNED,
            'informacion' => ['texto' => 'Datos adicionales enviados.'],
        ]);
        $documentPath = UploadedFile::fake()->create('documento.pdf', 50, 'application/pdf')
            ->store('postulaciones/'.$postulacion->id, 'local');
        $documento = $postulacion->documentos()->create([
            'clave' => 'solicitud_cv',
            'nombre' => 'Solicitud en PDF',
            'path' => $documentPath,
        ]);
        $userId = (string) $applicant->getKey();
        $applicant->setAttribute($applicant->getKeyName(), $userId);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Datos adicionales enviados.')
            ->assertSee('Editar expediente')
            ->assertSee(route('postulaciones.documento-requerido', [$postulacion, $documento]), false);

        $this->get(route('postulaciones.documento-requerido', [$postulacion, $documento]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_teacher_postulation_does_not_change_live_plaza_statuses(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');

        $applicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3817',
        ]);
        $otherApplicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3807',
        ]);
        $noDocenteApplicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3815',
        ]);

        $teachingConvocatoria = $this->createConvocatoria('Docente', ['E3617']);
        $noDocenteConvocatoria = $this->createConvocatoria('No docente');

        $documents = [];

        foreach (array_keys($teachingConvocatoria->applicantDocumentRequirements()) as $key) {
            $documents[$key] = UploadedFile::fake()->createWithContent(
                $key.'.pdf',
                "%PDF-1.4\nContenido de prueba\n%%EOF",
            );
        }

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $teachingConvocatoria), [
                'documentos' => $documents,
                'informacion' => 'Información adicional de prueba.',
                'perfil' => [
                    'nombre_completo' => 'Ana López Ruiz',
                    'clave_presupuestal' => 'DOC-TEST',
                    'diagonal' => 'DIA-TEST',
                    'email' => $applicant->email,
                    'antiguedad' => '3 años',
                ],
            ])
            ->assertRedirect(route('dashboard'));

        $postulacion = Postulacion::query()
            ->where('convocatoria_id', $teachingConvocatoria->id)
            ->where('user_id', $applicant->id)
            ->firstOrFail();

        $this->assertSame(Postulacion::STATUS_PENDING, $postulacion->estatus);

        $this->actingAs($applicant)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Tu postulación fue enviada.')
            ->assertSee('Ver expediente')
            ->assertSee(route('postulaciones.show', $postulacion), false);

        $expedienteResponse = $this->get(route('postulaciones.show', $postulacion));
        $expedienteResponse->assertOk()
            ->assertSee('Documentación enviada')
            ->assertSee('Información adicional de prueba.')
            ->assertSee('data-pdf-viewer', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('<iframe', false)
            ->assertSee('title="Visor de PDF"', false)
            ->assertSee('Abrir en pestaña nueva')
            ->assertSee('Pantalla completa')
            ->assertDontSee('Editar expediente')
            ->assertDontSee('name="documentos[', false);
        $this->assertSame(
            0,
            preg_match('/<iframe\b[^>]*\bsrc=/s', (string) $expedienteResponse->getContent()),
        );

        $documento = $postulacion->documentos()->firstOrFail();
        $this->get(route('postulaciones.documento-requerido', [$postulacion, $documento]))
            ->assertOk();

        Postulacion::query()->create([
            'convocatoria_id' => $noDocenteConvocatoria->id,
            'user_id' => $noDocenteApplicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);

        foreach ([$applicant, $otherApplicant] as $dashboardUser) {
            $this->actingAs($dashboardUser)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('data-plaza-code="E3817"', false)
                ->assertSee('data-plaza-status="occupied"', false)
                ->assertSee('aria-label="Plaza E3817: Ocupada"', false)
                ->assertDontSee(route('home', ['plaza' => 'E3817']).'#convocatorias', false)
                ->assertSee('data-plaza-code="E3815"', false)
                ->assertSee('data-plaza-status="occupied"', false)
                ->assertDontSee(route('home', ['plaza' => 'E3815']).'#convocatorias', false)
                ->assertSee('data-plaza-code="E3617"', false)
                ->assertSee('data-plaza-status="offered"', false)
                ->assertSee(route('home', ['plaza' => 'E3617']).'#convocatorias', false)
                ->assertDontSee('data-plaza-status="upcoming"', false);
        }

        $postulacion->update(['estatus' => Postulacion::STATUS_APPROVED]);

        $this->actingAs($otherApplicant)
            ->get(route('dashboard'))
            ->assertSee('aria-label="Plaza E3817: Ocupada"', false);

        $postulacion->update(['estatus' => Postulacion::STATUS_REJECTED]);

        $this->actingAs($otherApplicant)
            ->get(route('dashboard'))
            ->assertSee('aria-label="Plaza E3817: Ocupada"', false);
    }

    /**
     * @param  array<int, string>  $plazaCodes
     */
    private function createConvocatoria(string $tipoPersonal, array $plazaCodes = []): Convocatoria
    {
        return Convocatoria::query()->create([
            'titulo' => 'Convocatoria de prueba',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => $tipoPersonal,
            'categoria_nivel' => 'Profesor Asociado',
            'plaza_disponible' => '2 plazas',
            'jornada_horario' => 'Tiempo completo',
            'salario' => '18000.00',
            'fecha_inicio' => today()->toDateString(),
            'fecha_fin' => today()->addMonth()->toDateString(),
            'estatus' => 'Activa',
            'requisitos_especificos' => 'Requisitos de prueba.',
            'detalles_especificos' => [
                'plazas_seleccionadas' => $plazaCodes,
            ],
        ]);
    }
}
