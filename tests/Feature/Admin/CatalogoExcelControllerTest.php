<?php

namespace Tests\Feature\Admin;

use App\Models\CatalogoExcel;
use App\Models\CatalogoPlaza;
use App\Models\CatalogoSalario;
use App\Models\Convocatoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CatalogoExcelControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_shows_an_independent_import_form_and_pending_pdf_guide(): void
    {
        Storage::fake('local');

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.catalogos-excel.index'));

        $response->assertOk()
            ->assertSee('Subir o actualizar catálogos')
            ->assertSee('Plazas y su información')
            ->assertSee('Plazas y su sueldo')
            ->assertSee('Plazas y su información no docente')
            ->assertSee('Plazas no docentes y su sueldo')
            ->assertSee('name="archivo_plazas"', false)
            ->assertSee('name="archivo_salarios"', false)
            ->assertSee('name="archivo_plazas_no_docentes"', false)
            ->assertSee('name="archivo_salarios_no_docentes"', false)
            ->assertSee('Historial de archivos importados')
            ->assertSee('download="plazas_docentes_detalle-v3.xlsx"', false)
            ->assertSee('download="plazas_sueldos_mensuales.xlsx"', false)
            ->assertSee('<details data-catalog-history', false)
            ->assertDontSee('<details data-catalog-history open', false)
            ->assertSee('Guía PDF pendiente de carga')
            ->assertDontSee('data-catalog-dialog');
    }

    public function test_catalog_history_is_collapsible_and_paginates_five_versions(): void
    {
        Storage::fake('local');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (range(1, 6) as $version) {
            $catalog = $this->createStoredCatalog(
                CatalogoExcel::TYPE_POSITIONS,
                "plazas-version-{$version}.xlsx",
            );
            $catalog->forceFill([
                'es_actual' => false,
                'created_at' => now()->addSeconds($version),
            ])->save();
        }

        $this->actingAs($administrator)
            ->withSession(['status' => null])
            ->get(route('admin.catalogos-excel.index'))
            ->assertOk()
            ->assertSee('plazas-version-6.xlsx')
            ->assertSee('plazas-version-2.xlsx')
            ->assertDontSee('plazas-version-1.xlsx')
            ->assertDontSee('<details data-catalog-history open', false);

        $pageTwo = $this->get(route('admin.catalogos-excel.index', ['page' => 2]));
        $pageTwo->assertOk()
            ->assertSee('plazas-version-1.xlsx')
            ->assertDontSee('plazas-version-2.xlsx');
    }

    public function test_administrator_imports_both_shared_catalogs_and_saves_their_rows(): void
    {
        Storage::fake('local');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($administrator)
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $this->plazaRows()),
                'archivo_salarios' => $this->excelFile('salarios.xlsx', $this->salaryRows()),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'));
        $this->assertDatabaseHas('catalogo_plazas', [
            'clave_presupuestal' => 'PR-001',
            'descripcion_plaza' => 'Profesor de matemáticas',
            'horas_plaza' => '20',
            'area_conocimiento' => 'Ciencias exactas',
            'periodo_contratacion' => '6 meses',
        ]);
        $this->assertDatabaseHas('catalogo_salarios', [
            'clave_presupuestal' => 'PR-001',
            'sueldo_mensual' => '24500.50',
        ]);
        $this->assertDatabaseHas('catalogo_excels', [
            'tipo' => CatalogoExcel::TYPE_POSITIONS,
            'nombre_archivo' => 'plazas.xlsx',
            'registros_importados' => 1,
            'es_actual' => true,
        ]);
        $this->assertDatabaseHas('catalogo_excels', [
            'tipo' => CatalogoExcel::TYPE_SALARIES,
            'nombre_archivo' => 'salarios.xlsx',
            'registros_importados' => 1,
            'es_actual' => true,
        ]);
        $this->assertDatabaseCount('catalogo_excels', 2);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_human_resources_can_replace_a_catalog_without_deleting_its_history(): void
    {
        Storage::fake('local');
        $previousVersion = $this->createStoredCatalog(CatalogoExcel::TYPE_POSITIONS, 'plazas-anteriores.xlsx');
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'OLD-001',
            'descripcion_plaza' => 'Plaza anterior',
        ]);
        $humanResources = User::factory()->create(['role' => User::ROLE_HR]);

        $response = $this->actingAs($humanResources)
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile(
                    'plazas-actualizadas.xlsx',
                    $this->plazaRows('PR-002', 'Profesor de física'),
                ),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'));
        $this->assertDatabaseHas('catalogo_plazas', [
            'clave_presupuestal' => 'PR-002',
            'descripcion_plaza' => 'Profesor de física',
        ]);
        $this->assertDatabaseMissing('catalogo_plazas', ['clave_presupuestal' => 'OLD-001']);
        $this->assertDatabaseHas('catalogo_excels', [
            'id' => $previousVersion->id,
            'es_actual' => false,
        ]);
        $this->assertDatabaseHas('catalogo_excels', [
            'tipo' => CatalogoExcel::TYPE_POSITIONS,
            'nombre_archivo' => 'plazas-actualizadas.xlsx',
            'es_actual' => true,
        ]);
        $this->assertDatabaseCount('catalogo_excels', 2);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_imports_non_teaching_details_and_salaries_without_replacing_teaching_rows(): void
    {
        Storage::fake('local');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-docentes.xlsx', $this->plazaRows('SHARED-001')),
                'archivo_salarios' => $this->excelFile('salarios-docentes.xlsx', $this->salaryRows('SHARED-001', '24500.50')),
                'archivo_plazas_no_docentes' => $this->excelFile('plazas-no-docentes.xlsx', $this->nonTeachingPlazaRows('SHARED-001')),
                'archivo_salarios_no_docentes' => $this->excelFile('salarios-no-docentes.xlsx', $this->salaryRows('SHARED-001', '18000.00')),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $this->assertDatabaseHas('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'descripcion_plaza' => 'Profesor de matemáticas',
        ]);
        $this->assertDatabaseHas('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'grupo_puesto' => 'Grupo técnico',
            'escolaridad_minima' => 'Licenciatura',
            'competencias' => 'Atención y soporte',
            'requisitos_ingreso' => 'Acreditar experiencia',
        ]);
        $this->assertDatabaseHas('catalogo_salarios', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'sueldo_mensual' => '24500.50',
        ]);
        $this->assertDatabaseHas('catalogo_salarios', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'sueldo_mensual' => '18000.00',
        ]);
        $this->assertDatabaseCount('catalogo_excels', 4);
    }

    public function test_imported_assignments_beyond_three_are_kept_without_breaking_convocatoria_limits(): void
    {
        Storage::fake('local');
        $rows = $this->plazaRows();
        $rows[1][8] = 'Álgebra, Cálculo, Física, Química';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $plaza = CatalogoPlaza::query()->where('clave_presupuestal', 'PR-001')->firstOrFail();
        $this->assertSame(
            ['Álgebra', 'Cálculo', 'Física; Química'],
            $plaza->asignaturas,
        );
    }

    public function test_comma_separated_assignments_in_one_cell_fill_three_catalog_fields(): void
    {
        Storage::fake('local');
        $rows = $this->plazaRows();
        $rows[1][8] = 'Álgebra, Cálculo, Física';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $plaza = CatalogoPlaza::query()->where('clave_presupuestal', 'PR-001')->firstOrFail();
        $this->assertSame(['Álgebra', 'Cálculo', 'Física'], $plaza->asignaturas);
    }

    public function test_invalid_salary_file_does_not_replace_any_catalog_data(): void
    {
        Storage::fake('local');
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'OLD-001',
            'descripcion_plaza' => 'Plaza anterior',
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $invalidSalaryRows = [
            ['CLAVE PRESUPUESTAL', 'SUELDO MENSUAL'],
            ['PR-003', 'no es un importe'],
        ];

        $response = $this->actingAs($administrator)
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile(
                    'plazas-nuevas.xlsx',
                    $this->plazaRows('PR-003', 'Plaza nueva'),
                ),
                'archivo_salarios' => $this->excelFile('salarios-invalidos.xlsx', $invalidSalaryRows),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_salarios');
        $this->assertDatabaseHas('catalogo_plazas', [
            'clave_presupuestal' => 'OLD-001',
            'descripcion_plaza' => 'Plaza anterior',
        ]);
        $this->assertDatabaseMissing('catalogo_plazas', ['clave_presupuestal' => 'PR-003']);
        $this->assertDatabaseCount('catalogo_excels', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_excel_missing_required_headers_is_rejected_before_import(): void
    {
        Storage::fake('local');
        $invalidRows = [
            ['CATEGORIA', 'CLAVE PRESUPUESTAL'],
            ['Profesor Asociado', 'PR-001'],
        ];

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-incompletas.xlsx', $invalidRows),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');
        $this->assertDatabaseCount('catalogo_plazas', 0);
        $this->assertDatabaseCount('catalogo_excels', 0);
    }

    public function test_duplicate_budget_keys_are_rejected_before_import(): void
    {
        Storage::fake('local');
        $rows = $this->plazaRows();
        $rows[] = $rows[1];

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-duplicadas.xlsx', $rows),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');
        $this->assertDatabaseCount('catalogo_plazas', 0);
        $this->assertDatabaseCount('catalogo_excels', 0);
    }

    public function test_administrator_can_download_a_private_historical_catalog_file(): void
    {
        Storage::fake('local');
        $catalog = $this->createStoredCatalog(CatalogoExcel::TYPE_SALARIES, 'salarios.xlsx');

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.catalogos-excel.download', $catalog));

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('cache-control', 'no-store, private');
        $this->assertStringContainsString('catalogo-salarios-', (string) $response->headers->get('content-disposition'));
    }

    public function test_administrator_can_download_xlsx_and_pdf_exports_of_a_historical_catalog(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        Storage::fake('local');
        $catalog = $this->createStoredWorkbookCatalog(CatalogoExcel::TYPE_POSITIONS, 'plazas.xlsx');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->get(route('admin.catalogos-excel.xlsx', $catalog))
            ->assertOk()
            ->assertDownload('catalogo-plazas-2026-11.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('x-content-type-options', 'nosniff');

        $pdf = $this->get(route('admin.catalogos-excel.pdf', $catalog));
        $pdf->assertOk()
            ->assertDownload('catalogo-plazas-2026-11.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('%PDF', $pdf->getContent());
    }

    public function test_import_guide_downloads_as_a_private_pdf_when_available(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('guias/catalogos-excel.pdf', "%PDF-1.4\nGuía de importación");

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.catalogos-excel.guide'));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('cache-control', 'no-store, private');
        $this->assertStringContainsString('guia-carga-catalogos-excel.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_catalog_lookup_returns_canonical_plaza_and_salary_values(): void
    {
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'PR-001',
            'categoria' => 'Profesor Asociado',
            'descripcion_plaza' => 'Profesor de matemáticas',
            'horas_plaza' => '20',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ciencias exactas',
            'disciplina_area_conocimiento' => 'Matemáticas',
            'asignaturas' => ['Álgebra', 'Cálculo'],
            'periodo_contratacion' => '10 meses',
        ]);
        CatalogoSalario::query()->create([
            'clave_presupuestal' => 'PR-001',
            'sueldo_mensual' => '24500.50',
        ]);

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_HR]))
            ->getJson(route('admin.catalogos-excel.plazas.lookup', 'pr-001'));

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'clave_presupuestal' => 'PR-001',
                    'categoria' => 'Profesor Asociado',
                    'descripcion_plaza' => 'Profesor de matemáticas',
                    'grupo_puesto' => null,
                    'horas' => '20',
                    'jornada_dias' => 'Lunes a viernes',
                    'horario_laboral' => '08:00 a 16:00',
                    'area_conocimiento' => 'Ciencias exactas',
                    'area_materia' => 'Matemáticas',
                    'asignaturas' => ['Álgebra', 'Cálculo'],
                    'adscripcion' => null,
                    'departamento_adscripcion' => null,
                    'perfil_academico' => null,
                    'requisitos_reglamentarios' => null,
                    'periodo_contratacion' => '10 meses',
                    'escolaridad_minima' => null,
                    'competencias' => null,
                    'requisitos_ingreso' => null,
                    'salario' => '24500.50',
                ],
            ]);
    }

    public function test_catalog_lookup_returns_not_found_for_an_unknown_budget_key(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->getJson(route('admin.catalogos-excel.plazas.lookup', 'UNKNOWN'));

        $response->assertNotFound()
            ->assertJsonPath('message', 'No se encontró esa clave presupuestal en el catálogo vigente.');
    }

    public function test_catalog_lookup_uses_the_selected_personnel_catalog(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'grupo_puesto' => 'Grupo administrativo',
            'escolaridad_minima' => 'Preparatoria',
            'competencias' => 'Organización',
            'requisitos_ingreso' => 'Experiencia comprobable',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'sueldo_mensual' => '18000.00',
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->getJson(route('admin.catalogos-excel.plazas.lookup', [
                'clave' => 'shared-001',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ]))
            ->assertOk()
            ->assertJsonPath('data.grupo_puesto', 'Grupo administrativo')
            ->assertJsonPath('data.escolaridad_minima', 'Preparatoria')
            ->assertJsonPath('data.salario', '18000.00');

        $this->getJson(route('admin.catalogos-excel.plazas.lookup', 'shared-001'))
            ->assertNotFound();
    }

    public function test_deleting_a_current_excel_removes_only_its_live_catalog_rows_and_file(): void
    {
        Storage::fake('local');
        $currentFile = $this->createStoredCatalog(CatalogoExcel::TYPE_NON_TEACHING_POSITIONS, 'plazas-nd.xlsx');
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-001',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-001',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.catalogos-excel.destroy', $currentFile))
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHas('status', 'Se eliminó la versión y se retiraron sus datos vigentes del catálogo.');

        $this->assertDatabaseMissing('catalogo_excels', ['id' => $currentFile->id]);
        $this->assertDatabaseMissing('catalogo_plazas', ['clave_presupuestal' => 'ND-001']);
        $this->assertDatabaseHas('catalogo_plazas', ['clave_presupuestal' => 'DOC-001']);
        Storage::disk('local')->assertMissing($currentFile->ruta_archivo);
    }

    public function test_deleting_a_historical_excel_does_not_change_the_current_catalog(): void
    {
        Storage::fake('local');
        $historicalFile = $this->createStoredCatalog(CatalogoExcel::TYPE_POSITIONS, 'plazas-antiguas.xlsx');
        $historicalFile->forceFill(['es_actual' => false])->save();
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-001',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.catalogos-excel.destroy', $historicalFile))
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $this->assertDatabaseMissing('catalogo_excels', ['id' => $historicalFile->id]);
        $this->assertDatabaseHas('catalogo_plazas', ['clave_presupuestal' => 'DOC-001']);
    }

    public function test_plaza_suggestions_exclude_occupied_and_reserved_teaching_positions(): void
    {
        foreach ([
            'PLAZA-E3817-001' => 'Disponible',
            'PLAZA-E3617-001' => 'Ocupada',
            'PLAZA-E3809-001' => 'Reservada',
        ] as $key => $description) {
            CatalogoPlaza::query()->create([
                'clave_presupuestal' => $key,
                'descripcion_plaza' => $description,
            ]);
            CatalogoSalario::query()->create([
                'clave_presupuestal' => $key,
                'sueldo_mensual' => '20000.00',
            ]);
        }

        User::factory()->create([
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3617',
        ]);
        Convocatoria::query()->create([
            'titulo' => 'Plaza reservada',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'categoria_nivel' => 'Nivel 9',
            'plaza_disponible' => '1',
            'jornada_horario' => 'Tiempo completo',
            'fecha_inicio' => today(),
            'fecha_fin' => today()->addDays(10),
            'estatus' => 'Activa',
            'detalles_especificos' => ['plazas_seleccionadas' => ['E3809']],
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->getJson(route('admin.catalogos-excel.plazas.suggestions', ['q' => 'PLAZA']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.clave_presupuestal', 'PLAZA-E3817-001');

        $this->getJson(route('admin.catalogos-excel.plazas.suggestions'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.clave_presupuestal', 'PLAZA-E3817-001');

        $this->getJson(route('admin.catalogos-excel.plazas.suggestions', ['q' => 'O']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.clave_presupuestal', 'PLAZA-E3817-001');

        $this->getJson(route('admin.catalogos-excel.plazas.suggestions', ['q' => 'Ocupada']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_non_teaching_suggestions_are_isolated_and_exclude_non_teaching_accounts(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'PLAZA-E3817-001',
            'descripcion_plaza' => 'Plaza docente',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-001',
            'descripcion_plaza' => 'Plaza disponible',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-002',
            'descripcion_plaza' => 'Plaza asignada',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-003',
            'descripcion_plaza' => 'Plaza reservada',
        ]);
        User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_no_docente',
            'clave_presupuestal' => 'ND-002',
        ]);
        Convocatoria::query()->create([
            'titulo' => 'Convocatoria cerrada no docente',
            'tipo_concurso' => 'Cerrada',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'categoria_nivel' => 'Nivel 4',
            'plaza_disponible' => '1',
            'jornada_horario' => 'Tiempo completo',
            'salario' => '12000.00',
            'fecha_inicio' => today(),
            'fecha_fin' => today()->addDays(10),
            'estatus' => 'Activa',
            'detalles_especificos' => ['clave_presupuestal' => 'ND-003'],
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->getJson(route('admin.catalogos-excel.plazas.suggestions', [
                'q' => 'ND-',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.clave_presupuestal', 'ND-001');

        $this->getJson(route('admin.catalogos-excel.plazas.suggestions', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.clave_presupuestal', 'ND-001');

        $this->getJson(route('admin.catalogos-excel.plazas.suggestions', [
            'q' => 'Plaza docente',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson(route('admin.catalogos-excel.plazas.suggestions', ['q' => 'ND-']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_periodo_contratacion_is_optional_for_existing_plaza_workbooks(): void
    {
        Storage::fake('local');
        $rows = $this->plazaRows();
        array_pop($rows[0]);
        array_pop($rows[1]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-anteriores.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $this->assertDatabaseHas('catalogo_plazas', [
            'clave_presupuestal' => 'PR-001',
            'periodo_contratacion' => null,
        ]);
    }

    public function test_non_administrative_roles_cannot_access_global_catalogs(): void
    {
        $this->get(route('admin.catalogos-excel.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))
            ->get(route('admin.catalogos-excel.index'))
            ->assertForbidden();
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function excelFile(string $filename, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'catalogo-excel-');

        if ($path === false) {
            throw new \RuntimeException('No fue posible crear el Excel de prueba.');
        }

        try {
            (new Xlsx($spreadsheet))->save($path);
            $contents = file_get_contents($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
            unlink($path);
        }

        if ($contents === false) {
            throw new \RuntimeException('No fue posible leer el Excel de prueba.');
        }

        $file = UploadedFile::fake()->create(
            $filename,
            1,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
        file_put_contents($file->getPathname(), $contents);

        return $file;
    }

    /**
     * @return list<list<string>>
     */
    private function plazaRows(
        string $key = 'PR-001',
        string $description = 'Profesor de matemáticas',
    ): array {
        return [
            [
                'CATEGORIA',
                'CLAVE PRESUPUESTAL',
                'DESCRIPCION DE LA PLAZA',
                'HORAS DE LA PLAZA',
                'DIAS DE TRABAJO',
                'HORARIO DE LABORES',
                'AREA DE CONOCIMIENTO',
                'DISCIPLINA DEL AREA DE CONOCIMIENTO',
                'ASIGNATURAS',
                'ADSCRIPCION',
                'DEPARTAMENTO DE ADSCRIPCION',
                'PERFIL ACADEMICO REQUERIDO',
                'REQUISITOS REGLAMENTARIOS APLICABLES',
                'PERIODO DE CONTRATACION',
            ],
            [
                'Profesor Asociado',
                $key,
                $description,
                '20',
                'Lunes a viernes',
                '08:00 a 16:00',
                'Ciencias exactas',
                'Matemáticas',
                'Álgebra; Cálculo',
                'Instituto',
                'Ciencias Básicas',
                'Maestría en matemáticas',
                'Normativa vigente',
                '6 meses',
            ],
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function salaryRows(string $key = 'PR-001', string $salary = '24500.50'): array
    {
        return [
            ['CLAVE PRESUPUESTAL', 'SUELDO MENSUAL'],
            [$key, $salary],
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function nonTeachingPlazaRows(string $key = 'ND-001'): array
    {
        return [
            [
                'CATEGORIA',
                'CLAVE PRESUPUESTAL',
                'DESCRIPCION DE LA PLAZA',
                'GRUPO DEL PUESTO',
                'HORAS DE LA PLAZA',
                'DIAS DE TRABAJO',
                'HORARIO DE LABORES',
                'ADSCRIPCION',
                'DEPARTAMENTO DE ADSCRIPCION',
                'ESCOLARIDAD MINIMA',
                'COMPETENCIAS',
                'REQUISITOS DE INGRESO',
                'PERIODO DE CONTRATACION',
            ],
            [
                'Técnico',
                $key,
                'Soporte de sistemas',
                'Grupo técnico',
                '40',
                'Lunes a viernes',
                '08:00 a 16:00',
                'Instituto',
                'Departamento de Sistemas',
                'Licenciatura',
                'Atención y soporte',
                'Acreditar experiencia',
                '12 meses',
            ],
        ];
    }

    private function createStoredCatalog(string $type, string $filename): CatalogoExcel
    {
        $path = 'catalogos-excel/'.$type.'/historico.xlsx';
        Storage::disk('local')->put($path, 'contenido de prueba');

        return CatalogoExcel::query()->create([
            'tipo' => $type,
            'publicado_por' => User::factory()->create(['role' => User::ROLE_ADMIN])->id,
            'nombre_archivo' => $filename,
            'ruta_archivo' => $path,
            'registros_importados' => 1,
            'es_actual' => true,
        ]);
    }

    private function createStoredWorkbookCatalog(string $type, string $filename): CatalogoExcel
    {
        $rows = $type === CatalogoExcel::TYPE_POSITIONS
            ? $this->plazaRows()
            : $this->salaryRows();
        $file = $this->excelFile($filename, $rows);
        $path = $file->storeAs('catalogos-excel/'.$type, $filename, 'local');

        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('No fue posible guardar el Excel histórico de prueba.');
        }

        return CatalogoExcel::query()->create([
            'tipo' => $type,
            'publicado_por' => User::factory()->create(['role' => User::ROLE_ADMIN])->id,
            'nombre_archivo' => $filename,
            'ruta_archivo' => $path,
            'registros_importados' => 1,
            'es_actual' => true,
        ]);
    }
}
