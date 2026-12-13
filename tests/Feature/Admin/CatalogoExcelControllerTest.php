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
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CatalogoExcelControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_shows_an_independent_import_form_and_pending_pdf_guide(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.catalogos-excel.index'));

        $response->assertOk()
            ->assertSee('Información complementaria')
            ->assertSee('Información Personal Docente')
            ->assertSee('Plazas y su sueldo')
            ->assertSee('Información Personal No Docente')
            ->assertSee('Plazas no docentes y su sueldo')
            ->assertSee('name="archivo_plazas"', false)
            ->assertSee('name="archivo_salarios"', false)
            ->assertSee('name="archivo_plazas_no_docentes"', false)
            ->assertSee('name="archivo_salarios_no_docentes"', false)
            ->assertSee('data-catalog-card', false)
            ->assertSee('Sin Excel para mostrar')
            ->assertDontSee('fixed inset-0 z-[75]', false)
            ->assertSee('data-office-upload-card', false)
            ->assertSee('Seleccionar archivo Excel')
            ->assertSee('Historial de archivos importados')
            ->assertSee('download="informacion_personal_docente.xlsx"', false)
            ->assertSee('download="informacion_personal_no_docente.xlsx"', false)
            ->assertSee('download="plazas_sueldos_mensuales.xlsx"', false)
            ->assertSee('download="plazas_sueldos_no_docentes_mensuales.xlsx"', false)
            ->assertSee('<details data-catalog-history', false)
            ->assertDontSee('<details data-catalog-history open', false)
            ->assertDontSee('data-catalog-dialog')
            ->assertSee('Descargar plantilla');

        $this->assertSame(4, substr_count((string) $response->getContent(), 'data-catalog-card'));
        $this->assertSame(4, substr_count((string) $response->getContent(), 'data-async-page-update'));
    }

    public function test_teaching_example_workbook_uses_the_requested_24_column_order(): void
    {
        $spreadsheet = IOFactory::load(public_path('ejemplos/informacion_personal_docente.xlsx'));

        try {
            $headers = $spreadsheet->getActiveSheet()
                ->rangeToArray('A1:X1', null, true, true, false)[0];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        $this->assertSame([
            'ID',
            'UR',
            'CLAVE PRESUPUESTAL',
            'DIAGONALES',
            'DESCRIPCION DE LA PLAZA',
            'CATEGORIA',
            'HORAS DE LA PLAZA',
            'ADSCRIPCION',
            'DEPARTAMENTO DE ADSCRIPCION',
            'AREA DE CONOCIMIENTO',
            'DISCIPLINA DEL AREA DE CONOCIMIENTO',
            'ASIGNATURAS',
            'DIAS DE TRABAJO',
            'HORARIO DE LABORES',
            'PERIODO DE CONTRATACION',
            'PERFIL ACADEMICO REQUERIDO',
            'REQUISITOS REGLAMENTARIOS APLICABLES',
            'GENERALES',
            'AlternativaI',
            'alternativaII',
            'TipoAlternativa',
            'NOMBRE',
            'RFC',
            'CURP',
        ], $headers);
    }

    public function test_salary_example_workbooks_use_the_new_column_order(): void
    {
        $examples = [
            'plazas_sueldos_mensuales.xlsx' => [
                'ID',
                'DIAGONAL',
                'CLAVE PRESUPUESTAL',
                'SUELDO MENSUAL',
            ],
            'plazas_sueldos_no_docentes_mensuales.xlsx' => [
                'ID',
                'DIAGONAL',
                'CLAVE PRESUPUESTAL',
                'SUELDO MENSUAL',
                'DESPENSA MENSUAL',
            ],
        ];

        foreach ($examples as $filename => $expectedHeaders) {
            $spreadsheet = IOFactory::load(public_path('ejemplos/'.$filename));

            try {
                $lastColumn = Coordinate::stringFromColumnIndex(
                    count($expectedHeaders),
                );
                $headers = $spreadsheet->getActiveSheet()
                    ->rangeToArray('A1:'.$lastColumn.'1', null, true, true, false)[0];
            } finally {
                $spreadsheet->disconnectWorksheets();
            }

            $this->assertSame($expectedHeaders, $headers, $filename);
        }
    }

    public function test_catalog_history_is_collapsible_and_paginates_five_versions(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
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
        Storage::fake('onedrive_sync');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($administrator)
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $this->plazaRows()),
                'archivo_salarios' => $this->excelFile('salarios.xlsx', $this->salaryRows()),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'));
        $this->assertDatabaseHas('catalogo_plazas', [
            'clave_presupuestal' => 'PR-001',
            'ur' => 'ITM',
            'nombre' => 'Ana López Ruiz',
            'rfc' => 'ABC001231XYZ',
            'curp' => 'ABCD001231HDFXXX01',
            'diagonal' => 'DIA-DOC-PR-001',
            'descripcion_plaza' => 'Profesor de matemáticas',
            'horas_plaza' => '20',
            'area_conocimiento' => 'Ciencias exactas',
            'periodo_contratacion' => '6 meses',
            'generales' => 'Experiencia en docencia relacionada con la plaza',
            'alternativa_i' => 'Presentar programa de estudios',
            'alternativa_ii' => null,
            'tipo_alternativa' => '1',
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

        $catalog = CatalogoExcel::query()
            ->where('tipo', CatalogoExcel::TYPE_POSITIONS)
            ->firstOrFail();
        $this->assertSame('onedrive_sync', $catalog->storage_disk);
        Storage::disk('onedrive_sync')->assertExists($catalog->ruta_archivo);
        $this->actingAs($administrator)
            ->get(route('admin.catalogos-excel.download', $catalog))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_admin_and_human_resources_can_preview_a_catalog_excel(): void
    {
        Storage::fake('onedrive_sync');
        $catalog = $this->createStoredWorkbookCatalog(
            CatalogoExcel::TYPE_SALARIES,
            'salarios-preview.xlsx',
        );

        foreach ([User::ROLE_ADMIN, User::ROLE_HR] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->getJson(route('admin.catalogos-excel.preview', $catalog))
                ->assertOk()
                ->assertJsonPath('archivo.nombre', 'salarios-preview.xlsx')
                ->assertJsonStructure(['hoja', 'filas', 'archivo', 'limitado']);
        }

        $this->actingAs(User::factory()->create(['role' => User::ROLE_REVIEWER]))
            ->getJson(route('admin.catalogos-excel.preview', $catalog))
            ->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))
            ->getJson(route('admin.catalogos-excel.preview', $catalog))
            ->assertForbidden();
    }

    public function test_admin_can_edit_a_catalog_excel_as_a_new_current_version(): void
    {
        Storage::fake('onedrive_sync');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $catalog = $this->createStoredWorkbookCatalog(
            CatalogoExcel::TYPE_SALARIES,
            'salarios-original.xlsx',
        );

        $this->actingAs($administrator)
            ->postJson(route('admin.catalogos-excel.update', $catalog), [
                'celdas' => [[
                    'fila' => 2,
                    'columna' => 4,
                    'valor' => '30000.00',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'El Excel fue editado y guardado como una nueva versión vigente.');

        $this->assertDatabaseHas('catalogo_excels', [
            'id' => $catalog->id,
            'es_actual' => false,
        ]);
        $this->assertDatabaseHas('catalogo_salarios', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'sueldo_mensual' => '30000.00',
        ]);
        $this->assertDatabaseHas('catalogo_excels', [
            'tipo' => CatalogoExcel::TYPE_SALARIES,
            'es_actual' => true,
        ]);
        $this->assertDatabaseCount('catalogo_excels', 2);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'catalogo.excel_edited',
            'actor_id' => $administrator->id,
        ]);
    }

    public function test_human_resources_can_replace_a_catalog_without_deleting_its_history(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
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
        Storage::fake('onedrive_sync');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-docentes.xlsx', $this->plazaRows('SHARED-001')),
                'archivo_salarios' => $this->excelFile('salarios-docentes.xlsx', $this->salaryRows('SHARED-001', '24500.50', 'DIA-DOC-SHARED-001')),
                'archivo_plazas_no_docentes' => $this->excelFile('plazas-no-docentes.xlsx', $this->nonTeachingPlazaRows('SHARED-001')),
                'archivo_salarios_no_docentes' => $this->excelFile('salarios-no-docentes.xlsx', $this->nonTeachingSalaryRows('SHARED-001', '18000.00', 'DIA-ND-SHARED-001')),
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
            'nombre' => 'Ana López Ruiz',
            'ur' => 'ITM-ND',
            'diagonal' => 'DIA-ND-SHARED-001',
            'grupo_puesto' => 'Técnico',
            'perfil_academico_requerido' => 'Licenciatura',
            'requisitos_reglamentarios' => 'Acreditar experiencia',
            'escolaridad_minima' => 'Licenciatura',
            'competencias' => 'Atención y soporte',
            'requisitos_ingreso' => 'Acreditar experiencia',
            'alternativa_i' => null,
            'alternativa_ii' => null,
            'tipo_alternativa' => null,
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

    public function test_non_teaching_import_accepts_zero_one_or_two_alternatives_in_the_shared_format(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->nonTeachingPlazaRows('ND-NONE');
        $columns = array_flip($rows[0]);
        $rows[1][$columns['TipoAlternativa']] = '0';

        $oneAlternative = $this->nonTeachingPlazaRows('ND-ONE')[1];
        $oneAlternative[$columns['ID']] = '2';
        $oneAlternative[$columns['AlternativaI']] = 'Entregar una propuesta administrativa';
        $oneAlternative[$columns['TipoAlternativa']] = '1';

        $twoAlternatives = $this->nonTeachingPlazaRows('ND-TWO')[1];
        $twoAlternatives[$columns['ID']] = '3';
        $twoAlternatives[$columns['AlternativaI']] = 'Entregar una propuesta administrativa';
        $twoAlternatives[$columns['alternativaII']] = 'Presentar una evaluación';
        $twoAlternatives[$columns['TipoAlternativa']] = '1,2';
        $rows[] = $oneAlternative;
        $rows[] = $twoAlternatives;

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas_no_docentes' => $this->excelFile('plazas-no-docentes-alternativas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $this->assertDatabaseHas('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-NONE',
            'alternativa_i' => null,
            'alternativa_ii' => null,
            'tipo_alternativa' => '0',
        ]);
        $this->assertDatabaseHas('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-ONE',
            'alternativa_i' => 'Entregar una propuesta administrativa',
            'alternativa_ii' => null,
            'tipo_alternativa' => '1',
        ]);
        $this->assertDatabaseHas('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-TWO',
            'alternativa_i' => 'Entregar una propuesta administrativa',
            'alternativa_ii' => 'Presentar una evaluación',
            'tipo_alternativa' => '1,2',
        ]);

        $this->getJson(route('admin.catalogos-excel.plazas.diagonal.lookup', [
            'diagonal' => 'DIA-ND-ND-NONE',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
        ]))
            ->assertOk()
            ->assertJsonPath('data.tipo_alternativa', '0')
            ->assertJsonPath('data.alternativa1', null)
            ->assertJsonPath('data.alternativa2', null);
    }

    public function test_import_allows_vacant_positions_without_personal_identity(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $teachingRows = $this->plazaRows('DOC-VACANT-001');
        $teachingColumns = array_flip($teachingRows[0]);
        foreach (['NOMBRE', 'RFC', 'CURP'] as $column) {
            $teachingRows[1][$teachingColumns[$column]] = '';
        }
        $nonTeachingRows = $this->nonTeachingPlazaRows('ND-VACANT-001');
        $nonTeachingColumns = array_flip($nonTeachingRows[0]);
        foreach (['NOMBRE', 'RFC', 'CURP'] as $column) {
            $nonTeachingRows[1][$nonTeachingColumns[$column]] = '';
        }

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-docentes-vacantes.xlsx', $teachingRows),
                'archivo_plazas_no_docentes' => $this->excelFile('plazas-no-docentes-vacantes.xlsx', $nonTeachingRows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        foreach ([
            [CatalogoPlaza::PERSONNEL_TEACHING, 'DOC-VACANT-001', 'DIA-DOC-DOC-VACANT-001'],
            [CatalogoPlaza::PERSONNEL_NON_TEACHING, 'ND-VACANT-001', 'DIA-ND-ND-VACANT-001'],
        ] as [$personnelType, $budgetKey, $diagonal]) {
            $this->assertDatabaseHas('catalogo_plazas', [
                'tipo_personal' => $personnelType,
                'clave_presupuestal' => $budgetKey,
                'nombre' => null,
                'rfc' => null,
                'curp' => null,
                'diagonal' => $diagonal,
            ]);
        }
    }

    public function test_import_rejects_partially_filled_personal_identity(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['RFC']] = '';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-identidad-incompleta.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_import_rejects_teaching_rows_with_an_invalid_alternative_type(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['TipoAlternativa']] = '3';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-alternativa-invalida.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_import_accepts_both_teaching_alternatives_when_type_is_one_comma_two(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['AlternativaI']] = 'Presentar un programa de estudios';
        $rows[1][$columns['alternativaII']] = 'Impartir una clase muestra';
        $rows[1][$columns['TipoAlternativa']] = '1,2';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-dos-alternativas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $this->assertDatabaseHas('catalogo_plazas', [
            'clave_presupuestal' => 'PR-001',
            'alternativa_i' => 'Presentar un programa de estudios',
            'alternativa_ii' => 'Impartir una clase muestra',
            'tipo_alternativa' => '1,2',
        ]);
    }

    public function test_import_accepts_only_alternative_two_when_type_is_two(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['AlternativaI']] = '';
        $rows[1][$columns['alternativaII']] = 'Impartir una clase muestra';
        $rows[1][$columns['TipoAlternativa']] = '2';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-alternativa-dos.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $this->assertDatabaseHas('catalogo_plazas', [
            'alternativa_i' => null,
            'alternativa_ii' => 'Impartir una clase muestra',
            'tipo_alternativa' => '2',
        ]);
    }

    public function test_import_rejects_alternative_columns_that_do_not_match_the_type(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['alternativaII']] = 'No debe estar llena para el tipo 1';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-alternativa-inconsistente.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_import_rejects_double_alternative_type_when_one_text_is_missing(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['alternativaII']] = '';
        $rows[1][$columns['TipoAlternativa']] = '1,2';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-dos-alternativas-incompletas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors([
                'archivo_plazas' => 'Las columnas AlternativaI y alternativaII de la fila 2 deben coincidir con TipoAlternativa.',
            ]);

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_teaching_import_requires_ur_header(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $rows = $this->plazaRows();
        $columnIndex = array_flip($rows[0])['UR'];
        array_splice($rows[0], $columnIndex, 1);
        array_splice($rows[1], $columnIndex, 1);

        $this->actingAs($administrator)
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-sin-ur.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_imported_assignments_beyond_three_are_kept_without_breaking_convocatoria_limits(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['ASIGNATURAS']] = 'Álgebra, Cálculo, Física, Química';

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
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $rows[1][$columns['ASIGNATURAS']] = 'Álgebra, Cálculo, Física';

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'));

        $plaza = CatalogoPlaza::query()->where('clave_presupuestal', 'PR-001')->firstOrFail();
        $this->assertSame(['Álgebra', 'Cálculo', 'Física'], $plaza->asignaturas);
    }

    public function test_import_rejects_repeated_diagonals_within_a_personnel_catalog(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows('PR-001');
        $columns = array_flip($rows[0]);
        $secondRow = $this->plazaRows('PR-002')[1];
        $secondRow[$columns['ID']] = '2';
        $secondRow[$columns['DIAGONALES']] = $rows[1][$columns['DIAGONALES']];
        $rows[] = $secondRow;

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_import_requires_personal_identity_columns_for_teaching_rows(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $identityStart = $columns['NOMBRE'];
        array_splice($rows[0], $identityStart, 4);
        array_splice($rows[1], $identityStart, 4);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_invalid_salary_file_does_not_replace_any_catalog_data(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'OLD-001',
            'descripcion_plaza' => 'Plaza anterior',
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $invalidSalaryRows = [
            ['ID', 'DIAGONAL', 'CLAVE PRESUPUESTAL', 'SUELDO MENSUAL'],
            ['1', 'DIA-PR-003', 'PR-003', 'no es un importe'],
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
        Storage::fake('onedrive_sync');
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

    public function test_repeated_budget_keys_are_allowed_when_diagonals_are_unique(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $teachingRows = $this->plazaRows('SHARED-001');
        $teachingColumns = array_flip($teachingRows[0]);
        $secondTeachingRow = $teachingRows[1];
        $secondTeachingRow[$teachingColumns['NOMBRE']] = 'Beatriz López Ruiz';
        $secondTeachingRow[$teachingColumns['ID']] = '2';
        $secondTeachingRow[$teachingColumns['RFC']] = 'BELA001231XYZ';
        $secondTeachingRow[$teachingColumns['CURP']] = 'BELA001231MDFXXX02';
        $secondTeachingRow[$teachingColumns['DIAGONALES']] = 'DIA-DOC-SHARED-001-02';
        $teachingRows[] = $secondTeachingRow;

        $nonTeachingRows = $this->nonTeachingPlazaRows('SHARED-001');
        $nonTeachingColumns = array_flip($nonTeachingRows[0]);
        $secondNonTeachingRow = $nonTeachingRows[1];
        $secondNonTeachingRow[$nonTeachingColumns['NOMBRE']] = 'Beatriz López Ruiz';
        $secondNonTeachingRow[$nonTeachingColumns['ID']] = '2';
        $secondNonTeachingRow[$nonTeachingColumns['RFC']] = 'BELA001231XYZ';
        $secondNonTeachingRow[$nonTeachingColumns['CURP']] = 'BELA001231MDFXXX02';
        $secondNonTeachingRow[$nonTeachingColumns['DIAGONALES']] = 'DIA-ND-SHARED-001-02';
        $nonTeachingRows[] = $secondNonTeachingRow;

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas-repetidas.xlsx', $teachingRows),
                'archivo_plazas_no_docentes' => $this->excelFile('plazas-no-docentes-repetidas.xlsx', $nonTeachingRows),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'));
        $this->assertDatabaseCount('catalogo_plazas', 4);
        $this->assertDatabaseHas('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'diagonal' => 'DIA-DOC-SHARED-001-02',
        ]);
        $this->assertDatabaseHas('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'diagonal' => 'DIA-ND-SHARED-001-02',
        ]);
    }

    public function test_repeated_budget_keys_are_allowed_in_teaching_and_non_teaching_salary_catalogs(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $teachingSalaryRows = [
            ['ID', 'DIAGONAL', 'CLAVE PRESUPUESTAL', 'SUELDO MENSUAL'],
            ['1', 'DIA-DOC-SHARED-001-01', 'SHARED-SALARY-001', '24500.50'],
            ['2', 'DIA-DOC-SHARED-001-02', 'SHARED-SALARY-001', '25000.00'],
        ];
        $nonTeachingSalaryRows = [
            ['ID', 'DIAGONAL', 'CLAVE PRESUPUESTAL', 'SUELDO MENSUAL', 'DESPENSA MENSUAL'],
            ['1', 'DIA-ND-SHARED-001-01', 'SHARED-SALARY-001', '18000.00', '1200.00'],
            ['2', 'DIA-ND-SHARED-001-02', 'SHARED-SALARY-001', '18500.00', '1500.00'],
        ];

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_salarios' => $this->excelFile('salarios-repetidos.xlsx', $teachingSalaryRows),
                'archivo_salarios_no_docentes' => $this->excelFile(
                    'salarios-no-docentes-repetidos.xlsx',
                    $nonTeachingSalaryRows,
                ),
            ]);

        $response->assertRedirect(route('admin.catalogos-excel.index'));
        $this->assertDatabaseCount('catalogo_salarios', 4);
        $this->assertDatabaseHas('catalogo_salarios', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'SHARED-SALARY-001',
            'diagonal' => 'DIA-DOC-SHARED-001-02',
            'sueldo_mensual' => '25000.00',
        ]);
        $this->assertDatabaseHas('catalogo_salarios', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'SHARED-SALARY-001',
            'diagonal' => 'DIA-ND-SHARED-001-02',
            'sueldo_mensual' => '18500.00',
            'despensa_mensual' => '1500.00',
        ]);
    }

    public function test_salary_import_rejects_repeated_diagonals_even_when_budget_keys_differ(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $rows = [
            ['ID', 'DIAGONAL', 'CLAVE PRESUPUESTAL', 'SUELDO MENSUAL'],
            ['1', 'DIA-DUPLICATED', 'SALARY-KEY-001', '24500.00'],
            ['2', 'DIA-DUPLICATED', 'SALARY-KEY-002', '25000.00'],
        ];

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_salarios' => $this->excelFile('salarios-diagonal-duplicada.xlsx', $rows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_salarios');

        $this->assertDatabaseCount('catalogo_salarios', 0);
    }

    public function test_non_teaching_salary_lookup_uses_diagonal_for_duplicate_budget_keys(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $plazaRows = $this->nonTeachingPlazaRows('ND-SHARED-001');
        $plazaColumns = array_flip($plazaRows[0]);
        $secondPlaza = $plazaRows[1];
        $secondPlaza[$plazaColumns['ID']] = '2';
        $secondPlaza[$plazaColumns['DIAGONALES']] = 'DIA-ND-SHARED-001-02';
        $secondPlaza[$plazaColumns['NOMBRE']] = 'Beatriz López Ruiz';
        $secondPlaza[$plazaColumns['RFC']] = 'BELA001231XYZ';
        $secondPlaza[$plazaColumns['CURP']] = 'BELA001231MDFXXX02';
        $plazaRows[] = $secondPlaza;
        $salaryRows = [
            ['ID', 'DIAGONAL', 'CLAVE PRESUPUESTAL', 'SUELDO MENSUAL', 'DESPENSA MENSUAL'],
            ['1', 'DIA-ND-ND-SHARED-001', 'ND-SHARED-001', '18000.00', '1200.00'],
            ['2', 'DIA-ND-SHARED-001-02', 'ND-SHARED-001', '18500.00', '1500.00'],
        ];

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas_no_docentes' => $this->excelFile('plazas-nd-diagonal.xlsx', $plazaRows),
                'archivo_salarios_no_docentes' => $this->excelFile('salarios-nd-diagonal.xlsx', $salaryRows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('catalogo_plazas', [
            'diagonal' => 'DIA-ND-ND-SHARED-001',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
        ]);

        $this->getJson(route('admin.catalogos-excel.plazas.diagonal.lookup', [
            'diagonal' => 'DIA-ND-ND-SHARED-001',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
        ]))
            ->assertOk()
            ->assertJsonPath('data.clave_presupuestal', 'ND-SHARED-001')
            ->assertJsonPath('data.salario', '18000.00')
            ->assertJsonPath('data.despensa_mensual', '1200.00');

        $this->getJson(route('admin.catalogos-excel.plazas.diagonal.lookup', [
            'diagonal' => 'DIA-ND-SHARED-001-02',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
        ]))
            ->assertOk()
            ->assertJsonPath('data.clave_presupuestal', 'ND-SHARED-001')
            ->assertJsonPath('data.salario', '18500.00')
            ->assertJsonPath('data.despensa_mensual', '1500.00');
    }

    public function test_import_rejects_a_diagonal_reused_between_personnel_catalogs(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $teachingRows = $this->plazaRows('DOC-001');
        $teachingColumns = array_flip($teachingRows[0]);
        $nonTeachingRows = $this->nonTeachingPlazaRows('ND-001');
        $nonTeachingColumns = array_flip($nonTeachingRows[0]);
        $nonTeachingRows[1][$nonTeachingColumns['DIAGONALES']] = $teachingRows[1][$teachingColumns['DIAGONALES']];

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $teachingRows),
                'archivo_plazas_no_docentes' => $this->excelFile('plazas-no-docentes.xlsx', $nonTeachingRows),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas_no_docentes');

        $this->assertDatabaseCount('catalogo_plazas', 0);
    }

    public function test_import_rejects_a_diagonal_already_present_in_the_other_catalog(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-001',
            'diagonal' => 'DIA-DOC-PR-001',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->from(route('admin.catalogos-excel.index'))
            ->post(route('admin.catalogos-excel.store'), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx', $this->plazaRows('PR-001')),
            ])
            ->assertRedirect(route('admin.catalogos-excel.index'))
            ->assertSessionHasErrors('archivo_plazas');

        $this->assertDatabaseCount('catalogo_plazas', 1);
        $this->assertDatabaseMissing('catalogo_plazas', [
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'PR-001',
        ]);
    }

    public function test_administrator_can_download_a_private_historical_catalog_file(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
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
        Storage::fake('onedrive_sync');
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
        Storage::fake('onedrive_sync');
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
            'clave_presupuestal' => 'PR-E3617-001',
            'ur' => 'ITM',
            'categoria' => 'Profesor Asociado',
            'descripcion_plaza' => 'Profesor de matemáticas',
            'horas_plaza' => '20',
            'dias_trabajo' => 'Lunes a viernes',
            'horario_labores' => '08:00 a 16:00',
            'area_conocimiento' => 'Ciencias exactas',
            'disciplina_area_conocimiento' => 'Matemáticas',
            'asignaturas' => ['Álgebra', 'Cálculo'],
            'periodo_contratacion' => '10 meses',
            'generales' => 'Experiencia relacionada con la plaza',
            'alternativa_i' => 'Presentar una propuesta de trabajo',
            'alternativa_ii' => 'Impartir una clase muestra',
            'tipo_alternativa' => '1,2',
        ]);
        CatalogoSalario::query()->create([
            'clave_presupuestal' => 'PR-E3617-001',
            'sueldo_mensual' => '24500.50',
        ]);

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_HR]))
            ->getJson(route('admin.catalogos-excel.plazas.lookup', 'pr-e3617-001'));

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'clave_presupuestal' => 'PR-E3617-001',
                    'diagonal' => null,
                    'nombre' => null,
                    'has_employee_data' => false,
                    'ur' => 'ITM',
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
                    'generales' => 'Experiencia relacionada con la plaza',
                    'alternativa1' => 'Presentar una propuesta de trabajo',
                    'alternativa2' => 'Impartir una clase muestra',
                    'alternativa' => null,
                    'tipo_alternativa' => '1,2',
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

    public function test_teacher_lookups_reject_catalog_entries_without_supported_position_codes(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-E9999-001',
            'diagonal' => 'DIA-UNSUPPORTED',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-E9999-E3617-002',
            'diagonal' => 'DIA-SUPPORTED',
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->getJson(route('admin.catalogos-excel.plazas.lookup', [
                'clave' => 'DOC-E9999-001',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            ]))
            ->assertNotFound()
            ->assertJsonPath(
                'message',
                'La clave presupuestal no identifica una plaza docente válida del catálogo vigente.',
            );

        $this->getJson(route('admin.catalogos-excel.plazas.diagonal.lookup', [
            'diagonal' => 'DIA-UNSUPPORTED',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
        ]))
            ->assertNotFound()
            ->assertJsonPath(
                'message',
                'La diagonal corresponde a una clave que no identifica una plaza docente válida del catálogo vigente.',
            );

        $this->getJson(route('admin.catalogos-excel.plazas.lookup', [
            'clave' => 'DOC-E9999-E3617-002',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
        ]))
            ->assertOk()
            ->assertJsonPath('data.clave_presupuestal', 'DOC-E9999-E3617-002');

        $this->getJson(route('admin.catalogos-excel.plazas.diagonal.lookup', [
            'diagonal' => 'DIA-SUPPORTED',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
        ]))
            ->assertOk()
            ->assertJsonPath('data.clave_presupuestal', 'DOC-E9999-E3617-002');
    }

    public function test_catalog_lookup_uses_the_selected_personnel_catalog(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'SHARED-001',
            'nombre' => 'María López Ruiz',
            'rfc' => 'ABC001231XYZ',
            'curp' => 'ABCD001231MDFXXX01',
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

        $response = $this->actingAs($administrator)
            ->getJson(route('admin.catalogos-excel.plazas.lookup', [
                'clave' => 'shared-001',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ]));

        $response
            ->assertOk()
            ->assertJsonPath('data.grupo_puesto', 'Grupo administrativo')
            ->assertJsonPath('data.escolaridad_minima', 'Preparatoria')
            ->assertJsonPath('data.nombre', 'María López Ruiz')
            ->assertJsonPath('data.has_employee_data', true)
            ->assertJsonPath('data.salario', '18000.00');
        $this->assertArrayNotHasKey('rfc', $response->json('data'));
        $this->assertArrayNotHasKey('curp', $response->json('data'));

        $this->getJson(route('admin.catalogos-excel.plazas.lookup', 'shared-001'))
            ->assertNotFound();
    }

    public function test_diagonal_lookup_returns_the_matching_plaza_and_salary_for_a_repeated_budget_key(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'SHARED-E3617-001',
            'diagonal' => 'DIA-FIRST',
            'descripcion_plaza' => 'Primera plaza',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'SHARED-E3617-001',
            'diagonal' => 'DIA-SECOND',
            'nombre' => 'Luis Hernández Pérez',
            'rfc' => 'XYZ001231ABC',
            'curp' => 'HEPL001231HDFXXX01',
            'descripcion_plaza' => 'Plaza de la segunda diagonal',
            'area_conocimiento' => 'Ciencias exactas',
        ]);
        CatalogoSalario::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'SHARED-E3617-001',
            'sueldo_mensual' => '28500.75',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->getJson(route('admin.catalogos-excel.plazas.diagonal.lookup', [
                'diagonal' => 'dia-second',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            ]))
            ->assertOk()
            ->assertJsonPath('data.diagonal', 'DIA-SECOND')
            ->assertJsonPath('data.clave_presupuestal', 'SHARED-E3617-001')
            ->assertJsonPath('data.descripcion_plaza', 'Plaza de la segunda diagonal')
            ->assertJsonPath('data.nombre', 'Luis Hernández Pérez')
            ->assertJsonPath('data.has_employee_data', true)
            ->assertJsonPath('data.area_conocimiento', 'Ciencias exactas')
            ->assertJsonPath('data.salario', '28500.75');
    }

    public function test_non_teaching_diagonal_suggestions_include_plazas_with_personal_data(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-EMP-001',
            'diagonal' => 'DIA-ND-EMP-001',
            'nombre' => 'María López Ruiz',
            'rfc' => 'ABC001231XYZ',
            'curp' => 'ABCD001231MDFXXX01',
            'descripcion_plaza' => 'Puesto administrativo ocupado',
        ]);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->getJson(route('admin.catalogos-excel.plazas.diagonal.suggestions', [
                'q' => 'DIA-ND-EMP',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.diagonal', 'DIA-ND-EMP-001')
            ->assertJsonPath('data.0.clave_presupuestal', 'ND-EMP-001');

        $response = $this->getJson(route('admin.catalogos-excel.plazas.diagonal.lookup', [
            'diagonal' => 'DIA-ND-EMP-001',
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
        ]));

        $response
            ->assertOk()
            ->assertJsonPath('data.diagonal', 'DIA-ND-EMP-001')
            ->assertJsonPath('data.clave_presupuestal', 'ND-EMP-001')
            ->assertJsonPath('data.nombre', 'María López Ruiz')
            ->assertJsonPath('data.has_employee_data', true);
        $this->assertArrayNotHasKey('rfc', $response->json('data'));
        $this->assertArrayNotHasKey('curp', $response->json('data'));
    }

    public function test_diagonal_suggestions_keep_other_diagonals_with_the_same_budget_key_available(): void
    {
        foreach (['DIA-ASSIGNED', 'DIA-AVAILABLE'] as $diagonal) {
            CatalogoPlaza::query()->create([
                'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
                'clave_presupuestal' => 'SHARED-E3617-001',
                'diagonal' => $diagonal,
                'descripcion_plaza' => 'Plaza compartida',
            ]);
        }
        User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'diagonal' => 'DIA-ASSIGNED',
            'plaza_jornada' => 'E3617',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->getJson(route('admin.catalogos-excel.plazas.diagonal.suggestions', [
                'q' => 'DIA-',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.diagonal', 'DIA-AVAILABLE')
            ->assertJsonPath('data.0.clave_presupuestal', 'SHARED-E3617-001');
    }

    public function test_teaching_diagonal_suggestions_exclude_unsupported_position_codes(): void
    {
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-E9999-001',
            'diagonal' => 'DIA-UNSUPPORTED',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-E9999-E3617-002',
            'diagonal' => 'DIA-SUPPORTED',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->getJson(route('admin.catalogos-excel.plazas.diagonal.suggestions', [
                'q' => 'DIA-',
                'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.diagonal', 'DIA-SUPPORTED')
            ->assertJsonPath('data.0.clave_presupuestal', 'DOC-E9999-E3617-002');
    }

    public function test_deleting_a_current_excel_removes_only_its_live_catalog_rows_and_file(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $currentFile = $this->createStoredCatalog(CatalogoExcel::TYPE_NON_TEACHING_POSITIONS, 'plazas-nd.xlsx');
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_NON_TEACHING,
            'clave_presupuestal' => 'ND-001',
        ]);
        CatalogoPlaza::query()->create([
            'tipo_personal' => CatalogoPlaza::PERSONNEL_TEACHING,
            'clave_presupuestal' => 'DOC-001',
        ]);

        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $managementPage = $this->actingAs($administrator)
            ->get(route('admin.catalogos-excel.index'));

        $managementPage->assertOk();
        $this->assertSame(5, substr_count((string) $managementPage->getContent(), 'data-async-page-update'));

        $this->actingAs($administrator)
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
        Storage::fake('onedrive_sync');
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
        CatalogoPlaza::query()->create([
            'clave_presupuestal' => 'PLAZA-E3817-001',
            'descripcion_plaza' => 'Disponible duplicada',
        ]);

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
        Storage::fake('onedrive_sync');
        $rows = $this->plazaRows();
        $columns = array_flip($rows[0]);
        $periodColumn = $columns['PERIODO DE CONTRATACION'];
        array_splice($rows[0], $periodColumn, 1);
        array_splice($rows[1], $periodColumn, 1);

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
                'ID',
                'UR',
                'CLAVE PRESUPUESTAL',
                'DIAGONALES',
                'DESCRIPCION DE LA PLAZA',
                'CATEGORIA',
                'HORAS DE LA PLAZA',
                'ADSCRIPCION',
                'DEPARTAMENTO DE ADSCRIPCION',
                'AREA DE CONOCIMIENTO',
                'DISCIPLINA DEL AREA DE CONOCIMIENTO',
                'ASIGNATURAS',
                'DIAS DE TRABAJO',
                'HORARIO DE LABORES',
                'PERIODO DE CONTRATACION',
                'PERFIL ACADEMICO REQUERIDO',
                'REQUISITOS REGLAMENTARIOS APLICABLES',
                'GENERALES',
                'AlternativaI',
                'alternativaII',
                'TipoAlternativa',
                'NOMBRE',
                'RFC',
                'CURP',
            ],
            [
                '1',
                'ITM',
                $key,
                'DIA-DOC-'.$key,
                $description,
                'Profesor Asociado',
                '20',
                'Instituto',
                'Ciencias Básicas',
                'Ciencias exactas',
                'Matemáticas',
                'Álgebra; Cálculo',
                'Lunes a viernes',
                '08:00 a 16:00',
                '6 meses',
                'Maestría en matemáticas',
                'Normativa vigente',
                'Experiencia en docencia relacionada con la plaza',
                'Presentar programa de estudios',
                '',
                '1',
                'Ana López Ruiz',
                'ABC001231XYZ',
                'ABCD001231HDFXXX01',
            ],
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function salaryRows(
        string $key = 'PR-001',
        string $salary = '24500.50',
        string $diagonal = 'DIA-DOC-PR-001',
    ): array {
        return [
            ['ID', 'DIAGONAL', 'CLAVE PRESUPUESTAL', 'SUELDO MENSUAL'],
            ['1', $diagonal, $key, $salary],
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function nonTeachingSalaryRows(
        string $key = 'ND-001',
        string $salary = '18000.00',
        string $diagonal = 'DIA-ND-ND-001',
        string $despensa = '1200.00',
    ): array {
        return [
            ['ID', 'DIAGONAL', 'CLAVE PRESUPUESTAL', 'SUELDO MENSUAL', 'DESPENSA MENSUAL'],
            ['1', $diagonal, $key, $salary, $despensa],
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function nonTeachingPlazaRows(string $key = 'ND-001'): array
    {
        return [
            [
                'ID',
                'UR',
                'CLAVE PRESUPUESTAL',
                'DIAGONALES',
                'DESCRIPCION DE LA PLAZA',
                'CATEGORIA',
                'HORAS DE LA PLAZA',
                'ADSCRIPCION',
                'DEPARTAMENTO DE ADSCRIPCION',
                'AREA DE CONOCIMIENTO',
                'DISCIPLINA DEL AREA DE CONOCIMIENTO',
                'ASIGNATURAS',
                'DIAS DE TRABAJO',
                'HORARIO DE LABORES',
                'PERIODO DE CONTRATACION',
                'PERFIL ACADEMICO REQUERIDO',
                'REQUISITOS REGLAMENTARIOS APLICABLES',
                'GENERALES',
                'AlternativaI',
                'alternativaII',
                'TipoAlternativa',
                'NOMBRE',
                'RFC',
                'CURP',
            ],
            [
                '1',
                'ITM-ND',
                $key,
                'DIA-ND-'.$key,
                'Soporte de sistemas',
                'Técnico',
                '40',
                'Instituto',
                'Departamento de Sistemas',
                'Atención y soporte',
                'Administración de sistemas',
                '',
                'Lunes a viernes',
                '08:00 a 16:00',
                '12 meses',
                'Licenciatura',
                'Acreditar experiencia',
                'Experiencia administrativa',
                '',
                '',
                '',
                'Ana López Ruiz',
                'ABC001231XYZ',
                'ABCD001231HDFXXX01',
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
            : ($type === CatalogoExcel::TYPE_NON_TEACHING_SALARIES
                ? $this->nonTeachingSalaryRows()
                : $this->salaryRows());
        $file = $this->excelFile($filename, $rows);
        $path = $file->storeAs('catalogos-excel/'.$type, $filename, 'onedrive_sync');

        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('No fue posible guardar el Excel histórico de prueba.');
        }

        return CatalogoExcel::query()->create([
            'tipo' => $type,
            'publicado_por' => User::factory()->create(['role' => User::ROLE_ADMIN])->id,
            'nombre_archivo' => $filename,
            'ruta_archivo' => $path,
            'storage_disk' => 'onedrive_sync',
            'registros_importados' => 1,
            'es_actual' => true,
        ]);
    }
}
