<?php

namespace Tests\Feature;

use App\Jobs\GenerateConvocatoriaPdf;
use App\Models\CalendarioEvento;
use App\Models\CatalogoPlaza;
use App\Models\CatalogoSalario;
use App\Models\Convocatoria;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\ConvocatoriaDocxPdfGenerator;
use App\Services\ConvocatoriaScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DictaminadorWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_convocatoria_defaults_close_date_to_ten_business_days(): void
    {
        $this->travelTo('2026-09-14 12:00:00');
        CalendarioEvento::factory()->create([
            'titulo' => 'Feriado durante recepción',
            'fecha' => '2026-09-18',
            'es_no_laborable' => true,
        ]);
        CalendarioEvento::factory()->create([
            'titulo' => 'Feriado durante vigencia',
            'fecha' => '2026-11-12',
            'es_no_laborable' => true,
        ]);
        CalendarioEvento::factory()->create([
            'titulo' => 'Cierre institucional durante vigencia',
            'fecha' => '2026-11-13',
            'es_no_laborable' => true,
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-E3817-DEADLINE',
            'diagonal' => 'DIA-DEADLINE-001',
            'categoria' => 'Nivel 17',
            'descripcion_plaza' => 'Profesor de prueba',
            'horas_plaza' => '40',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ingeniería y Tecnología',
            'disciplina_area_conocimiento' => 'Sistemas',
            'asignaturas' => ['Programación'],
            'adscripcion' => 'Instituto',
            'departamento_adscripcion' => 'Departamento de Sistemas',
            'perfil_academico_requerido' => 'Licenciatura en Sistemas',
            'requisitos_reglamentarios' => 'Reglamento vigente',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-E3817-DEADLINE',
            'sueldo_mensual' => '32500.00',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['fecha_publicacion'] = '2026-09-14';
        $data['detalles']['diagonal'] = 'DIA-DEADLINE-001';
        unset($data['detalles']['clave_presupuestal']);
        unset($data['fecha_fin']);

        $this->actingAs($admin)
            ->withSession(['_old_input' => ['fecha_publicacion' => '2026-09-14']])
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk()
            ->assertSee('29/09/2026')
            ->assertSee('16/11/2026')
            ->assertSee('data-publication-validity-days="60"', false);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('2026-09-14', $convocatoria->fecha_inicio->format('Y-m-d'));
        $this->assertSame('2026-09-29', $convocatoria->fecha_fin->format('Y-m-d'));
        $this->assertSame('2026-09-14', $convocatoria->detalles_especificos['fecha_recepcion_inicio']);
        $this->assertSame('2026-09-29', $convocatoria->detalles_especificos['fecha_recepcion_fin']);
        $this->assertSame('2026-11-16', $convocatoria->detalles_especificos['fecha_fin_vigencia']);
        $this->assertSame('2026-11-16', $convocatoria->detalles_especificos['fecha_limite_dictamenes']);
        $this->assertSame('2026-09-30', $convocatoria->detalles_especificos['cronograma']['fecha_inicio_revision']);
        $this->assertSame('2026-11-16', $convocatoria->detalles_especificos['cronograma']['fecha_limite_global']);
        $this->assertSame(60, $convocatoria->detalles_especificos['cronograma']['dias_totales_maximos']);
        $this->assertSame('12:00', $convocatoria->detalles_especificos['hora_inicio_m']);
        $this->assertSame('14:00', $convocatoria->detalles_especificos['hora_fin_m']);
        $this->assertSame('16:00', $convocatoria->detalles_especificos['hora_inicio_v']);
        $this->assertSame('19:00', $convocatoria->detalles_especificos['hora_fin_v']);
    }

    public function test_schedule_keeps_preliminary_review_between_fifteen_and_thirty_business_days(): void
    {
        $this->travelTo('2026-09-14 12:00:00');
        $convocatoria = $this->createConvocatoria([
            'estatus' => 'Cerrada',
            'fecha_inicio' => '2026-09-14',
            'fecha_fin' => '2026-09-29',
            'fecha_publicacion' => '2026-09-14',
        ]);
        $scheduleService = app(ConvocatoriaScheduleService::class);
        $schedule = $scheduleService->calculate($convocatoria);

        $this->assertSame('2026-11-12', $schedule['fecha_limite_global']);
        $this->assertSame(
            '2026-09-30',
            $schedule['fecha_inicio_revision'],
        );
        $this->assertArrayHasKey('fecha_preliminar_minima', $schedule);
        $this->assertArrayHasKey('fecha_preliminar_maxima', $schedule);
        $this->assertSame('dias habiles', $schedule['unidad_revision']);
    }

    public function test_convocatoria_number_uses_a_prefix_for_its_classification(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $this->createConvocatoria([
            'numero_convocatoria' => 'CONV-2026-01',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['tipo_concurso'] = 'Cerrada';
        $data['tipo_personal'] = 'No docente';
        $data['detalles'] = [
            'clave_presupuestal' => 'ND-2026-01',
            'descripcion_plaza' => 'Puesto administrativo',
            'grupo_puesto' => 'Administrativo',
            'categoria_vacante' => 'Nivel 4',
            'salario' => '12000.00',
            'horas' => '40',
        ];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseCount('convocatorias', 2);
        $this->assertDatabaseHas('convocatorias', [
            'numero_convocatoria' => 'CONV-2026-01',
            'tipo_concurso' => 'Abierta',
        ]);
        $this->assertDatabaseHas('convocatorias', [
            'numero_convocatoria' => 'CCND001/2026',
            'tipo_concurso' => 'Cerrada',
        ]);
    }

    public function test_convocatoria_number_can_be_manually_set_to_a_valid_value(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $this->createConvocatoria([
            'numero_convocatoria' => 'DOC-TEST-001',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['numero_convocatoria'] = 'CAD005/2026';

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseHas('convocatorias', [
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'numero_convocatoria' => 'CAD005/2026',
        ]);
        $this->assertSame(
            'CAD005/2026',
            Convocatoria::query()->where('numero_convocatoria', 'CAD005/2026')->firstOrFail()
                ->detalles_especificos['numero_convocatoria'],
        );
        $this->assertDatabaseCount('convocatorias', 2);
    }

    public function test_custom_convocatoria_number_must_match_the_selected_prefix_and_publication_year(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['CAND001/2026', 'CAD001/2025', 'CAD000/2026'] as $numeroConvocatoria) {
            $data = $this->convocatoriaData();
            $data['numero_convocatoria'] = $numeroConvocatoria;

            $this->actingAs($admin)
                ->post(route('admin.convocatorias.store'), $data)
                ->assertSessionHasErrors('numero_convocatoria');
        }

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_custom_convocatoria_number_must_be_unique(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $this->createConvocatoria([
            'numero_convocatoria' => 'CAD001/2026',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
        ]);
        $data = $this->convocatoriaData();
        $data['numero_convocatoria'] = 'CAD001/2026';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('numero_convocatoria');

        $this->assertDatabaseCount('convocatorias', 1);
    }

    public function test_stale_automatic_convocatoria_suggestion_is_recomputed_when_saving(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $this->createConvocatoria([
            'numero_convocatoria' => 'CAD001/2026',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
        ]);
        $data = $this->convocatoriaData();
        $data['numero_convocatoria'] = 'CAD001/2026';
        $data['numero_convocatoria_sugerido'] = 'CAD001/2026';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseHas('convocatorias', [
            'numero_convocatoria' => 'CAD002/2026',
        ]);
    }

    public function test_convocatoria_number_can_be_corrected_when_updating(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'E3617-EDIT-NUMBER',
            'diagonal' => 'DIA-E3617-EDIT-NUMBER',
            'categoria' => 'Profesor Asociado',
            'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
            'horas_plaza' => '20',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ciencias Exactas e Ingenierías',
            'disciplina_area_conocimiento' => 'Matemáticas',
            'asignaturas' => ['Álgebra'],
            'adscripcion' => 'Departamento de Ciencias Básicas',
            'departamento_adscripcion' => 'Ciencias Básicas',
            'perfil_academico_requerido' => 'Maestría en Matemáticas.',
            'requisitos_reglamentarios' => 'Cumplir la normativa institucional vigente.',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'E3617-EDIT-NUMBER',
            'sueldo_mensual' => '18000.00',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Queue::fake([GenerateConvocatoriaPdf::class]);
        $convocatoria = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Abierta',
            'Docente',
            '2026-12-01',
            [
                ...self::convocatoriaVariants()['docente abierta'][2],
                'clave_presupuestal' => 'E3617-EDIT-NUMBER',
                'diagonal' => 'DIA-E3617-EDIT-NUMBER',
            ],
        );
        Queue::assertPushed(
            GenerateConvocatoriaPdf::class,
            fn (GenerateConvocatoriaPdf $job): bool => $job->convocatoriaId === $convocatoria->id,
        );
        $data = $this->convocatoriaData();
        $data['numero_convocatoria'] = 'CAD007/2026';

        $this->actingAs($admin)
            ->put(route('admin.convocatorias.update', $convocatoria), [
                ...$data,
                'titulo' => $convocatoria->titulo,
                'fecha_inicio' => $convocatoria->fecha_inicio->toDateString(),
                'fecha_fin' => $convocatoria->fecha_fin->toDateString(),
                'detalles' => [
                    ...self::convocatoriaVariants()['docente abierta'][2],
                    'clave_presupuestal' => 'E3617-EDIT-NUMBER',
                    'diagonal' => 'DIA-E3617-EDIT-NUMBER',
                ],
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertSame('CAD007/2026', $convocatoria->refresh()->numero_convocatoria);
        $this->assertSame('CAD007/2026', $convocatoria->detalles_especificos['numero_convocatoria']);
        Queue::assertPushedTimes(GenerateConvocatoriaPdf::class, 2);
    }

    public function test_update_allows_preserving_its_diagonal_when_another_convocatoria_already_references_it(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $this->createTeachingCatalogPlaza('E3617-UPDATE-DIAGONAL', 'DIA-E3617-UPDATE');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Queue::fake([GenerateConvocatoriaPdf::class]);

        $convocatoria = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Abierta',
            'Docente',
            '2026-12-01',
            [
                ...self::convocatoriaVariants()['docente abierta'][2],
                'clave_presupuestal' => 'E3617-UPDATE-DIAGONAL',
                'diagonal' => 'DIA-E3617-UPDATE',
            ],
        );
        $this->createConvocatoria([
            'detalles_especificos' => [
                'clave_presupuestal' => 'E3617-LEGACY-DUPLICATE',
                'diagonal' => 'DIA-E3617-UPDATE',
            ],
        ]);
        $data = $this->convocatoriaData();
        $data['numero_convocatoria'] = $convocatoria->numero_convocatoria;

        $this->actingAs($admin)
            ->put(route('admin.convocatorias.update', $convocatoria), [
                ...$data,
                'titulo' => 'Convocatoria actualizada',
                'fecha_inicio' => $convocatoria->fecha_inicio->toDateString(),
                'fecha_fin' => $convocatoria->fecha_fin->toDateString(),
                'detalles' => [
                    ...self::convocatoriaVariants()['docente abierta'][2],
                    'clave_presupuestal' => 'E3617-UPDATE-DIAGONAL',
                    'diagonal' => 'DIA-E3617-UPDATE',
                    'descripcion_plaza' => 'Descripción editada manualmente',
                ],
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria->refresh();
        $this->assertSame(
            $convocatoria->numero_convocatoria.' - '.$convocatoria->detalles_especificos['clave_presupuestal'],
            $convocatoria->titulo,
        );
        $this->assertSame('DIA-E3617-UPDATE', $convocatoria->detalles_especificos['diagonal']);
        $this->assertSame(
            'Descripción editada manualmente',
            $convocatoria->detalles_especificos['descripcion_plaza'],
        );
        Queue::assertPushedTimes(GenerateConvocatoriaPdf::class, 2);
    }

    public function test_update_rejects_changing_to_a_diagonal_reserved_by_another_convocatoria(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $this->createTeachingCatalogPlaza('E3617-UPDATE-AVAILABLE', 'DIA-E3617-AVAILABLE');
        $this->createTeachingCatalogPlaza('E3809-UPDATE-RESERVED', 'DIA-E3809-RESERVED');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Queue::fake([GenerateConvocatoriaPdf::class]);
        $convocatoria = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Abierta',
            'Docente',
            '2026-12-01',
            [
                ...self::convocatoriaVariants()['docente abierta'][2],
                'clave_presupuestal' => 'E3617-UPDATE-AVAILABLE',
                'diagonal' => 'DIA-E3617-AVAILABLE',
            ],
        );
        $this->createConvocatoria([
            'detalles_especificos' => [
                'clave_presupuestal' => 'E3809-UPDATE-RESERVED',
                'diagonal' => 'DIA-E3809-RESERVED',
            ],
        ]);
        $data = $this->convocatoriaData();
        $data['numero_convocatoria'] = $convocatoria->numero_convocatoria;

        $this->actingAs($admin)
            ->put(route('admin.convocatorias.update', $convocatoria), [
                ...$data,
                'fecha_inicio' => $convocatoria->fecha_inicio->toDateString(),
                'fecha_fin' => $convocatoria->fecha_fin->toDateString(),
                'detalles' => [
                    ...self::convocatoriaVariants()['docente abierta'][2],
                    'clave_presupuestal' => 'E3809-UPDATE-RESERVED',
                    'diagonal' => 'DIA-E3809-RESERVED',
                ],
            ])
            ->assertSessionHasErrors([
                'detalles.diagonal' => 'La diagonal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
            ]);

        $this->assertSame('DIA-E3617-AVAILABLE', $convocatoria->refresh()->detalles_especificos['diagonal']);
        Queue::assertPushedTimes(GenerateConvocatoriaPdf::class, 1);
    }

    public function test_edit_form_shows_the_non_teaching_schedule_and_automatic_dates(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'fecha_publicacion' => '2026-12-01',
            'detalles_especificos' => [
                ...self::convocatoriaVariants()['no docente abierta'][2],
                'dia_desierto' => today()->addDays(11)->toDateString(),
                'fecha_inicio_dit' => today()->addDays(12)->toDateString(),
                'fecha_fin_dit' => today()->addDays(13)->toDateString(),
                'fecha_resultados_pre' => today()->addDays(14)->toDateString(),
                'fecha_inconformidad' => today()->addDays(15)->toDateString(),
                'hora_inicio_in' => '12:00',
                'hora_fin_in' => '13:00',
                'fecha_dictamen_def' => today()->addDays(16)->toDateString(),
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.edit', $convocatoria))
            ->assertOk()
            ->assertSee('data-preserve-catalog-values', false)
            ->assertSee('id="tipo_personal" disabled', false)
            ->assertSee('name="tipo_personal" value="No docente"', false)
            ->assertSee('El tipo de personal no puede cambiarse después de crear la convocatoria.')
            ->assertSee('Bases para concurso abierto de personal no docente')
            ->assertSee('name="detalles[grupo_puesto]"', false)
            ->assertSee('Cronograma del concurso no docente')
            ->assertSee('name="detalles[dia_desierto]"', false)
            ->assertSee('name="detalles[fecha_dictamen_def]"', false)
            ->assertSee('Periodo de recepción:')
            ->assertSee('01/12/2026 al 01/01/2027')
            ->assertSee('29/01/2027')
            ->assertSee('data-automatic-closing-date', false)
            ->assertSee('data-automatic-review-deadline', false);
    }

    public function test_update_rejects_personnel_type_changes_in_either_direction(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatorias = [
            [
                $this->createConvocatoria([
                    'numero_convocatoria' => 'CAD001/2026',
                    'tipo_personal' => 'Docente',
                ]),
                'No docente',
            ],
            [
                $this->createConvocatoria([
                    'numero_convocatoria' => 'CAND001/2026',
                    'tipo_personal' => 'No docente',
                ]),
                'Docente',
            ],
        ];

        foreach ($convocatorias as [$convocatoria, $tipoPersonalSolicitado]) {
            $this->actingAs($admin)
                ->put(route('admin.convocatorias.update', $convocatoria), [
                    'tipo_concurso' => $convocatoria->tipo_concurso,
                    'tipo_personal' => $tipoPersonalSolicitado,
                ])
                ->assertSessionHasErrors([
                    'tipo_personal' => 'El tipo de personal no puede cambiarse después de crear la convocatoria.',
                ]);

            $this->assertSame(
                $convocatoria->tipo_personal,
                $convocatoria->refresh()->tipo_personal,
            );
        }
    }

    public function test_pdf_generation_job_persists_the_generated_pdf(): void
    {
        $convocatoria = $this->createConvocatoria();
        Storage::fake('onedrive_sync');
        $docxPdfGenerator = $this->mock(ConvocatoriaDocxPdfGenerator::class);
        $docxPdfGenerator->shouldReceive('hasTemplateAvailable')
            ->once()
            ->andReturnTrue();
        $docxPdfGenerator->shouldReceive('persistPdf')
            ->once()
            ->with($convocatoria);

        (new GenerateConvocatoriaPdf($convocatoria->id))->handle($docxPdfGenerator);
    }

    public function test_convocatoria_number_is_generated_when_the_request_omits_it(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        unset($data['numero_convocatoria']);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseHas('convocatorias', [
            'numero_convocatoria' => 'CAD001/2026',
        ]);
        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('CAD001/2026', $convocatoria->detalles_especificos['numero_convocatoria']);
    }

    public function test_convocatoria_number_sequences_increment_by_classification_and_restart_each_year(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $plazasNoDocentesAbiertas = self::convocatoriaVariants()['no docente abierta'][2];

        $primeraAbierta = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Abierta',
            'No docente',
            '2026-12-01',
            [...$plazasNoDocentesAbiertas, 'clave_presupuestal' => 'ND-A-001'],
        );
        $segundaAbierta = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Abierta',
            'No docente',
            '2026-12-02',
            [...$plazasNoDocentesAbiertas, 'clave_presupuestal' => 'ND-A-002'],
        );
        $primeraCerrada = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Cerrada',
            'No docente',
            '2026-12-02',
            [...self::convocatoriaVariants()['no docente cerrada'][2], 'clave_presupuestal' => 'ND-C-001'],
        );
        $primeraAbiertaDelAnio = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Abierta',
            'No docente',
            '2027-01-04',
            [...$plazasNoDocentesAbiertas, 'clave_presupuestal' => 'ND-A-003'],
        );

        $this->assertSame('CAND001/2026', $primeraAbierta->numero_convocatoria);
        $this->assertSame('CAND002/2026', $segundaAbierta->numero_convocatoria);
        $this->assertSame('CCND001/2026', $primeraCerrada->numero_convocatoria);
        $this->assertSame('CAND001/2027', $primeraAbiertaDelAnio->numero_convocatoria);
    }

    public function test_changing_convocatoria_classification_assigns_a_number_from_the_new_sequence(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoriaThroughAdmin(
            $admin,
            'Abierta',
            'No docente',
            '2026-12-01',
            [...self::convocatoriaVariants()['no docente abierta'][2], 'clave_presupuestal' => 'ND-A-EDIT'],
        );

        $this->actingAs($admin)
            ->put(route('admin.convocatorias.update', $convocatoria), [
                ...$this->convocatoriaData(),
                'titulo' => $convocatoria->titulo,
                'tipo_concurso' => 'Cerrada',
                'tipo_personal' => 'No docente',
                'fecha_inicio' => $convocatoria->fecha_inicio->toDateString(),
                'fecha_fin' => $convocatoria->fecha_fin->toDateString(),
                'detalles' => [
                    ...self::convocatoriaVariants()['no docente cerrada'][2],
                    'clave_presupuestal' => 'ND-C-EDIT',
                ],
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria->refresh();
        $this->assertSame('CCND001/2026', $convocatoria->numero_convocatoria);
        $this->assertSame('CCND001/2026', $convocatoria->detalles_especificos['numero_convocatoria']);
    }

    public function test_open_teaching_creation_generates_title_and_allows_catalog_overrides(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'DOC-E3817-001',
            'diagonal' => 'DIA-DOC-E3817-001',
            'nombre' => 'Ana López Ruiz',
            'rfc' => 'ABC001231XYZ',
            'curp' => 'ABCD001231HDFXXX01',
            'ur' => 'ITM',
            'categoria' => 'Nivel 17',
            'descripcion_plaza' => 'Profesor de sistemas',
            'horas_plaza' => '40',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ingeniería y Tecnología',
            'disciplina_area_conocimiento' => 'Sistemas Computacionales',
            'asignaturas' => ['Programación', 'Bases de datos'],
            'adscripcion' => 'Facultad de Ingeniería',
            'departamento_adscripcion' => 'Departamento de Computación',
            'perfil_academico_requerido' => 'Doctorado en Computación',
            'requisitos_reglamentarios' => 'Reglamento vigente',
            'periodo_contratacion' => '10 meses',
            'generales' => 'Experiencia en docencia del área',
            'alternativa_i' => 'Presentar programa de estudios',
            'alternativa_ii' => null,
            'tipo_alternativa' => '1',
        ]);
        CatalogoSalario::query()->create([
            'clave_presupuestal' => 'DOC-E3817-001',
            'sueldo_mensual' => '32500.00',
        ]);

        $this->actingAs($administrator)
            ->get(route('admin.convocatorias.create', [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
            ]))
            ->assertOk()
            ->assertSee('data-employee-plaza-dialog', false)
            ->assertSee('data-employee-plaza-message', false)
            ->assertSee('El nombre, RFC y CURP no se copiarán a la convocatoria.')
            ->assertSee('Aceptar')
            ->assertSee('Cancelar')
            ->assertSee('name="lugar"', false)
            ->assertSee('name="fecha_publicacion"', false)
            ->assertDontSee('name="titulo"', false)
            ->assertSee('name="detalles[clave_presupuestal]"', false)
            ->assertSee('name="detalles[descripcion_plaza]"', false)
            ->assertSee('name="detalles[salario]"', false)
            ->assertSee('name="detalles[ur]"', false)
            ->assertSee('name="detalles[jornada]"', false)
            ->assertSee('data-catalog-preview="ur"', false)
            ->assertSee('data-catalog-preview="jornada"', false)
            ->assertSee('name="detalles[periodo_contratacion]"', false)
            ->assertDontSee('name="detalles[horario_recepcion]"', false)
            ->assertSee('name="detalles[hora_inicio_m]"', false)
            ->assertSee('name="detalles[hora_fin_m]"', false)
            ->assertSee('name="detalles[hora_inicio_v]"', false)
            ->assertSee('name="detalles[hora_fin_v]"', false)
            ->assertSee('name="detalles[generales]"', false)
            ->assertSee('name="detalles[alternativa1]"', false)
            ->assertSee('name="detalles[alternativa2]"', false)
            ->assertSee('name="detalles[alternativas_seleccionadas][]"', false)
            ->assertDontSee('Documentación obligatoria')
            ->assertDontSee('Todas las pruebas de evaluación institucionales se incluirán automáticamente.')
            ->assertSee('Fecha límite de dictámenes y trámites')
            ->assertDontSee('name="requisitos_especificos"', false)
            ->assertDontSee('id="detalles_horas_docente_abierta"', false);

        $this->post(route('admin.convocatorias.store'), [
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'lugar' => 'Instituto Tecnológico de Matamoros',
            'fecha_publicacion' => '2026-12-01',
            'detalles' => [
                'clave_presupuestal' => 'DOC-E3817-001',
                'ur' => 'FALSA',
                'jornada' => '18.5',
                'descripcion_plaza' => 'Profesor de sistemas especializado',
                'salario' => '36000.00',
                'categoria_nivel' => 'Nivel 17 personalizado',
                'periodo_contratacion' => '8 meses',
                'hora_inicio_m' => '09:30',
                'hora_fin_m' => '11:30',
                'hora_inicio_v' => '15:30',
                'hora_fin_v' => '17:30',
                'generales' => 'Texto alterado',
                'alternativa1' => 'Alternativa I alterada',
                'alternativa2' => 'No aplica.',
                'alternativas_seleccionadas' => ['1'],
            ],
        ])->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $details = $convocatoria->detalles_especificos;
        $this->assertSame(
            'CAD001/2026 - DOC-E3817-001',
            $convocatoria->titulo,
        );
        $this->assertSame('2026-12-01', $convocatoria->fecha_publicacion->toDateString());
        $this->assertSame('2026-12-01', $convocatoria->fecha_inicio->toDateString());
        $this->assertSame('2026-12-15', $convocatoria->fecha_fin->toDateString());
        $this->assertSame('CAD001/2026', $details['numero_convocatoria']);
        $this->assertSame('Instituto Tecnológico de Matamoros', $details['lugar_emision']);
        $this->assertSame('Matamoros, Tamaulipas', $details['localidad_instituto']);
        $this->assertSame('TecNM de Matamoros', $details['lugar_recepcion']);
        $this->assertSame('Por definir', $details['horario_recepcion']);
        $this->assertSame('09:30', $details['hora_inicio_m']);
        $this->assertSame('11:30', $details['hora_fin_m']);
        $this->assertSame('15:30', $details['hora_inicio_v']);
        $this->assertSame('17:30', $details['hora_fin_v']);
        $this->assertSame('8 meses', $details['periodo_contratacion']);
        $this->assertSame('DIA-DOC-E3817-001', $details['diagonal']);
        $this->assertSame('FALSA', $details['ur']);
        $this->assertSame('18.5', $details['jornada']);
        $this->assertSame('Experiencia en docencia del área', $details['generales']);
        $this->assertSame('Alternativa I alterada', $details['alternativa1']);
        $this->assertSame('No aplica.', $details['alternativa2']);
        $this->assertSame(['1'], $details['alternativas_seleccionadas']);
        $this->assertArrayNotHasKey('nombre', $details);
        $this->assertArrayNotHasKey('rfc', $details);
        $this->assertArrayNotHasKey('curp', $details);
        $this->assertSame('Profesor de sistemas especializado', $details['descripcion_plaza']);
        $this->assertSame('Nivel 17 personalizado', $details['categoria_nivel']);
        $this->assertSame('2027-01-29', $details['fecha_limite_dictamenes']);
        $this->assertSame(['Programación', 'Bases de datos'], $details['asignaturas']);
        $this->assertSame(Convocatoria::EVALUATION_TESTS, $details['pruebas_evaluacion']);
        $this->assertSame('36000.00', $convocatoria->salario);

        $this->actingAs($administrator)
            ->post(route('admin.convocatorias.store'), [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
                'lugar' => 'Matamoros, Tamaulipas',
                'fecha_publicacion' => '2026-12-01',
                'detalles' => ['clave_presupuestal' => 'DOC-E3817-001'],
            ])
            ->assertSessionHasErrors('detalles.clave_presupuestal');

        $this->assertDatabaseCount('convocatorias', 1);
    }

    public function test_open_teaching_creation_uses_catalog_values_when_the_form_sends_placeholders(): void
    {
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'DOC-E3817-002',
            'diagonal' => 'DIA-PLACEHOLDER-002',
            'categoria' => 'Nivel 17',
            'descripcion_plaza' => 'Profesor de prueba',
            'horas_plaza' => '40',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ingeniería y Tecnología',
            'disciplina_area_conocimiento' => 'Sistemas',
            'asignaturas' => ['Programación'],
            'adscripcion' => 'Instituto',
            'departamento_adscripcion' => 'Departamento de Sistemas',
            'perfil_academico_requerido' => 'Licenciatura en Sistemas',
            'requisitos_reglamentarios' => 'Reglamento vigente',
        ]);
        CatalogoSalario::query()->create([
            'clave_presupuestal' => 'DOC-E3817-002',
            'sueldo_mensual' => '32500.00',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.convocatorias.store'), [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
                'titulo' => 'Convocatoria con sueldo de catálogo',
                'lugar' => 'Matamoros, Tamaulipas',
                'fecha_publicacion' => today()->toDateString(),
                'detalles' => [
                    'diagonal' => 'DIA-PLACEHOLDER-002',
                    'salario' => '',
                    'categoria_nivel' => 'Por definir',
                    'descripcion_plaza' => 'Por definir',
                    'area_materia' => 'Por definir',
                    'asignaturas' => ['Por definir'],
                ],
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('32500.00', $convocatoria->salario);
        $this->assertSame('32500.00', $convocatoria->detalles_especificos['salario']);
        $this->assertSame('Nivel 17', $convocatoria->detalles_especificos['categoria_nivel']);
        $this->assertSame('Profesor de prueba', $convocatoria->detalles_especificos['descripcion_plaza']);
        $this->assertSame('Sistemas', $convocatoria->detalles_especificos['area_materia']);
        $this->assertSame(['Programación'], $convocatoria->detalles_especificos['asignaturas']);
    }

    public function test_open_teaching_creation_rejects_an_alternative_not_present_in_the_catalog(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-E3817-009',
            'diagonal' => 'DIA-ALT-009',
            'alternativa_i' => 'Presentar programa de estudios',
            'alternativa_ii' => null,
            'tipo_alternativa' => '1',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.convocatorias.create', [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
            ]))
            ->post(route('admin.convocatorias.store'), [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
                'lugar' => 'Instituto Tecnológico de Matamoros',
                'fecha_publicacion' => today()->toDateString(),
                'alternativas_seleccionadas_present' => '1',
                'detalles' => [
                    'clave_presupuestal' => 'DOC-E3817-009',
                    'alternativas_seleccionadas' => ['2'],
                    'alternativa2' => 'Alternativa que no existe en el catálogo',
                ],
            ])
            ->assertRedirect(route('admin.convocatorias.create', [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
            ]))
            ->assertSessionHasErrors([
                'detalles.alternativas_seleccionadas' => 'Solo puedes seleccionar alternativas con texto disponible en el catálogo.',
            ]);

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_a_docente_reservation_does_not_block_the_same_no_docente_budget_key(): void
    {
        $sharedKey = 'SHARED-E3817-001';
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $sharedKey,
            'categoria' => 'Nivel docente',
            'descripcion_plaza' => 'Plaza docente compartida',
            'horas_plaza' => '40',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ciencias',
            'disciplina_area_conocimiento' => 'Sistemas',
            'asignaturas' => ['Programación'],
            'adscripcion' => 'Instituto',
            'departamento_adscripcion' => 'Departamento docente',
            'perfil_academico_requerido' => 'Licenciatura',
            'requisitos_reglamentarios' => 'Reglamento vigente',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $sharedKey,
            'sueldo_mensual' => '30000.00',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => $sharedKey,
            'categoria' => 'Nivel no docente',
            'descripcion_plaza' => 'Plaza no docente compartida',
            'grupo_puesto' => 'Grupo administrativo',
            'horas_plaza' => '40',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '09:00 a 17:00',
            'adscripcion' => 'Instituto',
            'escolaridad_minima' => 'Preparatoria',
            'competencias' => 'Organización',
            'requisitos_ingreso' => 'Experiencia comprobable',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => $sharedKey,
            'sueldo_mensual' => '18000.00',
        ]);
        Convocatoria::query()->create([
            'titulo' => 'Convocatoria docente activa',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'categoria_nivel' => 'Nivel docente',
            'plaza_disponible' => '1',
            'jornada_horario' => 'Tiempo completo',
            'fecha_inicio' => today(),
            'fecha_fin' => today()->addWeekdays(10),
            'estatus' => 'Activa',
            'detalles_especificos' => [
                'clave_presupuestal' => $sharedKey,
                'plazas_seleccionadas' => ['E3817'],
            ],
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->post(route('admin.convocatorias.store'), [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'No docente',
                'lugar' => 'Instituto Tecnológico de Matamoros',
                'fecha_publicacion' => today()->toDateString(),
                'detalles' => [
                    'clave_presupuestal' => $sharedKey,
                    'descripcion_plaza' => 'Descripción manual',
                    'grupo_puesto' => 'Grupo manual',
                    'categoria_nivel' => 'Nivel manual',
                    'salario' => '1',
                    'jornada_horario' => 'Horario manual',
                    'adscripcion' => 'Adscripción manual',
                    'escolaridad_minima' => 'Escolaridad manual',
                    'competencias' => 'Competencias manuales',
                    'requisitos_ingreso' => 'Requisitos manuales',
                ],
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->where('tipo_personal', 'No docente')->firstOrFail();
        $this->assertSame(
            $convocatoria->numero_convocatoria.' - '.$sharedKey,
            $convocatoria->titulo,
        );
        $this->assertSame('Plaza no docente compartida', $convocatoria->detalles_especificos['descripcion_plaza']);
        $this->assertSame('18000.00', $convocatoria->salario);

        Convocatoria::query()->where('titulo', 'Convocatoria docente activa')->delete();

        $this->actingAs($administrator)
            ->post(route('admin.convocatorias.store'), [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
                'lugar' => 'Matamoros, Tamaulipas',
                'fecha_publicacion' => today()->toDateString(),
                'detalles' => [
                    'clave_presupuestal' => $sharedKey,
                    'documentacion_obligatoria' => 'Documentación requerida de prueba.',
                ],
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        $teachingConvocatoria = Convocatoria::query()
            ->where('tipo_personal', 'Docente')
            ->firstOrFail();
        $this->assertSame(
            $teachingConvocatoria->numero_convocatoria.' - '.$sharedKey,
            $teachingConvocatoria->titulo,
        );
        $this->assertSame($sharedKey, $teachingConvocatoria->detalles_especificos['clave_presupuestal']);
        $this->assertSame('30000.00', $teachingConvocatoria->salario);
    }

    public function test_non_docente_creation_rejects_a_close_date_before_ten_business_days(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['tipo_personal'] = 'No docente';
        $data['fecha_fin'] = '2026-12-14';
        $data['detalles'] = self::convocatoriaVariants()['no docente abierta'][2];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors([
                'fecha_fin' => 'La fecha de cierre de una convocatoria no docente debe ser a partir del 15/12/2026 (10 días hábiles después del inicio).',
            ]);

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
        $this->assertSame('2027-01-29', $convocatoria->reviewerDeadline()->toDateString());

        $this->travelTo('2027-01-29 12:00:00');
        $this->assertTrue(Convocatoria::visibleToReviewer()->whereKey($convocatoria->id)->exists());

        $this->travelTo('2027-01-30 00:00:00');
        $this->assertFalse(Convocatoria::visibleToReviewer()->whereKey($convocatoria->id)->exists());

        $this->travelTo('2026-12-01 12:00:00');
        $noDocente = $this->createConvocatoria([
            'estatus' => 'Borrador',
            'tipo_personal' => 'No docente',
        ]);
        $noDocente->update(['estatus' => 'Activa']);
        $noDocente->refresh();

        $this->assertSame('2027-01-29', $noDocente->reviewerDeadline()->toDateString());
        $this->assertSame('días naturales', $noDocente->reviewerDeadlineUnit());

        $this->travelTo('2027-01-29 12:00:00');
        $this->assertTrue(Convocatoria::visibleToReviewer()->whereKey($noDocente->id)->exists());

        $this->travelTo('2027-01-30 00:00:00');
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
            'estatus' => Postulacion::STATUS_ADMIN_APPROVED,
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
            ->assertSee('Límite general: 29/01/2027')
            ->assertSee('El cierre previsto rebasa el límite general');
    }

    public function test_admin_convocatoria_search_finds_title_number_and_diagonal(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $titleMatch = $this->createConvocatoria([
            'titulo' => 'CAD999/2026 - E3817',
            'numero_convocatoria' => 'CAD999/2026',
            'detalles_especificos' => ['diagonal' => 'DIA-TITLE-SEARCH'],
        ]);
        $this->createConvocatoria([
            'titulo' => 'Otra convocatoria',
            'numero_convocatoria' => 'CAD998/2026',
            'detalles_especificos' => ['diagonal' => 'DIA-OTHER'],
        ]);

        foreach ([
            'title search' => 'CAD999',
            'number search' => 'CAD999/2026',
            'diagonal search' => 'DIA-TITLE-SEARCH',
        ] as $case => $term) {
            $this->actingAs($admin)
                ->get(route('admin.convocatorias.index', ['buscar' => $term]))
                ->assertOk()
                ->assertSee($titleMatch->titulo);
        }
    }

    public function test_admin_convocatoria_filters_type_personnel_status_and_expiring_sort(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $expiring = $this->createConvocatoria([
            'titulo' => 'Convocatoria próxima',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'No docente',
            'estatus' => 'Activa',
            'fecha_fin' => today()->addDays(3)->toDateString(),
        ]);
        $this->createConvocatoria([
            'titulo' => 'Convocatoria cerrada',
            'tipo_concurso' => 'Cerrada',
            'tipo_personal' => 'Docente',
            'estatus' => 'Cerrada',
            'fecha_fin' => today()->addMonth()->toDateString(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.index', [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'No docente',
                'estatus' => 'Activa',
                'orden' => 'por_vencer',
            ]))
            ->assertOk()
            ->assertSee($expiring->titulo)
            ->assertDontSee('Convocatoria cerrada');
    }

    public function test_admin_can_open_published_convocatoria_detail_from_management_list(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria(['titulo' => 'Convocatoria visible para administración']);

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.index'))
            ->assertOk()
            ->assertSee('Vista previa PDF')
            ->assertSee(route('admin.convocatorias.preview-pdf', $convocatoria), false)
            ->assertDontSee(route('convocatorias.show', $convocatoria), false);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee($convocatoria->titulo)
            ->assertSee('title="Vista previa en PDF de convocatoria abierta"', false)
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
            ->assertSee('title="Vista previa en PDF de convocatoria abierta"', false)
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
        Storage::fake('onedrive_sync');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => '14 OX E3617 00.0 XXXXXX',
            'diagonal' => 'DIA-TEST-CREATE-UPDATE',
            'categoria' => 'Profesor Asociado',
            'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
            'horas_plaza' => '20',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => '14 OX E3617 00.0 XXXXXX',
            'sueldo_mensual' => '18000.00',
        ]);
        $this->actingAs($admin);

        $this->post(route('admin.convocatorias.store'), $this->convocatoriaData())
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame($admin->id, $convocatoria->created_by);
        $this->assertSame('Abierta', $convocatoria->tipo_concurso);
        $this->assertSame('Docente', $convocatoria->tipo_personal);
        $this->assertSame(['E3617'], $convocatoria->detalles_especificos['plazas_seleccionadas']);
        $this->assertSame(1, $convocatoria->detalles_especificos['plazas_disponibles']);
        $this->assertSame(Convocatoria::EVALUATION_TESTS, $convocatoria->detalles_especificos['pruebas_evaluacion']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'convocatoria.created',
            'actor_id' => $admin->id,
        ]);

        $editResponse = $this->get(route('admin.convocatorias.edit', $convocatoria))
            ->assertOk()
            ->assertSee('name="titulo"', false)
            ->assertSee('Bases para concurso docente abierto')
            ->assertSee('La diagonal es la forma prioritaria de localizar una plaza; también puedes buscar por clave presupuestal.')
            ->assertSee('name="requisitos_especificos"', false)
            ->assertSee('Clave presupuestal de la plaza')
            ->assertDontSee('Lista de plazas a seleccionar')
            ->assertDontSee('Plazas disponibles')
            ->assertDontSee('Fecha de evaluación')
            ->assertDontSee('Hora de evaluación')
            ->assertDontSee('Lugar de evaluación');

        $this->put(route('admin.convocatorias.update', $convocatoria), [
            ...$this->convocatoriaData(),
            'titulo' => 'Convocatoria actualizada',
            'detalles' => [
                ...$this->convocatoriaData()['detalles'],
                'perfil_academico' => 'Doctorado en Matemáticas.',
            ],
        ])->assertRedirect(route('admin.convocatorias.index'));
        $convocatoria->refresh();
        $this->assertSame(
            $convocatoria->numero_convocatoria.' - '.$convocatoria->detalles_especificos['clave_presupuestal'],
            $convocatoria->titulo,
        );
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

    public function test_updating_convocatoria_preserves_its_saved_position_capacity(): void
    {
        $convocatoria = $this->createConvocatoria([
            'detalles_especificos' => [
                ...$this->convocatoriaData()['detalles'],
                'plazas_seleccionadas' => ['E3617'],
                'plazas_disponibles' => 3,
            ],
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->put(route('admin.convocatorias.update', $convocatoria), $this->convocatoriaData())
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertSame(3, $convocatoria->refresh()->detalles_especificos['plazas_disponibles']);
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
            ->assertSee('Documentación obligatoria')
            ->assertDontSee('name="detalles[dia_desierto]"', false)
            ->assertDontSee('Lista de plazas a seleccionar')
            ->assertDontSee('Plazas disponibles')
            ->assertDontSee('Fecha de evaluación')
            ->assertDontSee('Hora de evaluación')
            ->assertDontSee('Lugar de evaluación');
    }

    public function test_create_and_edit_forms_offer_a_native_reset_action(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria();

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk()
            ->assertSee('<button type="reset" data-convocatoria-reset', false)
            ->assertSee('Restablecer formulario');

        $this->get(route('admin.convocatorias.edit', $convocatoria))
            ->assertOk()
            ->assertSee('<button type="reset" data-convocatoria-reset', false)
            ->assertSee('Restablecer formulario');
    }

    public function test_non_teaching_forms_allow_diagonal_lookup_without_a_browser_required_budget_key(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach ([
            'Abierta' => 'detalles_clave_presupuestal_no_docente',
            'Cerrada' => 'detalles_clave_presupuestal_no_docente_cerrada',
        ] as $tipoConcurso => $inputId) {
            $response = $this->actingAs($admin)
                ->get(route('admin.convocatorias.create', [
                    'tipo_personal' => 'No docente',
                    'tipo_concurso' => $tipoConcurso,
                ]))
                ->assertOk();
            preg_match(
                '/<input\b[^>]*id="'.preg_quote($inputId, '/').'"[^>]*>/',
                (string) $response->getContent(),
                $input,
            );
            $this->assertCount(1, $input);
            $this->assertStringNotContainsString('required', $input[0]);
        }

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $response = $this->actingAs($admin)
                ->get(route('admin.convocatorias.create', [
                    'tipo_personal' => 'Docente',
                    'tipo_concurso' => $tipoConcurso,
                ]))
                ->assertOk()
                ->assertSee('data-plaza-catalog-key', false)
                ->assertDontSee('name="detalles[plazas_seleccionadas][]"', false)
                ->assertDontSee('Plazas disponibles');
        }

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'No docente',
                'tipo_concurso' => 'Cerrada',
            ]))
            ->assertOk()
            ->assertSee('name="detalles[horas]"', false)
            ->assertDontSee('Localidad del instituto')
            ->assertDontSee('name="detalles[fecha_fin_vigencia]"', false)
            ->assertDontSee('name="detalles[fecha_limite_dictamenes]"', false)
            ->assertSee('name="fecha_publicacion"', false)
            ->assertSee('Fecha límite de dictámenes y trámites');

        $openResponse = $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk();
        $openResponse->assertSee('Todas las pruebas de evaluación institucionales se incluirán automáticamente.');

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

    public function test_every_convocatoria_form_suggests_diagonals_and_budget_keys(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['Docente', 'No docente'] as $tipoPersonal) {
            foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
                $response = $this->actingAs($admin)
                    ->get(route('admin.convocatorias.create', [
                        'tipo_personal' => $tipoPersonal,
                        'tipo_concurso' => $tipoConcurso,
                    ]))
                    ->assertOk();
                preg_match_all(
                    '/<input\b[^>]*data-plaza-catalog-key[^>]*>/',
                    (string) $response->getContent(),
                    $budgetKeyInputs,
                );
                preg_match_all(
                    '/<input\b[^>]*data-plaza-catalog-diagonal[^>]*>/',
                    (string) $response->getContent(),
                    $diagonalInputs,
                );

                $this->assertCount(4, $budgetKeyInputs[0]);
                $this->assertCount(4, $diagonalInputs[0]);
                $this->assertSame(
                    8,
                    substr_count((string) $response->getContent(), 'data-plaza-suggestions-panel'),
                );
                $this->assertStringContainsString('data-diagonal-lookup-url=', (string) $response->getContent());
                $this->assertStringNotContainsString('<datalist', (string) $response->getContent());
                foreach ($budgetKeyInputs[0] as $input) {
                    $this->assertStringContainsString('data-plaza-suggestions', $input);
                    $this->assertStringNotContainsString('list=', $input);
                    $this->assertMatchesRegularExpression('/aria-controls="plaza-suggestions-[^"]+"/', $input);
                }
            }
        }
    }

    public function test_non_teaching_forms_allow_optional_alternatives_and_show_the_institute_field(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $this->actingAs($admin)
                ->get(route('admin.convocatorias.create', [
                    'tipo_personal' => 'No docente',
                    'tipo_concurso' => $tipoConcurso,
                ]))
                ->assertOk()
                ->assertSee('data-employee-plaza-dialog', false)
                ->assertSee('data-plaza-catalog-diagonal', false)
                ->assertSee('data-plaza-catalog-key', false)
                ->assertSee('name="detalles[instituto]"', false)
                ->assertSee('Instituto Tecnológico de:')
                ->assertSee('value="Matamoros"', false)
                ->assertSee('name="detalles[alternativas_seleccionadas][]"', false)
                ->assertSee('data-alternative-checkbox="1"', false)
                ->assertSee('data-alternative-checkbox="2"', false)
                ->assertSee('name="detalles[despensa_mensual]"', false)
                ->assertSee('name="detalles[dia_desierto]"', false)
                ->assertSee('name="detalles[fecha_inicio_dit]"', false)
                ->assertSee('name="detalles[fecha_fin_dit]"', false)
                ->assertSee('name="detalles[fecha_resultados_pre]"', false)
                ->assertSee('name="detalles[fecha_inconformidad]"', false)
                ->assertSee('name="detalles[hora_inicio_in]"', false)
                ->assertSee('name="detalles[hora_fin_in]"', false)
                ->assertSee('name="detalles[fecha_dictamen_def]"', false)
                ->assertSee('data-non-teaching-schedule-offset="49"', false);
        }
    }

    public function test_non_teaching_schedule_fields_are_not_shown_for_teaching_creation(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk()
            ->assertDontSee('name="detalles[dia_desierto]"', false)
            ->assertDontSee('name="detalles[hora_inicio_in]"', false);
    }

    public function test_convocatoria_form_attributes_render_on_the_form_instead_of_as_text(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'No docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk();

        $document = new \DOMDocument;
        $previousLibxmlErrorSetting = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($response->getContent());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlErrorSetting);
        }

        $forms = (new \DOMXPath($document))->query('//form[@data-convocatoria-form]');
        $this->assertNotFalse($forms);
        $form = $forms->item(0);
        $this->assertInstanceOf(\DOMElement::class, $form);

        $this->assertTrue($form->hasAttribute('data-publication-driven-creation'));
        $this->assertStringContainsString('bg-white', $form->getAttribute('class'));
        $this->assertStringNotContainsString('data-publication-driven-creation', $form->textContent);
    }

    public function test_convocatoria_creation_forms_hide_title_and_optional_additional_requirements(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['Docente', 'No docente'] as $tipoPersonal) {
            foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
                $expectedPrefix = match ([$tipoConcurso, $tipoPersonal]) {
                    ['Abierta', 'Docente'] => 'CAD',
                    ['Abierta', 'No docente'] => 'CAND',
                    ['Cerrada', 'Docente'] => 'CCD',
                    ['Cerrada', 'No docente'] => 'CCND',
                };
                $response = $this->actingAs($admin)
                    ->get(route('admin.convocatorias.create', [
                        'tipo_personal' => $tipoPersonal,
                        'tipo_concurso' => $tipoConcurso,
                    ]))
                    ->assertOk()
                    ->assertDontSee('name="titulo"', false)
                    ->assertSee('name="numero_convocatoria"', false)
                    ->assertSee('id="numero_convocatoria"', false)
                    ->assertSee('value="'.$expectedPrefix.'001/2026"', false)
                    ->assertSee('Se sugiere automáticamente y puedes editarlo.')
                    ->assertSee('name="lugar"', false)
                    ->assertSee('name="fecha_publicacion"', false)
                    ->assertSeeInOrder([
                        'name="numero_convocatoria"',
                        'name="lugar"',
                        'name="fecha_publicacion"',
                    ], false)
                    ->assertSee('value="Heroica Matamoros, Tamaulipas"', false)
                    ->assertSee('name="detalles[hora_inicio_m]"', false)
                    ->assertSee('name="detalles[hora_fin_m]"', false)
                    ->assertSee('name="detalles[hora_inicio_v]"', false)
                    ->assertSee('name="detalles[hora_fin_v]"', false)
                    ->assertSee('value="12:00"', false)
                    ->assertSee('value="14:00"', false)
                    ->assertSee('value="16:00"', false)
                    ->assertSee('value="19:00"', false)
                    ->assertDontSee('Localidad del instituto')
                    ->assertDontSee('name="detalles[fecha_fin_vigencia]"', false)
                    ->assertDontSee('name="detalles[fecha_limite_dictamenes]"', false)
                    ->assertDontSee('Información o requisitos adicionales')
                    ->assertDontSee('name="requisitos_especificos"', false);

                if ($tipoPersonal === 'Docente') {
                    $response->assertSeeInOrder([
                        'data-tipo-personal="Docente" data-tipo-concurso="'.$tipoConcurso.'"',
                        'name="detalles[ur]"',
                        'name="detalles[jornada]"',
                    ], false);
                }

                $this->assertDoesNotMatchRegularExpression(
                    '/<input[^>]*id="numero_convocatoria"[^>]*readonly/',
                    (string) $response->getContent(),
                );
            }
        }
    }

    public function test_convocatoria_number_suggestion_uses_the_selected_classification_and_publication_year(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $this->createConvocatoria([
            'numero_convocatoria' => 'CAD004/2026',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->getJson(route('admin.convocatorias.number-suggestion', [
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
                'fecha_publicacion' => '2026-12-20',
            ]))
            ->assertOk()
            ->assertExactJson(['numero_convocatoria' => 'CAD005/2026']);

        $this->getJson(route('admin.convocatorias.number-suggestion', [
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'fecha_publicacion' => '2027-01-01',
        ]))
            ->assertOk()
            ->assertExactJson(['numero_convocatoria' => 'CAD001/2027']);
    }

    public function test_deleted_latest_convocatoria_numbers_are_reused_in_order(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        Storage::fake('onedrive_sync');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatorias = [];

        foreach (range(1, 9) as $sequence) {
            $convocatorias[$sequence] = $this->createConvocatoria([
                'numero_convocatoria' => 'CAD'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT).'/2026',
                'tipo_concurso' => 'Abierta',
                'tipo_personal' => 'Docente',
                'fecha_publicacion' => '2026-12-01',
            ]);
        }

        $this->actingAs($admin)
            ->delete(route('admin.convocatorias.destroy', $convocatorias[9]))
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->getJson(route('admin.convocatorias.number-suggestion', [
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'fecha_publicacion' => '2026-12-20',
        ]))
            ->assertOk()
            ->assertExactJson(['numero_convocatoria' => 'CAD009/2026']);

        foreach ([8, 7] as $sequence) {
            $this->delete(route('admin.convocatorias.destroy', $convocatorias[$sequence]))
                ->assertRedirect(route('admin.convocatorias.index'));
        }

        $this->getJson(route('admin.convocatorias.number-suggestion', [
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'fecha_publicacion' => '2026-12-20',
        ]))
            ->assertOk()
            ->assertExactJson(['numero_convocatoria' => 'CAD007/2026']);

        foreach ([7, 8, 9] as $sequence) {
            $this->assertDatabaseMissing('convocatorias', [
                'numero_convocatoria' => 'CAD'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT).'/2026',
            ]);
        }
    }

    public function test_non_docente_creation_forms_show_an_editable_automatically_filled_close_date(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $this->actingAs($admin)
                ->get(route('admin.convocatorias.create', [
                    'tipo_personal' => 'No docente',
                    'tipo_concurso' => $tipoConcurso,
                ]))
                ->assertOk()
                ->assertSee('data-editable-auto-close-end', false)
                ->assertSee('id="fecha_fin" type="date" name="fecha_fin"', false)
                ->assertSee('value="2026-12-15"', false)
                ->assertSee('Se calcula automáticamente a 10 días hábiles de la publicación, pero puedes modificarla.');
        }
    }

    public function test_closed_convocatoria_forms_hide_removed_fields(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Cerrada',
            ]))
            ->assertOk()
            ->assertDontSee('Procesos disponibles para las personas aspirantes')
            ->assertDontSee('Categoría actual')
            ->assertDontSee('Categoría aspirada')
            ->assertDontSee('name="detalles[procesos_cerrados][]"', false)
            ->assertDontSee('id="detalles_categoria_actual"', false)
            ->assertDontSee('id="detalles_categoria_aspirada"', false)
            ->assertDontSee('name="detalles[antiguedad_minima_meses]"', false)
            ->assertDontSee('name="detalles[constancias_merito]"', false)
            ->assertDontSee('name="detalles[comision_dictaminadora]"', false)
            ->assertDontSee('name="detalles[fecha_aplicacion_factores]"', false);

        $closedNonTeachingResponse = $this->get(route('admin.convocatorias.create', [
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Cerrada',
        ]))->assertOk();
        $closedNonTeachingResponse
            ->assertDontSee('Factor de aptitud')
            ->assertDontSee('Factor de conocimientos')
            ->assertDontSee('Factor de disciplina')
            ->assertDontSee('Factor de puntualidad');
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
                'clave_presupuestal' => 'E3717',
            ],
        ]);

        $createResponse = $this->actingAs($admin)
            ->get(route('admin.convocatorias.create', [
                'tipo_personal' => 'Docente',
                'tipo_concurso' => 'Abierta',
            ]))
            ->assertOk()
            ->assertSee('name="detalles[clave_presupuestal]"', false)
            ->assertDontSee('name="detalles[plazas_seleccionadas][]"', false);

        $editResponse = $this->get(route('admin.convocatorias.edit', $convocatoria))
            ->assertOk()
            ->assertSee('aria-label="Volver a convocatorias"', false)
            ->assertSee('value="E3717"', false);

        $data = $this->convocatoriaData();

        $this->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors([
                'detalles.clave_presupuestal' => 'La clave presupuestal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
                'detalles.plazas_seleccionadas.0' => 'La plaza identificada por la clave presupuestal (E3617) ya está asignada o está ocupada.',
            ]);

        $this->put(route('admin.convocatorias.update', $convocatoria), $data)
            ->assertSessionHasErrors([
                'detalles.clave_presupuestal' => 'La clave presupuestal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
                'detalles.plazas_seleccionadas.0' => 'La plaza identificada por la clave presupuestal (E3617) ya está asignada o está ocupada.',
            ]);

        $closedData = $this->convocatoriaData();
        $closedData['tipo_concurso'] = 'Cerrada';
        $closedData['detalles'] = [
            'clave_presupuestal' => 'E3617',
            'descripcion_plaza' => 'Profesor de tiempo completo',
            'salario' => '22000.00',
            'horas' => '40',
        ];
        $this->post(route('admin.convocatorias.store'), $closedData)
            ->assertSessionHasErrors([
                'detalles.clave_presupuestal' => 'La clave presupuestal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
                'detalles.plazas_seleccionadas.0' => 'La plaza identificada por la clave presupuestal (E3617) ya está asignada o está ocupada.',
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
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $details['clave_presupuestal'],
            'diagonal' => $details['diagonal'] ?? 'DIA-REUSE-TEST',
            'categoria' => 'Profesor Asociado',
            'descripcion_plaza' => $details['descripcion_plaza'] ?? 'Profesor de carrera',
            'horas_plaza' => '20',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $details['clave_presupuestal'],
            'sueldo_mensual' => '18000.00',
        ]);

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

        $createdConvocatoria = Convocatoria::query()
            ->where('estatus', 'Activa')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(
            $createdConvocatoria->numero_convocatoria.' - '.($createdConvocatoria->detalles_especificos['clave_presupuestal'] ?? ''),
            $createdConvocatoria->titulo,
        );
        $this->assertDatabaseCount('convocatorias', 3);
    }

    #[DataProvider('convocatoriaVariants')]
    public function test_admin_can_create_each_convocatoria_variant_with_its_details(
        string $tipoPersonal,
        string $tipoConcurso,
        array $details,
    ): void {
        $this->travelTo('2026-12-01 12:00:00');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = [
            ...$this->convocatoriaData(),
            'tipo_personal' => $tipoPersonal,
            'tipo_concurso' => $tipoConcurso,
            'detalles' => $details,
        ];
        if ($tipoPersonal === 'No docente') {
            $data['fecha_fin'] = '2026-12-21';
        }

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();

        $this->assertSame($tipoPersonal, $convocatoria->tipo_personal);
        $this->assertSame($tipoConcurso, $convocatoria->tipo_concurso);
        $expectedPrefix = match ([$tipoConcurso, $tipoPersonal]) {
            ['Abierta', 'Docente'] => 'CAD',
            ['Abierta', 'No docente'] => 'CAND',
            ['Cerrada', 'Docente'] => 'CCD',
            ['Cerrada', 'No docente'] => 'CCND',
        };
        $this->assertSame($expectedPrefix.'001/2026', $convocatoria->numero_convocatoria);
        $this->assertSame($expectedPrefix.'001/2026', $convocatoria->detalles_especificos['numero_convocatoria']);
        $this->assertSame('2026-12-01', $convocatoria->fecha_publicacion->toDateString());
        $this->assertSame('2026-12-01', $convocatoria->detalles_especificos['fecha_recepcion_inicio']);
        $expectedClosingDate = $tipoPersonal === 'No docente' ? '2026-12-21' : '2026-12-15';
        $this->assertSame($expectedClosingDate, $convocatoria->fecha_fin->toDateString());
        $this->assertSame($expectedClosingDate, $convocatoria->detalles_especificos['fecha_recepcion_fin']);
        $this->assertSame('01/12/2026 al '.($tipoPersonal === 'No docente' ? '21/12/2026' : '15/12/2026'), $convocatoria->detalles_especificos['periodo_vigencia']);
        $this->assertSame('2027-01-29', $convocatoria->detalles_especificos['fecha_limite_dictamenes']);
        $this->assertSame(
            $details['clave_presupuestal'].' - '.$details['descripcion_plaza'],
            $convocatoria->titulo,
        );
        $this->assertSame(1, $convocatoria->detalles_especificos['plazas_disponibles']);
        if ($tipoPersonal === 'Docente') {
            $positionCode = $tipoConcurso === 'Abierta' ? 'E3617' : 'E3815';
            $this->assertSame([$positionCode], $convocatoria->detalles_especificos['plazas_seleccionadas']);
        }
        $this->assertSame(
            $details['categoria_nivel'] ?? $details['categoria_aspirada'] ?? $details['categoria_vacante'],
            $convocatoria->categoria_nivel,
        );
        $this->assertSame('1', $convocatoria->plaza_disponible);
        $this->assertSame(
            match ([$tipoPersonal, $tipoConcurso]) {
                ['Docente', 'Abierta'] => 'Días: '.$details['jornada_dias'].'; horario: '.$details['horario_laboral'],
                ['Docente', 'Cerrada'] => $details['horas'].' horas',
                default => $details['jornada_horario'] ?? 'No especificada',
            },
            $convocatoria->jornada_horario,
        );
    }

    public function test_creating_convocatoria_uses_canonical_values_from_the_selected_catalog_key(): void
    {
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'E3617',
            'categoria' => 'Profesor Asociado',
            'descripcion_plaza' => 'Profesor de matemáticas',
            'horas_plaza' => '30',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 14:00',
            'area_conocimiento' => 'Ciencias exactas',
            'disciplina_area_conocimiento' => 'Matemáticas',
            'asignaturas' => ['Álgebra', 'Cálculo'],
        ]);
        CatalogoSalario::query()->create([
            'clave_presupuestal' => 'E3617',
            'sueldo_mensual' => '28500.75',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['detalles']['clave_presupuestal'] = 'e3617';
        $data['detalles']['descripcion_plaza'] = 'Descripción manipulada';
        $data['detalles']['categoria_nivel'] = 'Categoría manipulada';
        $data['detalles']['horas'] = '1';
        $data['detalles']['salario'] = '1.00';
        $data['detalles']['asignaturas'] = ['Materia manipulada'];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('E3617', $convocatoria->detalles_especificos['clave_presupuestal']);
        $this->assertSame('Profesor de matemáticas', $convocatoria->detalles_especificos['descripcion_plaza']);
        $this->assertSame('Profesor Asociado', $convocatoria->detalles_especificos['categoria_nivel']);
        $this->assertSame('30', $convocatoria->detalles_especificos['horas']);
        $this->assertSame(['Álgebra', 'Cálculo'], $convocatoria->detalles_especificos['asignaturas']);
        $this->assertSame('28500.75', $convocatoria->salario);
    }

    public function test_creating_convocatoria_by_diagonal_uses_its_catalog_data_and_salary_by_budget_key(): void
    {
        $budgetKey = 'SHARED-E3617-001';
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $budgetKey,
            'diagonal' => 'DIA-RESERVED',
            'categoria' => 'Nivel reservado',
            'descripcion_plaza' => 'Plaza ya convocada',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $budgetKey,
            'diagonal' => 'DIA-SELECTED',
            'categoria' => 'Nivel seleccionado',
            'descripcion_plaza' => 'Plaza de la diagonal elegida',
            'horas_plaza' => '30',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 14:00',
            'area_conocimiento' => 'Ciencias exactas',
            'disciplina_area_conocimiento' => 'Matemáticas',
            'asignaturas' => ['Álgebra'],
            'adscripcion' => 'Departamento de Ciencias',
            'departamento_adscripcion' => 'Ciencias Básicas',
            'perfil_academico_requerido' => 'Maestría en Matemáticas',
            'requisitos_reglamentarios' => 'Reglamento vigente',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $budgetKey,
            'sueldo_mensual' => '28500.75',
        ]);
        $this->createConvocatoria([
            'detalles_especificos' => [
                'clave_presupuestal' => $budgetKey,
                'diagonal' => 'DIA-RESERVED',
                'plazas_seleccionadas' => ['E3617'],
            ],
        ]);
        $data = $this->convocatoriaData();
        unset($data['detalles']['clave_presupuestal']);
        $data['detalles']['diagonal'] = 'DIA-SELECTED';
        $data['detalles']['salario'] = '';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->latest('id')->firstOrFail();
        $this->assertSame('DIA-SELECTED', $convocatoria->detalles_especificos['diagonal']);
        $this->assertSame($budgetKey, $convocatoria->detalles_especificos['clave_presupuestal']);
        $this->assertSame('Plaza de la diagonal elegida', $convocatoria->detalles_especificos['descripcion_plaza']);
        $this->assertSame('Nivel seleccionado', $convocatoria->detalles_especificos['categoria_nivel']);
        $this->assertSame(['Álgebra'], $convocatoria->detalles_especificos['asignaturas']);
        $this->assertSame('28500.75', $convocatoria->salario);

        $data['detalles']['diagonal'] = 'DIA-RESERVED';
        $this->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors([
                'detalles.diagonal' => 'La diagonal ya está asignada a otra convocatoria activa o pertenece a una cuenta registrada.',
            ]);

        $this->assertDatabaseCount('convocatorias', 2);
    }

    public function test_teacher_diagonal_with_a_supported_code_after_an_unknown_code_can_be_created(): void
    {
        $budgetKey = 'DOC-E9999-E3617-001';
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $budgetKey,
            'diagonal' => 'DIA-SUPPORTED-CODE',
        ]);
        Queue::fake([GenerateConvocatoriaPdf::class]);
        $data = $this->convocatoriaData();
        unset($data['detalles']['clave_presupuestal']);
        $data['detalles']['diagonal'] = 'DIA-SUPPORTED-CODE';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame($budgetKey, $convocatoria->detalles_especificos['clave_presupuestal']);
        $this->assertSame(['E3617'], $convocatoria->detalles_especificos['plazas_seleccionadas']);
        Queue::assertPushed(GenerateConvocatoriaPdf::class);
    }

    public function test_closed_convocatoria_keeps_catalog_fields_editable_after_lookup(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-901',
            'categoria' => 'Nivel de catálogo',
            'descripcion_plaza' => 'Descripción de catálogo',
            'grupo_puesto' => 'Grupo de catálogo',
            'horas_plaza' => '40',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-901',
            'sueldo_mensual' => '28500.75',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['tipo_personal'] = 'No docente';
        $data['tipo_concurso'] = 'Cerrada';
        $data['detalles'] = [
            'clave_presupuestal' => 'ND-901',
            'descripcion_plaza' => 'Descripción editada',
            'grupo_puesto' => 'Grupo editado',
            'categoria_vacante' => 'Nivel editado',
            'salario' => '14000.00',
            'horas' => '32',
        ];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('Descripción editada', $convocatoria->detalles_especificos['descripcion_plaza']);
        $this->assertSame('Grupo editado', $convocatoria->detalles_especificos['grupo_puesto']);
        $this->assertSame('Nivel editado', $convocatoria->detalles_especificos['categoria_vacante']);
        $this->assertSame('32', $convocatoria->detalles_especificos['horas']);
        $this->assertSame('2027-01-29', $convocatoria->detalles_especificos['fecha_fin_vigencia']);
        $this->assertSame('2027-01-29', $convocatoria->detalles_especificos['fecha_limite_dictamenes']);
        $this->assertSame('14000.00', $convocatoria->salario);
    }

    public function test_non_teaching_creation_accepts_catalog_generales_and_optional_alternatives(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $selections = [
            'none' => [],
            'one' => ['1'],
            'both' => ['1', '2'],
        ];

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            foreach ($selections as $selectionName => $selectedAlternatives) {
                $budgetKey = 'ND-'.mb_strtoupper($tipoConcurso).'-'.mb_strtoupper($selectionName);
                $diagonal = 'DIA-'.mb_strtoupper($tipoConcurso).'-'.mb_strtoupper($selectionName);
                CatalogoPlaza::query()->create([
                    'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                    'clave_presupuestal' => $budgetKey,
                    'diagonal' => $diagonal,
                    'categoria' => 'Técnico administrativo',
                    'descripcion_plaza' => 'Puesto administrativo de prueba',
                    'grupo_puesto' => 'Grupo administrativo',
                    'horas_plaza' => '40',
                    'dias_trabajo' => 'Lunes a viernes',
                    'horario_labores' => '08:00 a 16:00',
                    'adscripcion' => 'Instituto',
                    'escolaridad_minima' => 'Licenciatura',
                    'competencias' => 'Organización',
                    'requisitos_ingreso' => 'Experiencia comprobable',
                    'generales' => 'Experiencia y requisitos generales del puesto',
                    'alternativa_i' => 'Entregar una propuesta',
                    'alternativa_ii' => 'Presentar una evaluación',
                    'tipo_alternativa' => '1,2',
                ]);
                CatalogoSalario::query()->create([
                    'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                    'clave_presupuestal' => $budgetKey,
                    'sueldo_mensual' => '18000.00',
                ]);

                $data = $this->convocatoriaData();
                $data['tipo_personal'] = 'No docente';
                $data['tipo_concurso'] = $tipoConcurso;
                $data['detalles'] = [
                    'diagonal' => $diagonal,
                    'instituto' => 'Matamoros editable',
                    'alternativas_seleccionadas' => $selectedAlternatives,
                    'alternativa1' => 'Propuesta editable',
                    'alternativa2' => 'Evaluación editable',
                ];
                $response = $this->actingAs($administrator)
                    ->post(route('admin.convocatorias.store'), [
                        ...$data,
                        'alternativas_seleccionadas_present' => '1',
                    ]);

                $response->assertRedirect(route('admin.convocatorias.index'));

                $details = Convocatoria::query()->latest('id')->firstOrFail()->detalles_especificos;
                $this->assertSame($selectedAlternatives, $details['alternativas_seleccionadas']);
                $this->assertSame('Matamoros editable', $details['instituto']);
                $this->assertSame('Experiencia y requisitos generales del puesto', $details['generales']);
                $this->assertSame(
                    in_array('1', $selectedAlternatives, true) ? 'Propuesta editable' : '',
                    $details['alternativa1'],
                );
                $this->assertSame(
                    in_array('2', $selectedAlternatives, true) ? 'Evaluación editable' : '',
                    $details['alternativa2'],
                );
            }
        }

        $this->assertDatabaseCount('convocatorias', 6);
    }

    public function test_non_teaching_zero_catalog_alternatives_can_be_entered_manually(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $budgetKey = 'ND-ZERO-'.mb_strtoupper($tipoConcurso);
            $diagonal = 'DIA-ZERO-'.mb_strtoupper($tipoConcurso);
            CatalogoPlaza::query()->create([
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                'clave_presupuestal' => $budgetKey,
                'diagonal' => $diagonal,
                'categoria' => 'Técnico administrativo',
                'descripcion_plaza' => 'Puesto administrativo sin alternativas de catálogo',
                'grupo_puesto' => 'Grupo administrativo',
                'horas_plaza' => '40',
                'dias_trabajo' => 'Lunes a viernes',
                'horario_labores' => '08:00 a 16:00',
                'adscripcion' => 'Instituto',
                'escolaridad_minima' => 'Licenciatura',
                'competencias' => 'Organización',
                'requisitos_ingreso' => 'Experiencia comprobable',
                'alternativa_i' => null,
                'alternativa_ii' => null,
                'tipo_alternativa' => '0',
            ]);
            CatalogoSalario::query()->create([
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                'clave_presupuestal' => $budgetKey,
                'diagonal' => $diagonal,
                'sueldo_mensual' => '18000.00',
                'despensa_mensual' => '1250.00',
            ]);

            $data = $this->convocatoriaData();
            $data['tipo_personal'] = 'No docente';
            $data['tipo_concurso'] = $tipoConcurso;
            $salaryOverride = $tipoConcurso === 'Cerrada';
            $data['detalles'] = [
                'diagonal' => $diagonal,
                'salario' => $salaryOverride ? '20500.00' : '',
                'despensa_mensual' => $salaryOverride ? '875.00' : '',
                'alternativas_seleccionadas' => ['1', '2'],
                'alternativa1' => 'Alternativa uno capturada manualmente',
                'alternativa2' => 'Alternativa dos capturada manualmente',
            ];

            $this->actingAs($administrator)
                ->post(route('admin.convocatorias.store'), [
                    ...$data,
                    'alternativas_seleccionadas_present' => '1',
                ])
                ->assertRedirect(route('admin.convocatorias.index'));

            $details = Convocatoria::query()->latest('id')->firstOrFail()->detalles_especificos;
            $this->assertSame(['1', '2'], $details['alternativas_seleccionadas']);
            $this->assertSame('Alternativa uno capturada manualmente', $details['alternativa1']);
            $this->assertSame('Alternativa dos capturada manualmente', $details['alternativa2']);
            $this->assertSame($salaryOverride ? '20500.00' : '18000.00', $details['salario']);
            $this->assertSame($salaryOverride ? '875.00' : '1250.00', $details['despensa_mensual']);
        }

        $this->assertDatabaseCount('convocatorias', 2);
    }

    public function test_non_teaching_creation_stores_the_editable_contest_schedule_for_both_types(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $budgetKey = 'ND-SCHEDULE-'.mb_strtoupper($tipoConcurso);
            $diagonal = 'DIA-SCHEDULE-'.mb_strtoupper($tipoConcurso);
            CatalogoPlaza::query()->create([
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                'clave_presupuestal' => $budgetKey,
                'diagonal' => $diagonal,
                'categoria' => 'Técnico administrativo',
                'descripcion_plaza' => 'Puesto administrativo de prueba',
                'grupo_puesto' => 'Grupo administrativo',
                'horas_plaza' => '40',
                'dias_trabajo' => 'Lunes a viernes',
                'horario_labores' => '08:00 a 16:00',
                'adscripcion' => 'Instituto',
                'escolaridad_minima' => 'Licenciatura',
                'competencias' => 'Organización',
                'requisitos_ingreso' => 'Experiencia comprobable',
                'tipo_alternativa' => '0',
            ]);
            CatalogoSalario::query()->create([
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                'clave_presupuestal' => $budgetKey,
                'diagonal' => $diagonal,
                'sueldo_mensual' => '18000.00',
                'despensa_mensual' => '1250.00',
            ]);

            $data = $this->convocatoriaData();
            $data['tipo_personal'] = 'No docente';
            $data['tipo_concurso'] = $tipoConcurso;
            $data['fecha_fin'] = '2026-12-15';
            $data['detalles'] = [
                'diagonal' => $diagonal,
                'alternativas_seleccionadas' => [],
                'dia_desierto' => '2026-12-18',
                'hora_inicio_in' => '14:30',
                'fecha_dictamen_def' => '2027-02-05',
            ];

            $this->actingAs($administrator)
                ->post(route('admin.convocatorias.store'), [
                    ...$data,
                    'alternativas_seleccionadas_present' => '1',
                ])
                ->assertRedirect(route('admin.convocatorias.index'));

            $details = Convocatoria::query()->latest('id')->firstOrFail()->detalles_especificos;
            $this->assertSame('2026-12-18', $details['dia_desierto']);
            $this->assertSame('2026-12-16', $details['fecha_inicio_dit']);
            $this->assertSame('2027-01-15', $details['fecha_fin_dit']);
            $this->assertSame('2027-01-16', $details['fecha_resultados_pre']);
            $this->assertSame('2027-01-16', $details['fecha_inconformidad']);
            $this->assertSame('12:00', $details['hora_inicio_m']);
            $this->assertSame('13:00', $details['hora_fin_m']);
            $this->assertSame('17:00', $details['hora_inicio_v']);
            $this->assertSame('19:00', $details['hora_fin_v']);
            $this->assertSame('14:30', $details['hora_inicio_in']);
            $this->assertSame('13:00', $details['hora_fin_in']);
            $this->assertSame('2027-02-05', $details['fecha_dictamen_def']);
            $this->assertSame('1250.00', $details['despensa_mensual']);
        }

        $this->assertDatabaseCount('convocatorias', 2);
    }

    public function test_non_teaching_diagonal_with_employee_data_can_be_selected(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (['Abierta', 'Cerrada'] as $tipoConcurso) {
            $budgetKey = 'ND-OCCUPIED-'.mb_strtoupper($tipoConcurso);
            $diagonal = 'DIA-OCCUPIED-'.mb_strtoupper($tipoConcurso);
            CatalogoPlaza::query()->create([
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                'clave_presupuestal' => $budgetKey,
                'diagonal' => $diagonal,
                'nombre' => 'María López Ruiz',
                'rfc' => 'ABC001231XYZ',
                'curp' => 'ABCD001231MDFXXX01',
                'categoria' => 'Técnico administrativo',
                'descripcion_plaza' => 'Puesto administrativo ocupado',
                'grupo_puesto' => 'Grupo administrativo',
                'horas_plaza' => '40',
                'dias_trabajo' => 'Lunes a viernes',
                'horario_labores' => '08:00 a 16:00',
                'adscripcion' => 'Instituto',
                'escolaridad_minima' => 'Licenciatura',
                'competencias' => 'Organización',
                'requisitos_ingreso' => 'Experiencia comprobable',
                'alternativa_i' => null,
                'alternativa_ii' => null,
                'tipo_alternativa' => '0',
            ]);
            CatalogoSalario::query()->create([
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
                'clave_presupuestal' => $budgetKey,
                'sueldo_mensual' => '18000.00',
            ]);

            $data = $this->convocatoriaData();
            $data['tipo_personal'] = 'No docente';
            $data['tipo_concurso'] = $tipoConcurso;
            $data['detalles'] = [
                'diagonal' => $diagonal,
                'alternativas_seleccionadas' => [],
            ];

            $this->actingAs($administrator)
                ->post(route('admin.convocatorias.store'), [
                    ...$data,
                    'alternativas_seleccionadas_present' => '1',
                ])
                ->assertRedirect(route('admin.convocatorias.index'));

            $details = Convocatoria::query()->latest('id')->firstOrFail()->detalles_especificos;
            $this->assertSame($budgetKey, $details['clave_presupuestal']);
            $this->assertSame($diagonal, $details['diagonal']);
            $this->assertArrayNotHasKey('nombre', $details);
            $this->assertArrayNotHasKey('rfc', $details);
            $this->assertArrayNotHasKey('curp', $details);
        }

        $this->assertDatabaseCount('convocatorias', 2);
    }

    public function test_closed_docente_convocatoria_uses_catalog_category_and_all_default_processes(): void
    {
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'DOC-E3817-001',
            'ur' => 'ITM',
            'categoria' => 'Profesor Titular',
            'descripcion_plaza' => 'Profesor de tiempo completo',
            'horas_plaza' => '40',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['tipo_concurso'] = 'Cerrada';
        $data['detalles'] = [
            'clave_presupuestal' => 'DOC-E3817-001',
            'ur' => 'ITM-EDITADA',
            'jornada' => '07.5',
            'descripcion_plaza' => 'Profesor de tiempo completo',
            'salario' => '22000.00',
            'horas' => '40',
        ];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame('Profesor Titular', $convocatoria->categoria_nivel);
        $this->assertSame('Profesor Titular', $convocatoria->detalles_especificos['categoria_aspirada']);
        $this->assertSame('ITM-EDITADA', $convocatoria->detalles_especificos['ur']);
        $this->assertSame('07.5', $convocatoria->detalles_especificos['jornada']);
        $this->assertSame(
            array_keys(Convocatoria::CLOSED_PROCESS_TYPES),
            $convocatoria->availableClosedProcesses(),
        );
        $this->assertArrayNotHasKey('categoria_actual', $convocatoria->detalles_especificos);
    }

    public function test_creating_convocatoria_rejects_a_budget_key_outside_the_current_catalog(): void
    {
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'PR-100',
            'descripcion_plaza' => 'Profesor de matemáticas',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['detalles']['clave_presupuestal'] = 'E3817';

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors([
                'detalles.clave_presupuestal' => 'Selecciona una clave presupuestal existente en el catálogo vigente.',
            ]);

        $this->assertDatabaseCount('convocatorias', 0);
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

    public function test_docente_convocatoria_requires_a_budget_key(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        unset($data['detalles']['clave_presupuestal']);

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors('detalles.clave_presupuestal');

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_docente_convocatoria_rejects_a_budget_key_without_a_known_position_code(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['detalles']['clave_presupuestal'] = 'E9999';

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertSessionHasErrors([
                'detalles.clave_presupuestal' => 'La clave presupuestal debe identificar una plaza docente válida del catálogo.',
            ]);

        $this->assertDatabaseCount('convocatorias', 0);
    }

    public function test_docente_position_selection_is_derived_from_the_budget_key(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['detalles']['plazas_seleccionadas'] = ['E3817'];

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), $data)
            ->assertRedirect(route('admin.convocatorias.index'));

        $convocatoria = Convocatoria::query()->firstOrFail();
        $this->assertSame(['E3617'], $convocatoria->detalles_especificos['plazas_seleccionadas']);
    }

    public function test_non_docente_convocatoria_rejects_docente_plazas(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $data = $this->convocatoriaData();
        $data['tipo_personal'] = 'No docente';
        $data['detalles'] = [
            'grupo_puesto' => 'Técnico especializado',
            'categoria_nivel' => 'Nivel 5',
            'clave_presupuestal' => 'ND-001',
            'descripcion_plaza' => 'Técnico especializado en sistemas',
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
            'estatus' => Postulacion::STATUS_ADMIN_APPROVED,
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
        Storage::fake('onedrive_sync');
        $applicant = User::factory()->create(['tipo_usuario' => 'aspirante_docente']);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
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
                'perfil' => [
                    'nombre_completo' => 'Ana López Ruiz',
                    'clave_presupuestal' => 'DOC-001',
                    'diagonal' => 'DIA-001',
                    'email' => $applicant->email,
                    'antiguedad' => '5 años',
                ],
                'documentos' => $this->uploadedDocuments($documentKeys),
            ])
            ->assertRedirect();

        $postulacion = Postulacion::query()->with('documentos')->firstOrFail();
        $this->actingAs($admin)
            ->patch(route('admin.postulaciones.approve-administratively', $postulacion))
            ->assertRedirect(route('admin.postulaciones.index'));
        $postulacion->refresh();
        $this->assertDatabaseHas('postulaciones', [
            'id' => $postulacion->id,
            'estatus' => Postulacion::STATUS_ADMIN_APPROVED,
            'user_id' => $applicant->id,
        ]);
        $this->assertCount(count($documentKeys), $postulacion->documentos);
        $version = $postulacion->versiones()->firstOrFail();
        $this->assertSame(1, $version->numero_version);
        $this->assertCount(count($documentKeys), $version->documentos);

        foreach ($postulacion->documentos as $documento) {
            $this->assertSame('onedrive_sync', $documento->storage_disk);
            Storage::disk('onedrive_sync')->assertExists($documento->path);
            $this->assertStringContainsString('/Versiones/v001/', $documento->path);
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
            ->assertSee('Notificaciones, 2 nuevas')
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
        Storage::fake('onedrive_sync');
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
                'perfil' => [
                    'nombre_completo' => 'Ana López Ruiz',
                    'clave_presupuestal' => 'ND-001',
                    'diagonal' => 'DIA-ND-001',
                    'email' => $applicant->email,
                    'antiguedad' => '2 años',
                ],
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
            $this->assertSame('onedrive_sync', $documento->storage_disk);
            Storage::disk('onedrive_sync')->assertExists($documento->path);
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
        Storage::fake('onedrive_sync');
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
        Storage::fake('onedrive_sync');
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
                'perfil' => [
                    'nombre_completo' => 'Ana López Ruiz',
                    'clave_presupuestal' => 'DOC-002',
                    'diagonal' => 'DIA-002',
                    'email' => $applicant->email,
                    'antiguedad' => '4 años',
                ],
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

    public function test_applicant_cannot_submit_without_identification_profile_data(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();
        $documentKeys = array_keys($convocatoria->applicantDocumentRequirements());

        $this->actingAs($applicant)
            ->post(route('postulaciones.store', $convocatoria), [
                'documentos' => $this->uploadedDocuments($documentKeys),
            ])
            ->assertSessionHasErrors([
                'perfil.nombre_completo',
                'perfil.clave_presupuestal',
                'perfil.diagonal',
                'perfil.email',
                'perfil.antiguedad',
            ]);

        $this->assertDatabaseCount('postulaciones', 0);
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
                'perfil' => [
                    'nombre_completo' => 'Ana López Ruiz',
                    'clave_presupuestal' => 'DOC-003',
                    'diagonal' => 'DIA-003',
                    'email' => $applicant->email,
                    'antiguedad' => '1 año',
                ],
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
            ->post(route('postulaciones.store', $convocatoria), [
                'perfil' => [
                    'nombre_completo' => 'Ana López Ruiz',
                    'clave_presupuestal' => 'DOC-004',
                    'diagonal' => 'DIA-004',
                    'email' => $applicant->email,
                    'antiguedad' => '6 años',
                ],
                'documentos' => $documents,
            ])
            ->assertSessionHasErrors('documentos.cv_documentado');

        $this->assertDatabaseCount('postulaciones', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_can_delete_active_convocatoria_without_postulaciones(): void
    {
        Storage::fake('onedrive_sync');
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
        Storage::fake('onedrive_sync');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicant = User::factory()->create();
        $convocatoria = $this->createConvocatoria(['estatus' => 'Cerrada']);
        $persistedPdfPath = 'convocatorias/'.$convocatoria->id.'/convocatoria.pdf';
        Storage::disk('onedrive_sync')->put($persistedPdfPath, "%PDF-1.4\nConvocatoria\n%%EOF");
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
        Storage::disk('onedrive_sync')->assertMissing($persistedPdfPath);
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
        Storage::fake('onedrive_sync');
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
        $this->travelTo(
            $convocatoria->fecha_fin->copy()->addWeekdays(15)->setTime(12, 0),
        );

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
        $this->assertSame(
            Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC,
            $approvedPostulacion->documento_resultado_storage_disk,
        );
        Storage::disk('onedrive_sync')->assertExists($approvedPostulacion->documento_resultado_path);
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
        Storage::fake('onedrive_sync');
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
            $this->assertSame('onedrive_sync', $postulacion->documento_resultado_storage_disk);
            Storage::disk('onedrive_sync')->assertExists($postulacion->documento_resultado_path);
            $this->assertStringContainsString(
                $pdfContent,
                Storage::disk('onedrive_sync')->get($postulacion->documento_resultado_path),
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
        Storage::fake('onedrive_sync');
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
            Storage::disk('onedrive_sync')->allFiles('dictamenes'),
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
        $this->assertSame(
            Postulacion::DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC,
            $postulacion->documento_resultado_definitivo_storage_disk,
        );
        Storage::disk('onedrive_sync')->assertExists($postulacion->documento_resultado_definitivo_path);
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
     * @param  array<string, mixed>  $details
     */
    private function createConvocatoriaThroughAdmin(
        User $admin,
        string $tipoConcurso,
        string $tipoPersonal,
        string $fechaPublicacion,
        array $details,
    ): Convocatoria {
        $this->actingAs($admin)
            ->post(route('admin.convocatorias.store'), [
                'tipo_concurso' => $tipoConcurso,
                'tipo_personal' => $tipoPersonal,
                'lugar' => 'Instituto Tecnológico de Matamoros',
                'fecha_publicacion' => $fechaPublicacion,
                'detalles' => $details,
            ])
            ->assertRedirect(route('admin.convocatorias.index'));

        return Convocatoria::query()->latest('id')->firstOrFail();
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
            'lugar' => 'Instituto Tecnológico de Matamoros',
            'fecha_publicacion' => today()->toDateString(),
            'fecha_inicio' => today()->toDateString(),
            'fecha_fin' => today()->addWeekdays(10)->toDateString(),
            'estatus' => 'Activa',
            'requisitos_especificos' => 'Título profesional.',
            'detalles' => [
                'clave_presupuestal' => '14 OX E3617 00.0 XXXXXX',
                'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
                'categoria_nivel' => 'Profesor Asociado',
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
                    'clave_presupuestal' => '14 OX E3617 00.0 XXXXXX',
                    'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
                    'categoria_nivel' => 'Profesor Asociado',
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
                    'pruebas_evaluacion' => ['Interrogatorio sobre la materia'],
                    'documentacion_obligatoria' => 'Título y cédula profesional.',
                ],
            ],
            'docente cerrada' => [
                'Docente',
                'Cerrada',
                [
                    'procesos_cerrados' => ['promocion', 'compactacion'],
                    'categoria_actual' => 'Profesor Asociado',
                    'categoria_aspirada' => 'Profesor Titular',
                    'clave_presupuestal' => 'E3815',
                    'descripcion_plaza' => 'Profesor Titular de tiempo completo',
                    'salario' => '22000.00',
                    'horas' => '40',
                    'fecha_fin_vigencia' => today()->addDays(60)->toDateString(),
                    'fecha_limite_dictamenes' => today()->addDays(60)->toDateString(),
                ],
            ],
            'no docente abierta' => [
                'No docente',
                'Abierta',
                [
                    'grupo_puesto' => 'Técnico especializado',
                    'categoria_nivel' => 'Nivel 5',
                    'clave_presupuestal' => 'ND-001',
                    'descripcion_plaza' => 'Técnico especializado en sistemas',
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
                    'clave_presupuestal' => 'ND-002',
                    'descripcion_plaza' => 'Puesto administrativo',
                    'salario' => '12000.00',
                    'horas' => '40',
                    'fecha_fin_vigencia' => today()->addDays(60)->toDateString(),
                    'fecha_limite_dictamenes' => today()->addDays(60)->toDateString(),
                    'factor_aptitud' => 'Evaluación de aptitud.',
                    'factor_conocimientos' => 'Examen de conocimientos.',
                    'factor_disciplina' => 'Historial disciplinario.',
                    'factor_puntualidad' => 'Registro de puntualidad.',
                ],
            ],
        ];
    }

    private function createTeachingCatalogPlaza(string $budgetKey, string $diagonal): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $budgetKey,
            'diagonal' => $diagonal,
            'categoria' => 'Profesor Asociado',
            'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
            'horas_plaza' => '20',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ciencias Exactas e Ingenierías',
            'disciplina_area_conocimiento' => 'Matemáticas',
            'asignaturas' => ['Álgebra'],
            'adscripcion' => 'Departamento de Ciencias Básicas',
            'perfil_academico_requerido' => 'Maestría en Matemáticas.',
            'requisitos_reglamentarios' => 'Cumplir la normativa institucional vigente.',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => $budgetKey,
            'sueldo_mensual' => '18000.00',
        ]);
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
