<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DictaminadorWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private const EXPECTED_TEACHING_POSITION_CODES = [
        'E3617', 'E3717', 'E3817',
        'E3615', 'E3715', 'E3815',
        'E3613', 'E3713', 'E3813',
        'E3611', 'E3711', 'E3811',
        'E3609', 'E3709', 'E3809',
        'E3607', 'E3707', 'E3807',
    ];

    public function test_creating_convocatoria_defaults_close_date_to_ten_business_days(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['fecha_inicio'] = '2026-12-01';
        unset($data['fecha_fin']);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('2026-12-01', $convocatoria->fecha_inicio->format('Y-m-d'));
        $this->assertSame('2026-12-15', $convocatoria->fecha_fin->format('Y-m-d'));
    }

    public function test_docente_convocatoria_accepts_close_date_at_ten_business_day_limit(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['fecha_inicio'] = '2026-12-01';
        $data['fecha_fin'] = '2026-12-15';

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('2026-12-01', $convocatoria->fecha_inicio->format('Y-m-d'));
        $this->assertSame('2026-12-15', $convocatoria->fecha_fin->format('Y-m-d'));
    }

    public function test_docente_convocatoria_rejects_close_date_after_ten_business_days(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['fecha_inicio'] = '2026-12-01';
        $data['fecha_fin'] = '2026-12-16';

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('fecha_fin');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_non_docente_convocatoria_rejects_close_date_before_ten_business_days(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['tipo_personal'] = 'No docente';
        $data['fecha_inicio'] = '2026-12-01';
        $data['fecha_fin'] = '2026-12-14';
        $data['detalles'] = self::convocatoriaVariants()['no docente abierta'][2];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('fecha_fin');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_reviewer_visibility_period_uses_sixty_natural_days_from_publication(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $convocatoria = $this->createConvocatoria(['estatus' => 'Borrador']);

        $this->assertNull($convocatoria->fecha_publicacion);
        $this->assertFalse(Convocatoria::visibleToReviewer()->whereKey($convocatoria->id)->exists());

        $convocatoria->update(['estatus' => 'Activa']);
        $convocatoria->refresh();

        $this->assertSame('2026-12-01', $convocatoria->fecha_publicacion->toDateString());
        $this->assertSame('2027-01-30', $convocatoria->reviewerDeadline()->toDateString());

        $this->travelTo('2027-01-30 12:00:00');
        $this->assertTrue(Convocatoria::visibleToReviewer()->whereKey($convocatoria->id)->exists());

        $this->travelTo('2027-01-31 00:00:00');
        $this->assertFalse(Convocatoria::visibleToReviewer()->whereKey($convocatoria->id)->exists());

        $this->travelTo('2026-12-01 12:00:00');
        $noDocente = $this->createConvocatoria([
            'estatus' => 'Borrador',
            'tipo_personal' => 'No docente',
        ]);
        $noDocente->update(['estatus' => 'Activa']);
        $noDocente->refresh();

        $this->assertSame('2027-01-30', $noDocente->reviewerDeadline()->toDateString());
        $this->assertSame('días naturales', $noDocente->reviewerDeadlineUnit());

        $this->travelTo('2027-01-30 12:00:00');
        $this->assertTrue(Convocatoria::visibleToReviewer()->whereKey($noDocente->id)->exists());

        $this->travelTo('2027-01-31 00:00:00');
        $this->assertFalse(Convocatoria::visibleToReviewer()->whereKey($noDocente->id)->exists());
    }

    public function test_reviewer_cannot_access_an_expired_convocatoria_or_its_documents(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-01 12:00:00');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria([
            'titulo' => 'Proceso fuera de plazo',
            'estatus' => 'Cerrada',
            'fecha_fin' => today()->subDay(),
        ]);
        $convocatoria->forceFill(['fecha_publicacion' => '2026-10-01 12:00:00'])->save();
        $documentPath = UploadedFile::fake()->createWithContent(
            'expediente.pdf',
            "%PDF-1.4\nExpediente privado\n%%EOF",
        )->store('postulaciones', 'local');
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
            'documento_path' => $documentPath,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.convocatorias.index'))
            ->assertOk()
            ->assertDontSee($convocatoria->titulo);
        $this->get(route('dictaminador.postulantes.first-filter', $convocatoria))
            ->assertNotFound();
        $this->get(route('dictaminador.postulantes.document', $postulacion))
            ->assertNotFound();
    }

    public function test_admin_convocatoria_list_shows_general_deadline_and_schedule_warning(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->createConvocatoria([
            'titulo' => 'Cronograma fuera de plazo',
            'fecha_fin' => '2027-01-31',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.index'))
            ->assertOk()
            ->assertSee('Límite general: 30/01/2027')
            ->assertSee('El cierre previsto rebasa el límite general');
    }

    public function test_admin_can_open_published_convocatoria_detail_from_management_list(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria(['titulo' => 'Convocatoria visible para administración']);

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.index'))
            ->assertOk()
            ->assertSee('Ver convocatoria')
            ->assertSee(route('convocatorias.show', $convocatoria), false);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee($convocatoria->titulo)
            ->assertSee('Convocatoria Docente N°')
            ->assertSee('Las cuentas de dictaminador y administrador no pueden presentar postulaciones.')
            ->assertDontSee('Postularme');
    }

    public function test_reviewer_can_open_published_convocatoria_detail_from_reviewer_list(): void
    {
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria(['titulo' => 'Convocatoria visible para dictamen']);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.convocatorias.index'))
            ->assertOk()
            ->assertSee('Ver convocatoria')
            ->assertSee(route('convocatorias.show', $convocatoria), false);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee($convocatoria->titulo)
            ->assertSee('Convocatoria Docente N°')
            ->assertSee('Las cuentas de dictaminador y administrador no pueden presentar postulaciones.')
            ->assertDontSee('Postularme');
    }

    public function test_admin_creation_defaults_to_active_and_editing_can_change_status(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['fecha_inicio'] = '2026-12-01';
        $data['fecha_fin'] = '2026-12-15';
        unset($data['estatus']);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('Activa', $convocatoria->estatus);

        $this->put(route('admin.convocatorias.update', $convocatoria), [
            ...$data,
            'estatus' => 'Cerrada',
        ])->assertRedirect(route('admin.convocatorias.index'));

        $this->assertSame('Cerrada', $convocatoria->refresh()->estatus);
    }

    public function test_admin_can_create_update_and_delete_convocatorias_without_applicants(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);

        $this->post(route('admin.convocatorias.store'), $this->convocatoriaData())
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame($admin->id, $convocatoria->created_by);
        $this->assertSame('Abierta', $convocatoria->tipo_concurso);
        $this->assertSame('Docente', $convocatoria->tipo_personal);
        $this->assertSame($this->convocatoriaData()['detalles'], $convocatoria->detalles_especificos);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'convocatoria.created',
            'actor_id' => $admin->id,
        ]);

        $editResponse = $this->get(route('admin.convocatorias.edit', $convocatoria))
            ->assertOk()
            ->assertSee('Bases para concurso docente abierto')
            ->assertSee('Una convocatoria corresponde a un solo perfil de puesto y sus condiciones.')
            ->assertSee('Indica cuántas vacantes comparten este mismo perfil y condiciones.');
        $this->assertSame(
            1,
            preg_match(
                '/<input type="radio" name="detalles\[plazas_seleccionadas\]\[\]" value="E3617"\s+checked\b/',
                (string) $editResponse->getContent(),
            ),
        );

        $this->put(route('admin.convocatorias.update', $convocatoria), [
            ...$this->convocatoriaData(),
            'titulo' => 'Convocatoria actualizada',
            'detalles' => [
                ...$this->convocatoriaData()['detalles'],
                'perfil_academico' => 'Doctorado en Matemáticas.',
            ],
        ])->assertRedirect(route('admin.convocatorias.index'));
        $this->assertSame('Convocatoria actualizada', $convocatoria->refresh()->titulo);
        $this->assertSame('Doctorado en Matemáticas.', $convocatoria->detalles_especificos['perfil_academico']);
        $this->assertSame(['E3617'], $convocatoria->detalles_especificos['plazas_seleccionadas']);

        $this->delete(route('admin.convocatorias.destroy', $convocatoria))
            ->assertRedirect(route('admin.convocatorias.index'));
        $this->assertDatabaseMissing('convocatorias', ['id' => $convocatoria->id]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'convocatoria.updated',
            'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'convocatoria.deleted',
            'actor_id' => $admin->id,
        ]);
    }

    public function test_convocatoria_form_and_validation_use_fixed_personnel_and_contest_options(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.create'))
            ->assertOk()
            ->assertSee('aria-label="Volver a convocatorias"', false)
            ->assertSee('<select id="tipo_personal"', false)
            ->assertSee('<option value="Docente"', false)
            ->assertSee('<option value="No docente"', false)
            ->assertSee('<select id="tipo_concurso"', false)
            ->assertSee('<option value="Abierta"', false)
            ->assertSee('<option value="Cerrada"', false)
            ->assertSee('Continuar')
            ->assertDontSee('Área o materia');

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk()
            ->assertSee('aria-label="Cambiar tipo de convocatoria"', false)
            ->assertSee('Disciplina del área de conocimiento')
            ->assertSee('Perfil académico')
            ->assertSee('Documentación obligatoria');

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $response = $this->actingAs($admin)
                ->get(route('admin.convocatorias.create', [
                    'tipo_personal' => 'Docente',
                    'tipo_concurso' => $tipoConcurso,
                ]))
                ->assertOk()
                ->assertSee('Plazas docentes por jornada');

            $this->assertSame(
                18,
                substr_count((string) $response->getContent(), 'name="detalles[plazas_seleccionadas][]"'),
            );

            foreach (self::EXPECTED_TEACHING_POSITION_CODES as $code) {
                $response->assertSee('value="'.$code.'"', false);
            }
        }

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', ['tipo_personal' => 'Docente']))
            ->assertSessionHasErrors('tipo_concurso');

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), [
                ...$this->convocatoriaData(),
                'tipo_personal' => 'Otro',
            ])
            ->assertSessionHasErrors('tipo_personal');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_active_unexpired_convocatorias_reserve_plazas_when_creating_or_editing(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->createConvocatoria([
            'titulo' => 'Convocatoria que reserva plaza',
            'detalles_especificos' => [
                ...$this->convocatoriaData()['detalles'],
                'plazas_seleccionadas' => ['E3617'],
            ],
        ]);
        $convocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria en edición',
            'detalles_especificos' => [
                ...$this->convocatoriaData()['detalles'],
                'plazas_seleccionadas' => ['E3717'],
            ],
        ]);

        $createResponse = $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk()
            ->assertSee('value="E3617"', false)
            ->assertSee('value="E3717"', false);
        $this->assertSame(
            1,
            preg_match(
                '/value="E3617"\s+disabled\b/',
                (string) $createResponse->getContent(),
            ),
        );

        $editResponse = $this->get(route('admin.convocatorias.edit', $convocatoria))
            ->assertOk()
            ->assertSee('aria-label="Volver a convocatorias"', false);
        $this->assertSame(
            1,
            preg_match(
                '/<input[^>]*value="E3617"\s+disabled\b/',
                (string) $editResponse->getContent(),
            ),
        );
        $this->assertSame(
            1,
            preg_match(
                '/<input[^>]*value="E3717"\s+checked\b/',
                (string) $editResponse->getContent(),
            ),
        );

        $data = $this->convocatoriaData();
        $data['detalles']['plazas_seleccionadas'] = ['E3617'];

        $this->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors([
                'detalles.plazas_seleccionadas.0' => 'La plaza seleccionada (E3617) ya está asignada a otra convocatoria vigente.',
            ]);

        $this->put(route('admin.convocatorias.update', $convocatoria), $data)
            ->assertSessionHasErrors([
                'detalles.plazas_seleccionadas.0' => 'La plaza seleccionada (E3617) ya está asignada a otra convocatoria vigente.',
            ]);

        $this->assertDatabaseCount('convocatorias', 2);
        $this->assertSame(['E3717'], $convocatoria->refresh()->detalles_especificos['plazas_seleccionadas']);
    }

    public function test_plaza_can_be_reused_after_its_convocatoria_is_inactive_expired_or_deleted(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $details = [
            ...$this->convocatoriaData()['detalles'],
            'plazas_seleccionadas' => ['E3617'],
        ];

        $this->createConvocatoria([
            'titulo' => 'Convocatoria inactiva',
            'estatus' => 'Borrador',
            'detalles_especificos' => $details,
        ]);
        $this->createConvocatoria([
            'titulo' => 'Convocatoria expirada',
            'fecha_fin' => today()->subDay()->toDateString(),
            'detalles_especificos' => $details,
        ]);
        $deletedConvocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria eliminada',
            'detalles_especificos' => $details,
        ]);
        $deletedConvocatoria->delete();

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $this->convocatoriaData())
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseHas('convocatorias', [
            'titulo' => 'Convocatoria de prueba',
            'estatus' => 'Activa',
        ]);
        $this->assertDatabaseCount('convocatorias', 3);
    }

    #[DataProvider('convocatoriaVariants')]
    public function test_admin_can_create_each_convocatoria_variant_with_its_details(
        string $tipoPersonal,
        string $tipoConcurso,
        array $details,
    ): void {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), [
                ...$this->convocatoriaData(),
                'tipo_personal' => $tipoPersonal,
                'tipo_concurso' => $tipoConcurso,
                'detalles' => $details,
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();

        $this->assertSame($tipoPersonal, $convocatoria->tipo_personal);
        $this->assertSame($tipoConcurso, $convocatoria->tipo_concurso);
        $this->assertSame($details, $convocatoria->detalles_especificos);
        $this->assertSame(
            $details['categoria_nivel'] ?? $details['categoria_aspirada'] ?? $details['categoria_vacante'],
            $convocatoria->categoria_nivel,
        );
        $this->assertSame(
            (string) ($details['plazas_disponibles'] ?? 'No especificada'),
            $convocatoria->plaza_disponible,
        );
        $this->assertSame(
            match ([$tipoPersonal, $tipoConcurso]) {
                ['Docente', 'Abierta'] => 'Días: '.$details['jornada_dias'].'; horario: '.$details['horario_laboral'],
                ['Docente', 'Cerrada'] => $details['horas'].' horas',
                default => $details['jornada_horario'] ?? 'No especificada',
            },
            $convocatoria->jornada_horario,
        );
    }

    public function test_convocatoria_requires_the_selected_variants_details(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        unset($data['detalles']['area_materia']);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('detalles.area_materia');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_open_docente_convocatoria_requires_the_official_plaza_table_fields(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        unset(
            $data['detalles']['clave_presupuestal'],
            $data['detalles']['descripcion_plaza'],
            $data['detalles']['horas'],
        );

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors([
                'detalles.clave_presupuestal',
                'detalles.descripcion_plaza',
                'detalles.horas',
            ]);

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_open_docente_convocatoria_accepts_an_official_knowledge_area(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['detalles']['area_conocimiento'] = 'Arte, Arquitectura y Diseño';

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();

        $this->assertSame('Arte, Arquitectura y Diseño', $convocatoria->detalles_especificos['area_conocimiento']);
    }

    public function test_docente_convocatoria_requires_at_least_one_selected_plaza(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        unset($data['detalles']['plazas_seleccionadas']);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('detalles.plazas_seleccionadas');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    #[DataProvider('invalidTeachingPositionSelections')]
    public function test_docente_convocatoria_rejects_invalid_or_duplicate_selected_plazas(
        array $selectedPlazas,
        string $errorKey,
    ): void {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['detalles']['plazas_seleccionadas'] = $selectedPlazas;

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors($errorKey);

        $this->assertDatabaseCount('convocatorias', 0);
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function invalidTeachingPositionSelections(): array
    {
        return [
            'unknown code' => [['E9999'], 'detalles.plazas_seleccionadas.0'],
            'duplicate code' => [['E3617', 'E3617'], 'detalles.plazas_seleccionadas.1'],
        ];
    }

    public function test_docente_convocatoria_rejects_multiple_profiles_for_open_and_closed_types(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $expectedMessage = 'Cada convocatoria corresponde a un solo perfil de puesto y sus condiciones. Crea una convocatoria distinta para cada perfil o condición diferente.';

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $data = $this->convocatoriaData();
            $data['tipo_concurso'] = $tipoConcurso;

            if ($tipoConcurso === 'Cerrada') {
                $data['detalles'] = self::convocatoriaVariants()['docente cerrada'][2];
            }

            $data['detalles']['plazas_seleccionadas'] = ['E3617', 'E3817'];

            $this->actingAs($admin)
                ->post(route('admin.convocatorias.store'), $data)
                ->assertSessionHasErrors([
                    'detalles.plazas_seleccionadas' => $expectedMessage,
                ]);
        }

        $convocatoria = $this->createConvocatoria([
            'detalles_especificos' => $this->convocatoriaData()['detalles'],
        ]);
        $updateData = $this->convocatoriaData();
        $updateData['detalles']['plazas_seleccionadas'] = ['E3617', 'E3817'];

        $this->actingAs($admin)
            ->put(route('admin.convocatorias.update', $convocatoria), $updateData)
            ->assertSessionHasErrors([
                'detalles.plazas_seleccionadas' => $expectedMessage,
            ]);

        $this->assertSame(['E3617'], $convocatoria->refresh()->detalles_especificos['plazas_seleccionadas']);
        $this->assertDatabaseCount('convocatorias', 1);
    }

    public function test_non_docente_convocatoria_rejects_docente_plazas(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['tipo_personal'] = 'No docente';
        $data['detalles'] = [
            'grupo_puesto' => 'Técnico especializado',
            'categoria_nivel' => 'Nivel 5',
            'plazas_disponibles' => 1,
            'salario' => '15000.00',
            'jornada_horario' => 'Matutino',
            'adscripcion' => 'Departamento de Sistemas',
            'escolaridad_minima' => 'Licenciatura terminada.',
            'competencias' => 'Mantenimiento y redes.',
            'requisitos_ingreso' => 'Cumplir el reglamento institucional.',
            'plazas_seleccionadas' => ['E3617'],
        ];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('detalles');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_closed_convocatorias_reject_insufficient_seniority(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $closedCases = [
            [
                'Docente',
                [
                    'numero_convocatoria' => 'DOC-TEST-003',
                    'lugar_emision' => 'Matamoros, Tamaulipas',
                    'fecha_emision' => today()->toDateString(),
                    'instituto' => 'Instituto Tecnológico de Matamoros',
                    'procesos_cerrados' => ['promocion'],
                    'categoria_actual' => 'Profesor Asociado',
                    'categoria_aspirada' => 'Profesor Titular',
                    'plazas_seleccionadas' => ['E3617'],
                    'plazas_disponibles' => 1,
                    'clave_presupuestal' => 'E3617',
                    'descripcion_plaza' => 'Profesor Titular',
                    'salario' => '22000.00',
                    'horas' => '40',
                    'fecha_evaluacion' => today()->addDays(40)->toDateString(),
                    'hora_evaluacion' => '09:00',
                    'lugar_evaluacion' => 'Sala de juntas',
                    'antiguedad_minima_meses' => 11,
                    'constancias_merito' => 'Constancias de desempeño.',
                    'comision_dictaminadora' => 'Comisión académica institucional',
                ],
            ],
            [
                'No docente',
                [
                    'grupo_puesto' => 'Administrativo',
                    'categoria_vacante' => 'Nivel 4',
                    'fecha_aplicacion_factores' => today()->addDays(30)->toDateString(),
                    'antiguedad_minima_meses' => 5,
                    'factor_aptitud' => 'Evaluación de aptitud.',
                    'factor_conocimientos' => 'Examen de conocimientos.',
                    'factor_disciplina' => 'Historial disciplinario.',
                    'factor_puntualidad' => 'Registro de puntualidad.',
                ],
            ],
        ];

        foreach ($closedCases as [$tipoPersonal, $details]) {
            $this->actingAs($admin)
                ->post(route('admin.convocatorias.store'), [
                    ...$this->convocatoriaData(),
                    'tipo_personal' => $tipoPersonal,
                    'tipo_concurso' => 'Cerrada',
                    'detalles' => $details,
                ])
                ->assertSessionHasErrors('detalles.antiguedad_minima_meses');
        }

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_docente_open_convocatoria_rejects_unlisted_evaluation_methods(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['detalles']['pruebas_evaluacion'] = ['Evaluación no autorizada'];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('detalles.pruebas_evaluacion.0');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_convocatoria_rejects_unsupported_contest_type(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), [
                ...$this->convocatoriaData(),
                'tipo_concurso' => 'Público Abierto',
            ])
            ->assertSessionHasErrors('tipo_concurso');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_reviewer_dashboard_shows_live_statistics_and_expiring_convocatorias(): void
    {
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create();
        $expiring = $this->createConvocatoria([
            'titulo' => 'Convocatoria por vencer',
            'fecha_fin' => today()->addDays(3),
        ]);
        $completed = $this->createConvocatoria([
            'titulo' => 'Convocatoria concluida',
            'estatus' => 'Cerrada',
            'fecha_inicio' => today()->subDays(30),
            'fecha_fin' => today()->subDays(20),
        ]);
        Postulacion::create([
            'convocatoria_id' => $expiring->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);
        Postulacion::create([
            'convocatoria_id' => $completed->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'revisado_por' => $reviewer->id,
            'revisado_en' => now(),
        ]);
        Postulacion::create([
            'convocatoria_id' => $completed->id,
            'user_id' => User::factory()->create(['role' => User::ROLE_USER])->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.dashboard'))
            ->assertOk()
            ->assertSee('Convocatoria por vencer')
            ->assertSee('Convocatoria concluida')
            ->assertSee('Convocatorias a punto de vencer')
            ->assertSee('Historial de evaluaciones')
            ->assertSee('2 postulantes')
            ->assertSee('Expedientes evaluados por ti')
            ->assertSee('Primer filtro aprobados')
            ->assertSee('<details', false)
            ->assertDontSee($applicant->name)
            ->assertDontSee($applicant->email)
            ->assertDontSee('Matriz de Categorías')
            ->assertViewHas('convocatoriasCount', 2)
            ->assertViewHas('convocatoriasActivasCount', 1)
            ->assertViewHas('reviewerEvaluationHistory', function ($history) use ($completed): bool {
                $evaluation = $history->firstWhere('id', $completed->id);

                return $evaluation !== null
                    && (int) $evaluation->postulantes_count === 2
                    && (int) $evaluation->evaluados_count === 1
                    && (int) $evaluation->primer_filtro_aprobados_count === 1;
            })
            ->assertViewHas('postulantesCount', 2)
            ->assertViewHas('primerFiltroPendientesCount', 1)
            ->assertViewHas('segundoFiltroPendientesCount', 1)
            ->assertSee('Pendientes en el primer filtro')
            ->assertSee(route('dictaminador.postulantes.index'), false)
            ->assertSee('Pendientes en el segundo filtro')
            ->assertSee(route('dictaminador.segundo-filtro.index'), false)
            ->assertDontSee('Usuarios en el sistema');
    }

    public function test_admin_dashboard_shows_exact_live_system_counts(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create();
        User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria();
        Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('convocatoriasCount', 1)
            ->assertViewHas('usersCount', 3)
            ->assertViewHas('pendingCount', 1);
    }

    public function test_applicant_dashboard_shows_each_postulation_stage_and_result(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $pending = $this->createConvocatoria(['titulo' => 'Convocatoria en primer filtro']);
        $firstFilterPassed = $this->createConvocatoria(['titulo' => 'Convocatoria en segundo filtro']);
        $finalApproved = $this->createConvocatoria(['titulo' => 'Convocatoria con resultado aprobado']);
        $finalNotApproved = $this->createConvocatoria(['titulo' => 'Convocatoria con resultado no aprobado']);
        $firstFilterRejected = $this->createConvocatoria(['titulo' => 'Convocatoria no aprobada inicialmente']);

        Postulacion::create([
            'convocatoria_id' => $pending->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);
        Postulacion::create([
            'convocatoria_id' => $firstFilterPassed->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'comentarios_revision' => 'Presenta la constancia requerida en la siguiente etapa.',
        ]);
        Postulacion::create([
            'convocatoria_id' => $finalApproved->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
            'documento_resultado_path' => 'resultados/aprobado.pdf',
        ]);
        Postulacion::create([
            'convocatoria_id' => $finalNotApproved->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'documento_resultado_path' => 'resultados/no-aprobado.pdf',
        ]);
        Postulacion::create([
            'convocatoria_id' => $firstFilterRejected->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_REJECTED,
            'comentarios_revision' => 'No se cumplió el perfil requerido.',
        ]);

        $this->actingAs($applicant)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Progreso de tus postulaciones')
            ->assertSee('data-application-carousel', false)
            ->assertSee('data-application-previous', false)
            ->assertSee('data-application-next', false)
            ->assertSee('Convocatoria 1 de 5')
            ->assertSee('Pendiente del primer filtro')
            ->assertSee('Indicaciones para el segundo filtro')
            ->assertSee('Presenta la constancia requerida en la siguiente etapa.')
            ->assertSee('Convocatoria con resultado aprobado')
            ->assertSee('Convocatoria con resultado no aprobado')
            ->assertSee('No aprobado')
            ->assertSee('No aplica')
            ->assertSee('Descargar PDF del resultado');
    }

    public function test_applicant_pdf_is_private_and_reviewer_decision_notifies_the_applicant(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['tipo_usuario' => 'aspirante_docente']);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria();
        $documentKeys = [
            'cv_documentado',
            'titulos_grados',
            'cedula_profesional',
            'identificacion_oficial',
        ];

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), [
                'informacion' => 'Experiencia docente de cinco años.',
                'documentos' => $this->uploadedDocuments($documentKeys),
            ])
            ->assertRedirect();

        $postulacion = Postulacion::query()->with('documentos')->firstOrFail();
        $this->assertDatabaseHas('postulaciones', [
            'id' => $postulacion->id,
            'estatus' => Postulacion::STATUS_PENDING,
            'user_id' => $applicant->id,
        ]);
        $this->assertCount(count($documentKeys), $postulacion->documentos);

        foreach ($postulacion->documentos as $documento) {
            $this->assertSame('local', $documento->storage_disk);
            Storage::disk('local')->assertExists($documento->path);
        }
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $reviewer->id,
            'type' => 'App\\Notifications\\NuevaPostulacion',
        ]);
        $reviewerNotification = $reviewer->notifications()->firstOrFail();
        $this->assertStringNotContainsString($applicant->name, $reviewerNotification->data['mensaje']);
        $this->assertArrayNotHasKey('postulacion_id', $reviewerNotification->data);

        $convocatoria->update(['estatus' => 'Cerrada']);

        $expedienteResponse = $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Experiencia docente de cinco años.')
            ->assertSee('Información adicional')
            ->assertSee('Información compartida')
            ->assertSee('Documentación enviada')
            ->assertSee('data-pdf-viewer', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('<iframe', false)
            ->assertSee('title="Visor de PDF"', false)
            ->assertSee('Abrir en pestaña nueva')
            ->assertSee('Pantalla completa');
        $this->assertSame(
            0,
            preg_match('/<iframe\b[^>]*\bsrc=/s', (string) $expedienteResponse->getContent()),
        );

        foreach ($convocatoria->applicantDocumentRequirements() as $requirement) {
            $expedienteResponse->assertSee($requirement['label']);
        }

        foreach ($postulacion->documentos as $documento) {
            $expedienteResponse->assertSee(
                route('postulaciones.documento-requerido', [$postulacion, $documento]),
                false,
            );
        }

        $documento = $postulacion->documentos->firstOrFail();
        $this->actingAs($applicant)
            ->get(route('postulaciones.documento-requerido', [$postulacion, $documento]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="documento-'.$documento->id.'.pdf"')
            ->assertHeader('cache-control', 'no-store, private');
        $otherApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $this->actingAs($otherApplicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertNotFound();
        $this->actingAs($otherApplicant)
            ->get(route('postulaciones.documento-requerido', [$postulacion, $documento]))
            ->assertNotFound();
        $this->actingAs($applicant)
            ->get(route('dictaminador.postulantes.required-document', [$postulacion, $documento]))
            ->assertForbidden();

        $this->actingAs($reviewer)
            ->get(route('dashboard'))
            ->assertSee('Notificaciones, 1 nuevas');

        $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.required-document', [$postulacion, $documento]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $reviewerResponse = $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.show', $postulacion))
            ->assertOk()
            ->assertSee('Documentación entregada')
            ->assertSee('Currículum Vitae documentado en PDF');

        foreach ($postulacion->documentos as $documento) {
            $reviewerResponse->assertSee(
                'data-pdf-url="'.route('dictaminador.postulantes.required-document', [$postulacion, $documento]).'"',
                false,
            );
        }

        $reviewerResponse
            ->assertSee('<iframe', false)
            ->assertSee('title="Visor de PDF"', false)
            ->assertSee('Abrir en pestaña nueva')
            ->assertSee('Pantalla completa');
        $this->assertSame(
            0,
            preg_match('/<iframe\b[^>]*\bsrc=/s', (string) $reviewerResponse->getContent()),
        );

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.postulantes.review', $postulacion), [
                'estatus' => Postulacion::STATUS_APPROVED,
                'comentarios_revision' => 'Presenta la constancia requerida para el segundo filtro.',
            ])
            ->assertRedirect(route('dictaminador.postulantes.show', $postulacion));

        $this->assertSame(Postulacion::STATUS_APPROVED, $postulacion->refresh()->estatus);
        $this->assertSame(
            'Presenta la constancia requerida para el segundo filtro.',
            $postulacion->comentarios_revision,
        );
        $this->assertSame($reviewer->id, $postulacion->revisado_por);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.reviewed',
            'actor_id' => $reviewer->id,
            'user_id' => $applicant->id,
        ]);

        $this->actingAs($applicant)
            ->get(route('dashboard'))
            ->assertSee('Notificaciones, 1 nuevas')
            ->assertSee('Indicaciones para el segundo filtro')
            ->assertSee('Presenta la constancia requerida para el segundo filtro.');

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Tu postulación superó el primer filtro y continúa al segundo filtro.');
    }

    public function test_reviewer_cannot_approve_first_filter_without_required_comments(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.postulantes.review', $postulacion), [
                'estatus' => Postulacion::STATUS_APPROVED,
            ])
            ->assertSessionHasErrors('comentarios_revision');

        $this->assertSame(Postulacion::STATUS_PENDING, $postulacion->refresh()->estatus);
    }

    public function test_reviewer_can_view_a_legacy_expedient_pdf_inline(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $path = UploadedFile::fake()
            ->createWithContent('expediente.pdf', "%PDF-1.4\nExpediente de prueba\n%%EOF")
            ->store('postulaciones/legacy', 'local');
        $postulacion = Postulacion::query()->create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
            'documento_path' => $path,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);

        $reviewerResponse = $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.show', $postulacion))
            ->assertOk()
            ->assertSee(
                'data-pdf-url="'.route('dictaminador.postulantes.document', $postulacion).'"',
                false,
            )
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('<iframe', false)
            ->assertSee('title="Visor de PDF"', false);
        $this->assertSame(
            0,
            preg_match('/<iframe\b[^>]*\bsrc=/s', (string) $reviewerResponse->getContent()),
        );

        $this->get(route('dictaminador.postulantes.document', $postulacion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="expediente-'.$postulacion->id.'.pdf"');
    }

    #[DataProvider('applicantDocumentVariants')]
    public function test_applicant_can_submit_the_required_documents_for_each_convocatoria_type(
        string $tipoPersonal,
        string $tipoConcurso,
        array $documentKeys,
    ): void {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => $tipoPersonal,
            'tipo_concurso' => $tipoConcurso,
        ]);
        $requirements = $convocatoria->applicantDocumentRequirements();

        $formResponse = $this->actingAs($applicant)
            ->get(route('postulaciones.create', $convocatoria))
            ->assertOk()
            ->assertSee('Documentos solicitados');

        foreach ($documentKeys as $documentKey) {
            $formResponse->assertSee($requirements[$documentKey]['label']);
        }

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), [
                'documentos' => $this->uploadedDocuments($documentKeys),
                ...($tipoConcurso === 'Cerrada'
                    ? ['procesos_solicitados' => ['promocion']]
                    : []),
            ])
            ->assertRedirect();

        $postulacion = Postulacion::query()->with('documentos')->firstOrFail();
        if ($tipoConcurso === 'Cerrada') {
            $this->assertSame(['promocion'], $postulacion->informacion['procesos_solicitados']);
        }
        $this->assertCount(count($documentKeys), $postulacion->documentos);
        $this->assertDatabaseCount('postulacion_documentos', count($documentKeys));

        foreach ($documentKeys as $documentKey) {
            $documento = $postulacion->documentos->firstWhere('clave', $documentKey);
            $this->assertNotNull($documento);
            $this->assertSame($requirements[$documentKey]['label'], $documento->nombre);
            $this->assertSame('local', $documento->storage_disk);
            Storage::disk('local')->assertExists($documento->path);
        }

        $this->actingAs($applicant)
            ->get(route('postulaciones.index'))
            ->assertOk()
            ->assertSee('Convocatoria de prueba')
            ->assertSee('Ver expediente');

        $this->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Documentación enviada');
    }

    public function test_applicant_can_change_requested_closed_processes_when_resubmitting_a_returned_application(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'procesos_cerrados' => ['promocion', 'regularizacion'],
            ],
        ]);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_RETURNED,
            'informacion' => [
                'texto' => 'Información entregada.',
                'procesos_solicitados' => ['promocion'],
            ],
        ]);

        $this->actingAs($applicant)
            ->patch(route('postulaciones.update', $postulacion), [
                'informacion' => 'Información entregada.',
                'procesos_solicitados' => ['regularizacion'],
            ])
            ->assertRedirect(route('postulaciones.show', $postulacion));

        $this->assertSame(
            ['regularizacion'],
            $postulacion->refresh()->informacion['procesos_solicitados'],
        );
        $this->assertSame(Postulacion::STATUS_PENDING, $postulacion->estatus);
    }

    #[DataProvider('invalidClosedProcessSelections')]
    public function test_applicant_cannot_request_more_than_two_or_unavailable_closed_processes(
        array $requestedProcesses,
        string $errorKey,
    ): void {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'procesos_cerrados' => ['promocion', 'compactacion'],
            ],
        ]);
        $documentKeys = array_keys($convocatoria->applicantDocumentRequirements());

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), [
                'procesos_solicitados' => $requestedProcesses,
                'documentos' => $this->uploadedDocuments($documentKeys),
            ])
            ->assertSessionHasErrors($errorKey);

        $this->assertDatabaseCount('postulaciones', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('postulaciones'));
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function invalidClosedProcessSelections(): array
    {
        return [
            'more than two processes' => [
                ['promocion', 'compactacion', 'regularizacion'],
                'procesos_solicitados',
            ],
            'process not offered by the convocatoria' => [
                ['regularizacion'],
                'procesos_solicitados.0',
            ],
        ];
    }

    public function test_applicant_cannot_submit_without_every_required_pdf(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $documentKeys = [
            'cv_documentado',
            'titulos_grados',
            'cedula_profesional',
            'identificacion_oficial',
        ];
        $documents = $this->uploadedDocuments($documentKeys);
        unset($documents['identificacion_oficial']);

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), [
                'documentos' => $documents,
            ])
            ->assertSessionHasErrors('documentos.identificacion_oficial');

        $this->assertDatabaseCount('postulaciones', 0);
        $this->assertDatabaseCount('postulacion_documentos', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_applicant_cannot_submit_a_non_pdf_required_document(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $documents = $this->uploadedDocuments([
            'cv_documentado',
            'titulos_grados',
            'cedula_profesional',
            'identificacion_oficial',
        ]);
        $documents['cv_documentado'] = UploadedFile::fake()->create('curriculum.txt', 50, 'text/plain');

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), ['documentos' => $documents])
            ->assertSessionHasErrors('documentos.cv_documentado');

        $this->assertDatabaseCount('postulaciones', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_can_delete_active_convocatoria_without_postulaciones(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Activa']);

        $this->actingAs($admin)
            ->delete(route('admin.convocatorias.destroy', $convocatoria))
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseMissing('convocatorias', ['id' => $convocatoria->id]);
    }

    public function test_admin_can_delete_convocatoria_with_postulantes_and_documents(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create();
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
        ]);
        $document = $postulacion->documentos()->create([
            'clave' => 'cv_documentado',
            'nombre' => 'Currículum',
            'path' => 'postulaciones/prueba.pdf',
            'storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);
        Storage::disk('local')->put($document->path, 'PDF');
        $sharedResultPath = 'dictamenes/resultado-compartido.pdf';
        Storage::disk('local')->put($sharedResultPath, 'PDF de resultado');
        $postulacion->update([
            'documento_resultado_path' => $sharedResultPath,
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);
        $appealDocumentPath = 'inconformidades/solicitud.pdf';
        $originalResultPath = 'dictamenes/resultado-original.pdf';
        $appealResultPath = 'resultados-inconformidad/resultado.pdf';
        Storage::disk('local')->put($appealDocumentPath, 'PDF de inconformidad');
        Storage::disk('local')->put($originalResultPath, 'PDF original');
        Storage::disk('local')->put($appealResultPath, 'PDF de resolución');
        $postulacion->inconformidad()->create([
            'motivo' => 'Solicito una segunda revisión.',
            'documento_path' => $appealDocumentPath,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'estatus' => Inconformidad::STATUS_PROCEDENTE,
            'resultado_original' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'documento_resultado_original_path' => $originalResultPath,
            'documento_resultado_original_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'documento_resolucion_path' => $appealResultPath,
            'documento_resolucion_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);
        $secondApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $secondPostulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $secondApplicant->id,
            'documento_resultado_path' => $sharedResultPath,
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.convocatorias.destroy', $convocatoria))
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseMissing('convocatorias', ['id' => $convocatoria->id]);
        $this->assertDatabaseMissing('postulaciones', ['id' => $postulacion->id]);
        $this->assertDatabaseMissing('postulaciones', ['id' => $secondPostulacion->id]);
        Storage::disk('local')->assertMissing($document->path);
        Storage::disk('local')->assertMissing($sharedResultPath);
        Storage::disk('local')->assertMissing($appealDocumentPath);
        Storage::disk('local')->assertMissing($originalResultPath);
        Storage::disk('local')->assertMissing($appealResultPath);
        $this->assertDatabaseCount('inconformidades', 0);
    }

    public function test_user_cannot_apply_to_a_closed_convocatoria(): void
    {
        $applicant = User::factory()->create();
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), [
                'informacion' => 'Información',
            ])
            ->assertSessionHasErrors('convocatoria');

        $this->assertDatabaseCount('postulaciones', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_duplicate_application_is_rejected_without_creating_a_second_record(): void
    {
        $applicant = User::factory()->create();
        $convocatoria = $this->createConvocatoria();
        Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
        ]);

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), [
                'informacion' => 'Información duplicada',
            ])
            ->assertSessionHasErrors('convocatoria');

        $this->assertDatabaseCount('postulaciones', 1);
    }

    public function test_reviewer_can_approve_up_to_available_positions_and_applicant_can_download_the_dictamen_pdf(): void
    {
        Storage::fake('local');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'name' => 'Private Applicant Name',
        ]);
        $otherApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $thirdApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria([
            'estatus' => 'Cerrada',
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'procesos_cerrados' => ['promocion', 'regularizacion'],
            ],
        ]);
        $approvedPostulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'comentarios_revision' => 'Verifica las constancias antes de emitir el dictamen final.',
            'informacion' => ['procesos_solicitados' => ['promocion', 'regularizacion']],
        ]);
        $secondPostulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $otherApplicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
        ]);
        $thirdPostulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $thirdApplicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
        ]);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.segundo-filtro.postulacion', $approvedPostulacion))
            ->assertOk()
            ->assertSee('Expediente #'.$approvedPostulacion->id)
            ->assertDontSee($applicant->name)
            ->assertSee('Indicaciones del primer filtro')
            ->assertSee('Verifica las constancias antes de emitir el dictamen final.')
            ->assertSee('Procesos solicitados')
            ->assertSee('Registrar dictamen de la Comisión')
            ->assertSee('Sí resultó beneficiado(a)')
            ->assertSee('No resultó beneficiado(a)');

        $invalidPdf = UploadedFile::fake()->create('resultado.txt', 10, 'text/plain');
        $this->actingAs($reviewer)
            ->from(route('dictaminador.segundo-filtro.postulacion', $approvedPostulacion))
            ->patch(route('dictaminador.segundo-filtro.result', $approvedPostulacion), [
                'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
                'proceso_ejercido' => 'compactacion',
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'resultado-proceso-no-solicitado.pdf',
                    "%PDF-1.4\nResultado inválido\n%%EOF",
                ),
            ])
            ->assertRedirect(route('dictaminador.segundo-filtro.postulacion', $approvedPostulacion))
            ->assertSessionHasErrors('proceso_ejercido');

        $resultPdf = UploadedFile::fake()->createWithContent(
            'resultado.pdf',
            "%PDF-1.4\nResultado final de prueba\n%%EOF",
        );
        $this->actingAs($reviewer)
            ->patch(route('dictaminador.segundo-filtro.result', $approvedPostulacion), [
                'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
                'proceso_ejercido' => 'promocion',
                'documento_resultado' => $invalidPdf,
            ])
            ->assertRedirect(route('dictaminador.segundo-filtro.postulacion', $approvedPostulacion))
            ->assertSessionHasErrors('documento_resultado');

        $this->patch(route('dictaminador.segundo-filtro.result', $approvedPostulacion), [
            'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
            'proceso_ejercido' => 'promocion',
            'documento_resultado' => $resultPdf,
        ])
            ->assertRedirect(route('dictaminador.segundo-filtro.show', $convocatoria))
            ->assertSessionHas(
                'status',
                'El dictamen definitivo para persona beneficiada quedó registrado y se notificó al aspirante. Está sujeto a la verificación del proceso administrativo ante el Tecnológico Nacional de México.',
            );

        $approvedPostulacion->refresh();
        $this->assertSame(Postulacion::FINAL_STATUS_APPROVED, $approvedPostulacion->resultado_final);
        $this->assertSame('promocion', $approvedPostulacion->informacion['proceso_ejercido']);
        $this->assertSame($reviewer->id, $approvedPostulacion->resultado_revisado_por);
        Storage::disk('local')->assertExists($approvedPostulacion->documento_resultado_path);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.final_result_recorded',
            'actor_id' => $reviewer->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);
        $this->assertSame(
            'El dictamen definitivo de la Comisión determina que resultaste beneficiado(a) para ocupar la plaza. Está sujeto a la verificación del proceso administrativo que se realiza ante el Tecnológico Nacional de México.',
            $applicant->notifications()->firstOrFail()->data['mensaje'],
        );

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.segundo-filtro.result', $secondPostulacion), [
                'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'otro-resultado.pdf',
                    "%PDF-1.4\nOtro resultado\n%%EOF",
                ),
            ])
            ->assertRedirect(route('dictaminador.segundo-filtro.show', $convocatoria));

        $this->assertSame(
            Postulacion::FINAL_STATUS_APPROVED,
            $secondPostulacion->refresh()->resultado_final,
        );

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.segundo-filtro.result', $thirdPostulacion), [
                'resultado_final' => Postulacion::FINAL_STATUS_APPROVED,
                'documento_resultado' => UploadedFile::fake()->createWithContent(
                    'tercer-resultado.pdf',
                    "%PDF-1.4\nTercer resultado\n%%EOF",
                ),
            ])
            ->assertSessionHasErrors('resultado_final');

        $this->assertNull($thirdPostulacion->refresh()->resultado_final);
        $this->assertSame(
            2,
            Postulacion::query()
                ->where('convocatoria_id', $convocatoria->id)
                ->where('resultado_final', Postulacion::FINAL_STATUS_APPROVED)
                ->count(),
        );

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $approvedPostulacion))
            ->assertOk()
            ->assertSee('Dictamen definitivo de la Comisión Dictaminadora')
            ->assertSee('Resultó beneficiado(a)')
            ->assertSee('sujeto a la verificación del proceso administrativo')
            ->assertSee('Descargar PDF del dictamen definitivo')
            ->assertSee(route('postulaciones.resultado-definitivo', $approvedPostulacion), false);
        $this->get(route('postulaciones.resultado-definitivo', $approvedPostulacion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->get(route('postulaciones.resultado', $approvedPostulacion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="resultado-postulacion-'.$approvedPostulacion->id.'.pdf"');

        $this->actingAs($otherApplicant)
            ->get(route('postulaciones.resultado', $approvedPostulacion))
            ->assertNotFound();
    }

    public function test_reviewer_decides_each_final_filter_application_with_its_own_pdf(): void
    {
        Storage::fake('local');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicants = User::factory()->count(2)->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $postulaciones = $applicants->map(fn (User $applicant): Postulacion => Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
        ]));

        foreach ($postulaciones->values() as $index => $postulacion) {
            $pdfContent = "Resultado individual {$index}";

            $this->actingAs($reviewer)
                ->patch(route('dictaminador.segundo-filtro.result', $postulacion), [
                    'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
                    'documento_resultado' => UploadedFile::fake()->createWithContent(
                        "resultado-{$index}.pdf",
                        "%PDF-1.4\n{$pdfContent}\n%%EOF",
                    ),
                ])
                ->assertRedirect(route('dictaminador.segundo-filtro.show', $convocatoria));

            $postulacion->refresh();
            $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $postulacion->resultado_final);
            $this->assertSame('local', $postulacion->documento_resultado_storage_disk);
            Storage::disk('local')->assertExists($postulacion->documento_resultado_path);
            $this->assertStringContainsString(
                $pdfContent,
                Storage::disk('local')->get($postulacion->documento_resultado_path),
            );
        }

        $this->assertNotSame(
            $postulaciones[0]->refresh()->documento_resultado_path,
            $postulaciones[1]->refresh()->documento_resultado_path,
        );
        $this->assertDatabaseCount('postulaciones', 2);
        $this->assertDatabaseCount('notifications', 2);
        foreach ($applicants as $applicant) {
            $notification = $applicant->notifications()->firstOrFail();
            $this->assertSame(
                'El dictamen preliminar de la Comisión no resultó favorable: no resultaste beneficiado(a). Puedes presentar una inconformidad ante la Comisión Dictaminadora dentro de los 10 días naturales posteriores a esta notificación.',
                $notification->data['mensaje'],
            );
        }

        $this->actingAs($applicants->first())
            ->get(route('postulaciones.show', $postulaciones->first()))
            ->assertOk()
            ->assertSee('Dictamen preliminar de la Comisión Dictaminadora')
            ->assertSee('No resultó beneficiado(a)')
            ->assertSee('Descargar PDF del dictamen preliminar');
    }

    public function test_reviewer_records_a_signed_definitive_result_after_the_appeal_period_expires(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-11 12:00:00');
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $otherApplicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $preliminaryPath = 'dictamenes/preliminar-no-beneficiado.pdf';
        Storage::disk('local')->put($preliminaryPath, "%PDF-1.4\nDictamen preliminar\n%%EOF");
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_APPROVED,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'documento_resultado_path' => $preliminaryPath,
            'documento_resultado_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
            'resultado_revisado_por' => $reviewer->id,
            'resultado_revisado_en' => '2026-12-01 10:00:00',
        ]);
        $definitivePdf = fn () => UploadedFile::fake()->createWithContent(
            'dictamen-definitivo.pdf',
            "%PDF-1.4\nDictamen definitivo firmado\n%%EOF",
        );

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.segundo-filtro.definitive-result', $postulacion), [
                'documento_resultado' => $definitivePdf(),
            ])
            ->assertSessionHasErrors('postulacion');
        $this->assertSame([], array_values(array_diff(
            Storage::disk('local')->allFiles('dictamenes'),
            [$preliminaryPath],
        )));

        $this->travelTo('2026-12-12 12:00:00');
        $this->actingAs($reviewer)
            ->get(route('dictaminador.segundo-filtro.index'))
            ->assertOk()
            ->assertSee('Dictámenes definitivos pendientes')
            ->assertSee('Expediente #'.$postulacion->id)
            ->assertSee(route('dictaminador.segundo-filtro.postulacion', $postulacion), false);

        $this->get(route('dictaminador.segundo-filtro.postulacion', $postulacion))
            ->assertOk()
            ->assertSee('El plazo de 10 días naturales para presentar una inconformidad concluyó')
            ->assertSee(route('dictaminador.segundo-filtro.preliminary-result', $postulacion), false);

        $this->patch(route('dictaminador.segundo-filtro.definitive-result', $postulacion), [
            'documento_resultado' => $definitivePdf(),
        ])
            ->assertRedirect(route('dictaminador.segundo-filtro.index'))
            ->assertSessionHas('status');

        $postulacion->refresh();
        $this->assertSame(Postulacion::FINAL_STATUS_NOT_APPROVED, $postulacion->resultado_final);
        $this->assertSame($preliminaryPath, $postulacion->documento_resultado_path);
        $this->assertSame($reviewer->id, $postulacion->resultado_definitivo_revisado_por);
        $this->assertNotNull($postulacion->resultado_definitivo_en);
        Storage::disk('local')->assertExists($preliminaryPath);
        Storage::disk('local')->assertExists($postulacion->documento_resultado_definitivo_path);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'postulacion.definitive_result_recorded',
            'actor_id' => $reviewer->id,
            'user_id' => $applicant->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $applicant->id,
            'type' => 'App\\Notifications\\PostulacionActualizada',
        ]);

        $this->actingAs($applicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertOk()
            ->assertSee('Dictamen definitivo de la Comisión Dictaminadora')
            ->assertSee('La Comisión registró el dictamen definitivo firmado')
            ->assertSee(route('postulaciones.resultado-definitivo', $postulacion), false)
            ->assertSee(route('postulaciones.resultado', $postulacion), false);
        $this->get(route('postulaciones.resultado-definitivo', $postulacion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="dictamen-definitivo-postulacion-'.$postulacion->id.'.pdf"');

        $this->actingAs($otherApplicant)
            ->get(route('postulaciones.resultado-definitivo', $postulacion))
            ->assertNotFound();

        $this->actingAs($reviewer)
            ->get(route('postulaciones.resultado-definitivo', $postulacion))
            ->assertForbidden();

        $this->actingAs($applicant)
            ->post(route('postulaciones.inconformidades.store', $postulacion), [
                'motivo' => 'Solicito revisar el resultado.',
                'documento' => UploadedFile::fake()->createWithContent(
                    'inconformidad.pdf',
                    "%PDF-1.4\nSolicitud\n%%EOF",
                ),
            ])
            ->assertSessionHasErrors('inconformidad');
        $this->assertDatabaseCount('inconformidades', 0);
    }

    public function test_reviewer_cannot_view_applicant_documents_until_convocatoria_closes(): void
    {
        Storage::fake('local');
        $applicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'name' => 'Private Applicant Name',
        ]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria();
        $documentPath = UploadedFile::fake()->createWithContent(
            'expediente.pdf',
            "%PDF-1.4\nExpediente privado\n%%EOF",
        )->store('postulaciones', 'local');
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
            'documento_path' => $documentPath,
            'documento_storage_disk' => Postulacion::DOCUMENT_STORAGE_DISK_LOCAL,
        ]);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.index'))
            ->assertOk()
            ->assertSee('1 postulante(s)')
            ->assertDontSee($applicant->name)
            ->assertDontSee($applicant->email);
        $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.first-filter', $convocatoria))
            ->assertForbidden();
        $this->get(route('dictaminador.postulantes.document', $postulacion))
            ->assertForbidden();

        $convocatoria->update(['estatus' => 'Cerrada']);
        $this->get(route('dictaminador.postulantes.first-filter', $convocatoria))
            ->assertOk()
            ->assertSee('Expediente #'.$postulacion->id)
            ->assertDontSee($applicant->name);
        $this->get(route('dictaminador.postulantes.show', $postulacion))
            ->assertOk()
            ->assertDontSee($applicant->name)
            ->assertDontSee($applicant->email);
        $this->get(route('dictaminador.postulantes.document', $postulacion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_applicant_cannot_review_or_access_another_applicants_postulation(): void
    {
        $owner = User::factory()->create();
        $otherApplicant = User::factory()->create();
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $convocatoria = $this->createConvocatoria();
        $postulacion = Postulacion::create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $owner->id,
        ]);

        $this->actingAs($otherApplicant)
            ->get(route('postulaciones.show', $postulacion))
            ->assertNotFound();

        $this->actingAs($owner)
            ->patch(route('dictaminador.postulantes.review', $postulacion), [
                'estatus' => Postulacion::STATUS_APPROVED,
            ])
            ->assertForbidden();

        $this->actingAs($reviewer)
            ->patch(route('dictaminador.postulantes.review', $postulacion), [
                'estatus' => Postulacion::STATUS_REJECTED,
            ])
            ->assertSessionHasErrors('comentarios_revision');

        $this->assertSame(Postulacion::STATUS_PENDING, $postulacion->refresh()->estatus);
    }

    public function test_only_reviewers_can_review_applicants_and_only_admins_can_manage_convocatorias(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);

        $this->actingAs($reviewer)
            ->get(route('dictaminador.convocatorias.index'))
            ->assertOk();

        foreach ([$user, $reviewer] as $account) {
            $this->actingAs($account);
            $this->get(route('admin.convocatorias.create'))->assertForbidden();
            $this->post(route('admin.convocatorias.store'), $this->convocatoriaData())->assertForbidden();
        }

        $this->actingAs($user)
            ->get(route('dictaminador.postulantes.index'))
            ->assertForbidden();

        $this->actingAs($reviewer)
            ->get(route('dictaminador.postulantes.index'))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.create'))
            ->assertOk();
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function applicantDocumentVariants(): array
    {
        return [
            'docente abierta' => [
                'Docente',
                'Abierta',
                ['cv_documentado', 'titulos_grados', 'cedula_profesional', 'identificacion_oficial'],
            ],
            'docente cerrada' => [
                'Docente',
                'Cerrada',
                ['antiguedad_definitiva', 'cv_actualizacion_merito', 'evaluaciones_desempeno'],
            ],
            'no docente abierta' => [
                'No docente',
                'Abierta',
                ['solicitud_cv', 'comprobante_estudios', 'identificacion_curp', 'certificado_medico'],
            ],
            'no docente cerrada' => [
                'No docente',
                'Cerrada',
                ['constancia_base_antiguedad', 'comprobantes_capacitacion_escolaridad', 'historial_laboral'],
            ],
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, UploadedFile>
     */
    private function uploadedDocuments(array $keys): array
    {
        $documents = [];

        foreach ($keys as $key) {
            $documents[$key] = UploadedFile::fake()->createWithContent(
                $key.'.pdf',
                "%PDF-1.4\nContenido de prueba\n%%EOF",
            );
        }

        return $documents;
    }

    /**
     * @return array<string, mixed>
     */
    private function convocatoriaData(): array
    {
        return [
            'titulo' => 'Convocatoria de prueba',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'fecha_inicio' => today()->toDateString(),
            'fecha_fin' => today()->addWeekdays(10)->toDateString(),
            'estatus' => 'Activa',
            'requisitos_especificos' => 'Título profesional.',
            'detalles' => [
                'numero_convocatoria' => 'DOC-TEST-001',
                'lugar_emision' => 'Matamoros, Tamaulipas',
                'fecha_emision' => today()->toDateString(),
                'instituto' => 'Instituto Tecnológico de Matamoros',
                'clave_presupuestal' => '14 OX E3617 00.0 XXXXXX',
                'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
                'categoria_nivel' => 'Profesor Asociado',
                'plazas_seleccionadas' => ['E3617'],
                'plazas_disponibles' => 2,
                'horas' => '20',
                'jornada_dias' => 'Lunes a viernes',
                'horario_laboral' => '08:00 a 16:00',
                'salario' => '18000.00',
                'area_conocimiento' => 'Ciencias Exactas e Ingenierías',
                'area_materia' => 'Matemáticas',
                'asignaturas' => ['Álgebra'],
                'adscripcion' => 'Departamento de Ciencias Básicas',
                'departamento_adscripcion' => 'Ciencias Básicas',
                'perfil_academico' => 'Maestría en Matemáticas.',
                'requisitos_reglamentarios' => 'Cumplir la normativa institucional vigente.',
                'fecha_evaluacion' => today()->addDays(20)->toDateString(),
                'hora_evaluacion' => '09:00',
                'lugar_evaluacion' => 'Sala de juntas',
                'pruebas_evaluacion' => ['Interrogatorio sobre la materia'],
                'documentacion_obligatoria' => 'Título y cédula profesional.',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    public static function convocatoriaVariants(): array
    {
        return [
            'docente abierta' => [
                'Docente',
                'Abierta',
                [
                    'numero_convocatoria' => 'DOC-TEST-001',
                    'lugar_emision' => 'Matamoros, Tamaulipas',
                    'fecha_emision' => today()->toDateString(),
                    'instituto' => 'Instituto Tecnológico de Matamoros',
                    'clave_presupuestal' => '14 OX E3617 00.0 XXXXXX',
                    'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
                    'categoria_nivel' => 'Profesor Asociado',
                    'plazas_seleccionadas' => ['E3617'],
                    'plazas_disponibles' => 2,
                    'horas' => '20',
                    'jornada_dias' => 'Lunes a viernes',
                    'horario_laboral' => '08:00 a 16:00',
                    'salario' => '18000.00',
                    'area_conocimiento' => 'Ciencias Exactas e Ingenierías',
                    'area_materia' => 'Matemáticas',
                    'asignaturas' => ['Álgebra'],
                    'adscripcion' => 'Departamento de Ciencias Básicas',
                    'departamento_adscripcion' => 'Ciencias Básicas',
                    'perfil_academico' => 'Maestría en Matemáticas.',
                    'requisitos_reglamentarios' => 'Cumplir la normativa institucional vigente.',
                    'fecha_evaluacion' => today()->addDays(20)->toDateString(),
                    'hora_evaluacion' => '09:00',
                    'lugar_evaluacion' => 'Sala de juntas',
                    'pruebas_evaluacion' => ['Interrogatorio sobre la materia'],
                    'documentacion_obligatoria' => 'Título y cédula profesional.',
                ],
            ],
            'docente cerrada' => [
                'Docente',
                'Cerrada',
                [
                    'numero_convocatoria' => 'DOC-TEST-002',
                    'lugar_emision' => 'Matamoros, Tamaulipas',
                    'fecha_emision' => today()->toDateString(),
                    'instituto' => 'Instituto Tecnológico de Matamoros',
                    'procesos_cerrados' => ['promocion', 'compactacion'],
                    'categoria_actual' => 'Profesor Asociado',
                    'categoria_aspirada' => 'Profesor Titular',
                    'plazas_seleccionadas' => ['E3815'],
                    'plazas_disponibles' => 1,
                    'clave_presupuestal' => 'E3815',
                    'descripcion_plaza' => 'Profesor Titular de tiempo completo',
                    'salario' => '22000.00',
                    'horas' => '40',
                    'fecha_evaluacion' => today()->addDays(40)->toDateString(),
                    'hora_evaluacion' => '09:00',
                    'lugar_evaluacion' => 'Sala de juntas',
                    'antiguedad_minima_meses' => 12,
                    'constancias_merito' => 'Constancias de desempeño.',
                    'comision_dictaminadora' => 'Comisión académica institucional',
                ],
            ],
            'no docente abierta' => [
                'No docente',
                'Abierta',
                [
                    'grupo_puesto' => 'Técnico especializado',
                    'categoria_nivel' => 'Nivel 5',
                    'plazas_disponibles' => 1,
                    'salario' => '15000.00',
                    'jornada_horario' => 'Matutino',
                    'adscripcion' => 'Departamento de Sistemas',
                    'escolaridad_minima' => 'Licenciatura terminada.',
                    'competencias' => 'Mantenimiento y redes.',
                    'requisitos_ingreso' => 'Cumplir el reglamento institucional.',
                ],
            ],
            'no docente cerrada' => [
                'No docente',
                'Cerrada',
                [
                    'grupo_puesto' => 'Administrativo',
                    'categoria_vacante' => 'Nivel 4',
                    'fecha_aplicacion_factores' => today()->addDays(30)->toDateString(),
                    'antiguedad_minima_meses' => 6,
                    'factor_aptitud' => 'Evaluación de aptitud.',
                    'factor_conocimientos' => 'Examen de conocimientos.',
                    'factor_disciplina' => 'Historial disciplinario.',
                    'factor_puntualidad' => 'Registro de puntualidad.',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createConvocatoria(array $overrides = []): Convocatoria
    {
        return Convocatoria::create([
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
            'requisitos_especificos' => 'Título profesional.',
            'detalles_especificos' => [],
            ...$overrides,
        ]);
    }
}
