<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\ConvocatoriaPlantilla;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\ConvocatoriaDocxPdfGenerator;
use App\Services\LibreOfficeDocxPdfConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class ConvocatoriaPublicControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_filters_active_convocatorias_by_contest_and_personnel_type(): void
    {
        $matching = $this->createConvocatoria([
            'titulo' => 'Abierta no docente',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'No docente',
        ]);
        $this->createConvocatoria([
            'titulo' => 'Cerrada no docente',
            'tipo_concurso' => 'Cerrada',
            'tipo_personal' => 'No docente',
        ]);
        $this->createConvocatoria([
            'titulo' => 'Abierta docente',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
        ]);
        $this->createConvocatoria([
            'titulo' => 'Borrador no docente',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'No docente',
            'estatus' => 'Borrador',
        ]);

        $this->get(route('home', [
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'No docente',
        ]))
            ->assertOk()
            ->assertSee($matching->titulo)
            ->assertDontSee('Cerrada no docente')
            ->assertDontSee('Abierta docente')
            ->assertDontSee('Borrador no docente');
    }

    public static function applicantProfiles(): array
    {
        return [
            'docente aspirant' => ['aspirante_docente', 'Docente'],
            'non-teaching aspirant' => ['aspirante_no_docente', 'No docente'],
        ];
    }

    #[DataProvider('applicantProfiles')]
    public function test_home_prioritizes_convocatorias_matching_the_applicant_profile_without_hiding_others(
        string $profile,
        string $preferredPersonnelType,
    ): void {
        $this->createConvocatoria([
            'titulo' => 'Convocatoria no prioritaria',
            'tipo_personal' => $preferredPersonnelType === 'Docente' ? 'No docente' : 'Docente',
        ]);
        $this->createConvocatoria([
            'titulo' => 'Convocatoria prioritaria',
            'tipo_personal' => $preferredPersonnelType,
        ]);

        $this->actingAs(User::factory()->create(['tipo_usuario' => $profile]))
            ->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder([
                'Convocatoria prioritaria',
                'Convocatoria no prioritaria',
            ]);
    }

    public function test_home_rejects_unsupported_convocatoria_filters(): void
    {
        $this->from(route('home'))
            ->get(route('home', ['tipo_personal' => 'Docente desc']))
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('tipo_personal');
    }

    public function test_home_rejects_unsupported_contest_category_filter(): void
    {
        $this->from(route('home'))
            ->get(route('home', ['tipo_concurso' => 'Abierta OR 1=1']))
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('tipo_concurso');
    }

    public function test_home_filters_and_highlights_convocatorias_related_to_an_upcoming_plaza(): void
    {
        $applicant = User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3817',
        ]);
        $relatedConvocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria relacionada con plaza próxima',
        ]);
        $unrelatedConvocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria sin relación con plaza próxima',
        ]);

        Postulacion::query()->create([
            'convocatoria_id' => $relatedConvocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);
        Postulacion::query()->create([
            'convocatoria_id' => $unrelatedConvocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_REJECTED,
        ]);

        $this->get(route('home', ['plaza' => 'E3817']))
            ->assertOk()
            ->assertSee($relatedConvocatoria->titulo)
            ->assertDontSee($unrelatedConvocatoria->titulo)
            ->assertSee('id="convocatoria-'.$relatedConvocatoria->id.'"', false)
            ->assertSee('animate-convocatoria-highlight', false)
            ->assertViewHas('highlightedPlaza', 'E3817');
    }

    public function test_available_plaza_links_to_and_highlights_its_active_convocatoria(): void
    {
        $matchingConvocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria con plaza seleccionada',
            'detalles_especificos' => ['plazas_seleccionadas' => ['E3617']],
        ]);
        $otherConvocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria con otra plaza',
            'detalles_especificos' => ['plazas_seleccionadas' => ['E3817']],
        ]);

        $this->get(route('home', ['plaza' => 'E3617']))
            ->assertOk()
            ->assertSee($matchingConvocatoria->titulo)
            ->assertDontSee($otherConvocatoria->titulo)
            ->assertSee('id="convocatoria-'.$matchingConvocatoria->id.'"', false)
            ->assertSee('animate-convocatoria-highlight', false);

        $this->actingAs(User::factory()->create([
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3807',
        ]))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('home', ['plaza' => 'E3617']).'#convocatorias', false);
    }

    public function test_home_rejects_unsupported_plaza_filter(): void
    {
        $this->from(route('home'))
            ->get(route('home', ['plaza' => 'E3817 OR 1=1']))
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('plaza');
    }

    public function test_applicant_sees_a_postulate_button_instead_of_inline_upload_fields(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria();

        $this->actingAs($applicant)
            ->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee('Postularme')
            ->assertSee(route('postulaciones.create', $convocatoria))
            ->assertDontSee('name="documento"', false)
            ->assertDontSee('name="documentos[', false);
    }

    public function test_open_docente_detail_previews_a_pdf_filled_from_the_docx_template(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $templatePath = 'convocatoria-plantillas/abierta-docente.docx';
        $templateContents = file_get_contents(resource_path('convocatorias/Convocatoria_Abierta_2026.docx'));
        $this->assertIsString($templateContents);
        Storage::disk('local')->put($templatePath, $templateContents);
        ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', ConvocatoriaPlantilla::TYPE_OPEN)
            ->where('es_actual', true)
            ->update(['es_actual' => false]);
        ConvocatoriaPlantilla::query()->create([
            'tipo_concurso' => ConvocatoriaPlantilla::TYPE_OPEN,
            'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
            'archivo_nombre' => 'Convocatoria_Abierta_2026.docx',
            'archivo_path' => $templatePath,
            'es_actual' => true,
        ]);
        $convocatoria = $this->createConvocatoria([
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2026-12-15',
            'detalles_especificos' => [
                'numero_convocatoria' => 'DOC-TEST-01',
                'instituto' => 'Instituto Tecnológico de Prueba',
                'lugar_emision' => 'Ciudad de Prueba',
                'fecha_emision' => '2026-11-29',
                'clave_presupuestal' => 'E3817',
                'descripcion_plaza' => 'Profesor de Matemáticas',
                'salario' => '25000.00',
                'categoria_nivel' => 'Profesor Titular',
                'horas' => '20',
                'area_conocimiento' => 'Ciencias Exactas e Ingenierías',
                'area_materia' => 'Matemáticas',
                'asignaturas' => ['Álgebra', 'Cálculo'],
                'jornada_dias' => 'Lunes a viernes',
                'horario_laboral' => '08:00 a 16:00',
                'adscripcion' => 'Instituto Tecnológico de Prueba',
                'departamento_adscripcion' => 'Departamento Académico',
                'requisitos_reglamentarios' => 'Cumplir el artículo 25.',
                'perfil_academico' => 'Maestría en matemáticas.',
            ],
        ]);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee('Vista previa en PDF de convocatoria abierta')
            ->assertSee(route('convocatorias.pdf.preview', $convocatoria), false)
            ->assertSee(route('convocatorias.pdf', $convocatoria), false)
            ->assertSee('Descargar convocatoria en PDF');

        $docxContents = app(ConvocatoriaDocxPdfGenerator::class)->createFilledDocx($convocatoria);
        $temporaryDocxPath = tempnam(sys_get_temp_dir(), 'convocatoria-docx-test-');
        $this->assertNotFalse($temporaryDocxPath);

        try {
            $this->assertSame(strlen($docxContents), file_put_contents($temporaryDocxPath, $docxContents));

            $zip = new ZipArchive;
            $this->assertSame(true, $zip->open($temporaryDocxPath));
            $documentXml = $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertNotFalse($documentXml);

            $document = new \DOMDocument;
            $this->assertTrue($document->loadXML($documentXml));
            $documentText = $document->textContent;

            foreach ([
                'DOC-TEST-01',
                'Ciudad de Prueba',
                'Ciudad de Prueba, 29 de noviembre de 2026',
                'E3817',
                'Profesor de Matemáticas',
                '$25,000.00',
                'Profesor Titular',
                '20 HORAS',
                'Ciencias Exactas e Ingenierías',
                'Matemáticas',
                'Álgebra, Cálculo',
                'Lunes a viernes',
                '08:00 a 16:00',
                'Departamento Académico',
                'Cumplir el artículo 25.',
                'Maestría en matemáticas.',
                'Del 29 de noviembre de 2026 al 27 de enero de 2027',
                'Del 1 de diciembre de 2026 al 15 de diciembre de 2026',
            ] as $value) {
                $this->assertStringContainsString($value, $documentText);
            }
        } finally {
            if (is_file($temporaryDocxPath) && ! unlink($temporaryDocxPath)) {
                throw new \RuntimeException('No fue posible eliminar el DOCX temporal de prueba.');
            }
        }

        $preview = $this->get(route('convocatorias.pdf.preview', $convocatoria));
        $preview->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff');
        $generator = app(ConvocatoriaDocxPdfGenerator::class);
        Storage::disk('onedrive_sync')->assertExists(
            $generator->pdfStoragePath($convocatoria),
        );
        $this->assertStringNotContainsString(
            'attachment',
            strtolower((string) $preview->headers->get('content-disposition')),
        );
        $pdfPath = $preview->baseResponse->getFile()->getPathname();
        $pdfContents = file_get_contents($pdfPath);
        $this->assertIsString($pdfContents);
        $this->assertSame('%PDF-', substr($pdfContents, 0, 5));

        if (! unlink($pdfPath)) {
            throw new \RuntimeException('No fue posible eliminar el PDF temporal de prueba.');
        }
    }

    public function test_open_docente_preview_fills_variables_in_the_uploaded_docx_template(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $templatePath = 'convocatoria-plantillas/abierta-docente-variables.docx';
        Storage::disk('onedrive_sync')->put($templatePath, $this->createTaggedTemplateDocx([
            '${lugar_emision} | ${fecha_emision} | ${numero_convocatoria}',
            '${tipo_personal} | ${instituto} | ${clave_o_grupo} | ${descripcion_plaza} | ${salario}',
            '${requisitos_ingreso} | ${periodo_contratacion} | ${lugar_recepcion} | ${periodo_recepcion} | ${horario_recepcion}',
            '${pruebas_evaluacion}',
            '${fecha_evaluacion} | ${hora_evaluacion} | ${lugar_evaluacion}',
            '${hora_inicio_m} | ${hora_fin_m} | ${hora_inicio_v} | ${hora_fin_v}',
            '${ur} | ${diagonal} | ${jornada}',
            '${generales} | ${alternativa1} | ${alternativa2}',
            '${fecha_emision} | ${periodo_recepcion} | ${periodo_vigencia} | ${fecha_inicio} | ${fecha_fin} | ${fecha_limite_dictamenes}',
        ]));
        ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', ConvocatoriaPlantilla::TYPE_OPEN)
            ->where('es_actual', true)
            ->update(['es_actual' => false]);
        ConvocatoriaPlantilla::query()->create([
            'tipo_concurso' => ConvocatoriaPlantilla::TYPE_OPEN,
            'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
            'archivo_nombre' => 'Convocatoria_Abierta_2026.docx',
            'archivo_path' => $templatePath,
            'storage_disk' => 'onedrive_sync',
            'es_actual' => true,
        ]);
        $convocatoria = $this->createConvocatoria([
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2026-12-15',
            'detalles_especificos' => [
                'numero_convocatoria' => 'DOC-TAG-01',
                'instituto' => 'Instituto Tecnológico de Prueba',
                'lugar_emision' => 'Ciudad de Prueba',
                'fecha_emision' => '2026-11-29',
                'clave_presupuestal' => 'E3817',
                'ur' => 'ITM',
                'diagonal' => 'DIA-DOC-PR-001',
                'descripcion_plaza' => 'Profesor de Matemáticas',
                'salario' => '25000.00',
                'horas' => '6',
                'periodo_contratacion' => '10 meses',
                'requisitos_ingreso' => 'Texto anterior que no debe mostrarse',
                'lugar_recepcion' => 'Matamoros, Tamaulipas',
                'fecha_recepcion_inicio' => '2026-12-01',
                'fecha_recepcion_fin' => '2026-12-15',
                'horario_recepcion' => 'Por definir',
                'hora_inicio_m' => '12:00',
                'hora_fin_m' => '14:00',
                'hora_inicio_v' => '16:00',
                'hora_fin_v' => '19:00',
                'generales' => 'Experiencia en docencia relacionada con la plaza',
                'alternativa' => 'Presentar programa de estudios',
                'tipo_alternativa' => '1',
                'fecha_limite_dictamenes' => '2027-01-30',
                'fecha_evaluacion' => '2020-01-01',
                'hora_evaluacion' => '09:00',
                'lugar_evaluacion' => 'Sala obsoleta',
            ],
        ]);

        $filledDocx = $this->createFilledDocxText($convocatoria);
        $this->assertStringContainsString('Ciudad de Prueba', $filledDocx);
        $this->assertStringContainsString('DOC-TAG-01', $filledDocx);
        $this->assertStringContainsString('E3817', $filledDocx);
        $this->assertStringContainsString('Profesor de Matemáticas', $filledDocx);
        $this->assertStringContainsString('$25,000.00', $filledDocx);
        $this->assertStringContainsString('10 meses', $filledDocx);
        $this->assertStringContainsString('Matamoros, Tamaulipas', $filledDocx);
        $this->assertStringContainsString('1 de diciembre de 2026 al 15 de diciembre de 2026', $filledDocx);
        $this->assertStringContainsString('12:00 | 14:00 | 16:00 | 19:00', $filledDocx);
        $this->assertStringContainsString(
            'ITM | DIA-DOC-PR-001 | 06.0',
            $filledDocx,
        );
        $this->assertStringContainsString(
            'Experiencia en docencia relacionada con la plaza | Presentar programa de estudios | No aplica.',
            $filledDocx,
        );
        $this->assertStringContainsString(
            '29 de noviembre de 2026 | 1 de diciembre de 2026 al 15 de diciembre de 2026 | Del 29 de noviembre de 2026 al 30 de enero de 2027 | 1 de diciembre de 2026 | 15 de diciembre de 2026 | 30 de enero de 2027',
            $filledDocx,
        );
        $this->assertStringNotContainsString('Texto anterior que no debe mostrarse', $filledDocx);
        $this->assertStringContainsString('Interrogatorio sobre la materia', $filledDocx);
        $this->assertStringContainsString('Se notificará oportunamente', $filledDocx);
        $this->assertStringContainsString('Se informará por medios oficiales', $filledDocx);
        $this->assertStringNotContainsString('Sala obsoleta', $filledDocx);
        $this->assertStringNotContainsString('09:00', $filledDocx);
        $this->assertStringNotContainsString('${', $filledDocx);

        $convocatoria->forceFill([
            'detalles_especificos' => [
                ...$convocatoria->detalles_especificos,
                'ur' => 'UR-EDITADA',
                'jornada' => '08.5',
            ],
        ])->save();
        $filledDocxWithEditedCatalogFields = $this->createFilledDocxText($convocatoria);
        $this->assertStringContainsString(
            'UR-EDITADA | DIA-DOC-PR-001 | 08.5',
            $filledDocxWithEditedCatalogFields,
        );

        $convocatoria->forceFill([
            'detalles_especificos' => [
                ...$convocatoria->detalles_especificos,
                'ur' => 'ITM',
                'jornada' => null,
                'alternativa1' => 'Presentar programa de estudios',
                'alternativa2' => 'Impartir una clase muestra',
                'alternativas_seleccionadas' => ['1', '2'],
            ],
        ])->save();
        $filledDocxWithBothAlternatives = $this->createFilledDocxText($convocatoria);
        $this->assertStringContainsString(
            'Experiencia en docencia relacionada con la plaza | Presentar programa de estudios | Impartir una clase muestra',
            $filledDocxWithBothAlternatives,
        );

        $convocatoria->forceFill([
            'detalles_especificos' => [
                ...$convocatoria->detalles_especificos,
                'alternativas_seleccionadas' => ['2'],
            ],
        ])->save();
        $filledDocxWithSecondAlternative = $this->createFilledDocxText($convocatoria);
        $this->assertStringContainsString(
            'No aplica. | Impartir una clase muestra',
            $filledDocxWithSecondAlternative,
        );

        foreach ([
            ['hours' => '20', 'expectedJornada' => '00.0'],
            ['hours' => '40', 'expectedJornada' => '00.0'],
        ] as $hoursCase) {
            $convocatoria->forceFill([
                'detalles_especificos' => [
                    ...$convocatoria->detalles_especificos,
                    'horas' => $hoursCase['hours'],
                ],
            ])->save();
            $filledDocxWithFormattedJornada = $this->createFilledDocxText($convocatoria);
            $this->assertStringContainsString(
                'ITM | DIA-DOC-PR-001 | '.$hoursCase['expectedJornada'],
                $filledDocxWithFormattedJornada,
            );
        }

        $this->get(route('convocatorias.pdf.preview', $convocatoria))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    #[DataProvider('closedDocxPersonnelVariants')]
    public function test_closed_convocatoria_uses_its_uploaded_docx_for_the_web_preview_and_pdf(
        string $tipoPersonal,
        string $categoryField,
    ): void {
        $this->travelTo('2026-11-29 12:00:00');
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $templateType = $tipoPersonal === 'No docente'
            ? ConvocatoriaPlantilla::TYPE_NON_TEACHING
            : ConvocatoriaPlantilla::TYPE_CLOSED;
        $templatePath = 'convocatoria-plantillas/cerrada-variables.docx';
        Storage::disk('local')->put($templatePath, $this->createTaggedTemplateDocx([
            '${tipo_personal} | ${localidad_instituto} | ${clave_presupuestal} | ${descripcion_plaza}',
            '${salario_mensual} | ${categoria_y_nivel} | ${horas}',
            '${fecha_fin_vigencia} | ${fecha_inicio} | ${fecha_fin} | ${fecha_limite_dictamenes}',
        ]));
        ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', $templateType)
            ->where('es_actual', true)
            ->update(['es_actual' => false]);
        ConvocatoriaPlantilla::query()->create([
            'tipo_concurso' => $templateType,
            'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
            'archivo_nombre' => 'Convocatoria_Cerrada.docx',
            'archivo_path' => $templatePath,
            'es_actual' => true,
        ]);
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => $tipoPersonal,
            'tipo_concurso' => ConvocatoriaPlantilla::TYPE_CLOSED,
            'categoria_nivel' => 'Profesor Titular',
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2026-12-15',
            'detalles_especificos' => [
                'lugar_emision' => 'Matamoros, Tamaulipas',
                'clave_presupuestal' => 'E3817',
                'descripcion_plaza' => 'Profesor de Matemáticas',
                'salario' => '25000.00',
                $categoryField => 'Profesor Titular',
                'horas' => '40 horas',
                'fecha_fin_vigencia' => '2027-01-31',
                'fecha_limite_dictamenes' => '2027-02-15',
            ],
        ]);

        $filledDocx = $this->createFilledDocxText($convocatoria);
        $this->assertStringContainsString($tipoPersonal, $filledDocx);
        $this->assertStringContainsString('Matamoros, Tamaulipas', $filledDocx);
        $this->assertStringContainsString('E3817', $filledDocx);
        $this->assertStringContainsString('Profesor de Matemáticas', $filledDocx);
        $this->assertStringContainsString('$25,000.00', $filledDocx);
        $this->assertStringContainsString('Profesor Titular', $filledDocx);
        $this->assertStringContainsString('$25,000.00 | Profesor Titular | 40', $filledDocx);
        $this->assertStringNotContainsString('40 horas', $filledDocx);
        $this->assertStringContainsString('31 de enero de 2027', $filledDocx);
        $this->assertStringContainsString('1 de diciembre de 2026', $filledDocx);
        $this->assertStringContainsString('15 de diciembre de 2026', $filledDocx);
        $this->assertStringContainsString('15 de febrero de 2027', $filledDocx);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee('title="Vista previa en PDF de convocatoria cerrada"', false)
            ->assertSee(route('convocatorias.pdf.preview', $convocatoria), false);

        $this->get(route('convocatorias.pdf.preview', $convocatoria))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('convocatorias.pdf', $convocatoria))
            ->assertOk()
            ->assertDownload('convocatoria-'.$convocatoria->id.'.pdf');
    }

    public static function closedDocxPersonnelVariants(): array
    {
        return [
            'docente' => ['Docente', 'categoria_aspirada'],
            'no docente' => ['No docente', 'categoria_vacante'],
        ];
    }

    public function test_draft_convocatorias_cannot_be_viewed_through_the_public_detail_route(): void
    {
        $convocatoria = $this->createConvocatoria([
            'estatus' => 'Borrador',
        ]);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))
            ->get(route('convocatorias.show', $convocatoria))
            ->assertNotFound();
    }

    public function test_draft_convocatorias_cannot_download_pdf(): void
    {
        $draft = $this->createConvocatoria(['estatus' => 'Borrador']);

        $this->get(route('convocatorias.pdf', $draft))->assertNotFound();
    }

    public function test_closed_convocatorias_without_uploaded_docx_are_not_visible_or_downloadable(): void
    {
        foreach (['Docente', 'No docente'] as $tipoPersonal) {
            $convocatoria = $this->createConvocatoria([
                'tipo_personal' => $tipoPersonal,
                'tipo_concurso' => 'Cerrada',
            ]);

            $this->get(route('convocatorias.show', $convocatoria))->assertNotFound();
            $this->get(route('convocatorias.pdf', $convocatoria))->assertNotFound();
        }

        $openNonTeachingConvocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Abierta',
        ]);

        $this->get(route('convocatorias.show', $openNonTeachingConvocatoria))->assertNotFound();
        $this->get(route('convocatorias.pdf', $openNonTeachingConvocatoria))->assertNotFound();
    }

    public function test_non_teaching_docx_leaves_unselected_alternative_variables_blank(): void
    {
        Storage::fake('local');
        $this->publishTaggedTemplate(ConvocatoriaPlantilla::TYPE_NON_TEACHING, 'abierta-no-docente-alternativas.docx', [
            '${instituto} | ${alternativa1} | ${alternativa2}',
        ]);
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Abierta',
            'detalles_especificos' => [
                'instituto' => 'Matamoros',
                'alternativas_seleccionadas' => [],
                'alternativa1' => '',
                'alternativa2' => '',
            ],
        ]);

        $filledDocx = $this->createFilledDocxText($convocatoria);

        $this->assertStringContainsString('Matamoros |  |', $filledDocx);
        $this->assertStringNotContainsString('No aplica.', $filledDocx);
    }

    public function test_tagged_docx_uses_inclusive_sixty_day_deadline_when_missing(): void
    {
        Storage::fake('local');
        $this->publishTaggedTemplate(ConvocatoriaPlantilla::TYPE_NON_TEACHING, 'deadline-no-docente.docx', [
            '${fecha_limite_dictamenes}',
        ]);
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'fecha_publicacion' => '2026-09-14',
            'fecha_inicio' => '2026-09-14',
            'fecha_fin' => '2026-09-28',
            'detalles_especificos' => ['fecha_emision' => '2026-09-14'],
        ]);

        $filledDocx = $this->createFilledDocxText($convocatoria);

        $this->assertStringContainsString('12 de noviembre de 2026', $filledDocx);
    }

    public function test_non_teaching_docx_fills_allowance_and_the_new_schedule_variables(): void
    {
        Storage::fake('local');
        $this->publishTaggedTemplate(ConvocatoriaPlantilla::TYPE_NON_TEACHING, 'cronograma-no-docente.docx', [
            '${clave_o_grupo} | ${jornada} | ${diagonal} | ${descripcion_plaza} | ${categoria_nivel}',
            '${salario} | ${despensa_mensual}',
            '${fecha_inicio} | ${fecha_fin} | ${hora_inicio_m} | ${hora_fin_m} | ${hora_inicio_v} | ${hora_fin_v}',
            '${dia_desierto} | ${fecha_inicio_dit} | ${fecha_fin_dit} | ${fecha_resultados_pre}',
            '${fecha_inconformidad} | ${hora_inicio_in} | ${hora_fin_in} | ${fecha_dictamen_def}',
        ]);
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Abierta',
            'fecha_publicacion' => '2026-12-01',
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2026-12-15',
            'categoria_nivel' => 'Nivel 15',
            'salario' => '16333.60',
            'detalles_especificos' => [
                'fecha_emision' => '2026-12-01',
                'clave_presupuestal' => 'ND-001',
                'grupo_puesto' => 'Analista',
                'jornada' => '00.0',
                'diagonal' => 'DIA-ND-001',
                'descripcion_plaza' => 'Analista técnico especializado',
                'categoria_nivel' => 'Nivel 15',
                'despensa_mensual' => '1518.54',
                'hora_inicio_m' => '12:00',
                'hora_fin_m' => '13:00',
                'hora_inicio_v' => '17:00',
                'hora_fin_v' => '19:00',
                'dia_desierto' => '2026-12-16',
                'fecha_inicio_dit' => '2026-12-16',
                'fecha_fin_dit' => '2027-01-15',
                'fecha_resultados_pre' => '2027-01-16',
                'fecha_inconformidad' => '2027-01-16',
                'hora_inicio_in' => '12:00',
                'hora_fin_in' => '13:00',
                'fecha_dictamen_def' => '2027-02-02',
            ],
        ]);

        $filledDocx = $this->createFilledDocxText($convocatoria);

        foreach ([
            'ND-001 | 00.0 | DIA-ND-001 | Analista técnico especializado | Nivel 15',
            '$16,333.60 | $1,518.54',
            '1 de diciembre de 2026 | 15 de diciembre de 2026 | 12:00 | 13:00 | 17:00 | 19:00',
            '16 de diciembre de 2026 | 16 de diciembre de 2026 | 15 de enero de 2027 | 16 de enero de 2027',
            '16 de enero de 2027 | 12:00 | 13:00 | 2 de febrero de 2027',
        ] as $value) {
            $this->assertStringContainsString($value, $filledDocx);
        }
    }

    public function test_open_non_docente_convocatoria_uses_the_shared_non_teaching_docx_template(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $this->publishTaggedTemplate(ConvocatoriaPlantilla::TYPE_NON_TEACHING, 'convocatoria-no-docente.docx', [
            'Convocatoria No Docente N° ${numero_convocatoria}',
            '${clave_presupuestal} | ${descripcion_plaza} | ${salario_mensual} | ${categoria_y_nivel} | ${horas} HORAS',
            'GRUPO DEL PUESTO | ${grupo_puesto}',
            'JORNADA Y HORARIO | ${jornada_horario}',
            '${escolaridad_minima} | ${competencias} | ${periodo_contratacion} | ${adscripcion} | ${requisitos_ingreso}',
        ]);

        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Abierta',
            'categoria_nivel' => 'Categoría 17',
            'salario' => '49500.00',
            'detalles_especificos' => [
                'numero_convocatoria' => 'ND-DOCX-01',
                'instituto' => 'Instituto Tecnológico de Prueba',
                'lugar_emision' => 'Matamoros, Tamaulipas',
                'fecha_emision' => '2026-12-01',
                'clave_presupuestal' => 'ND-001',
                'descripcion_plaza' => 'Apoyo técnico e instructores',
                'grupo_puesto' => 'Servicios generales',
                'categoria_nivel' => 'Categoría 17',
                'horas' => '40',
                'jornada_horario' => '40 horas; lunes a viernes de 08:00 a 16:00',
                'periodo_contratacion' => '10 meses',
                'adscripcion' => 'Departamento de Recursos Humanos',
                'departamento_adscripcion' => 'Servicios administrativos',
                'escolaridad_minima' => 'Bachillerato',
                'competencias' => 'Atención y soporte técnico',
                'requisitos_ingreso' => 'Acreditar experiencia laboral',
                'fecha_recepcion_inicio' => '2026-12-01',
                'fecha_recepcion_fin' => '2026-12-15',
                'lugar_recepcion' => 'Recursos Humanos',
                'horario_recepcion' => '09:00 a 14:00 horas',
                'periodo_vigencia' => '1 de diciembre de 2026 al 30 de enero de 2027',
                'fecha_limite_dictamenes' => '2027-01-30',
            ],
        ]);

        $docxContents = app(ConvocatoriaDocxPdfGenerator::class)->createFilledDocx($convocatoria);
        $temporaryDocxPath = tempnam(sys_get_temp_dir(), 'convocatoria-no-docente-docx-test-');
        $this->assertNotFalse($temporaryDocxPath);

        try {
            $this->assertSame(strlen($docxContents), file_put_contents($temporaryDocxPath, $docxContents));
            $zip = new ZipArchive;
            $this->assertSame(true, $zip->open($temporaryDocxPath));
            $documentXml = $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertNotFalse($documentXml);

            $document = new \DOMDocument;
            $this->assertTrue($document->loadXML($documentXml));
            $documentText = $document->textContent;

            foreach ([
                'Convocatoria No Docente N° ND-DOCX-01',
                'ND-001',
                'Apoyo técnico e instructores',
                '$49,500.00',
                'Categoría 17',
                '40 HORAS',
                'GRUPO DEL PUESTO',
                'Servicios generales',
                'JORNADA Y HORARIO',
                '40 horas; lunes a viernes de 08:00 a 16:00',
                'Bachillerato',
                'Atención y soporte técnico',
                '10 meses',
                'Departamento de Recursos Humanos',
                'Acreditar experiencia laboral',
            ] as $value) {
                $this->assertStringContainsString($value, $documentText);
            }

            foreach ([
                'Convocatoria Docente N°',
                'Personal Docente de los Institutos Tecnológicos',
                'Artículo 129',
                'Crítica escrita del programa de estudios',
                'ANEXO 1. CONSIDERACIONES PARA EL PROCEDIMIENTO',
            ] as $teacherOnlyContent) {
                $this->assertStringNotContainsString($teacherOnlyContent, $documentText);
            }
        } finally {
            if (is_file($temporaryDocxPath) && ! unlink($temporaryDocxPath)) {
                throw new \RuntimeException('No fue posible eliminar el DOCX temporal de prueba.');
            }
        }

        $preview = $this->get(route('convocatorias.pdf.preview', $convocatoria));
        $preview->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('cache-control', 'no-store, private');
        $previewPath = $preview->baseResponse->getFile()->getPathname();
        $downloadPath = null;

        try {
            $previewPdf = file_get_contents($previewPath);
            $this->assertIsString($previewPdf);
            $this->assertSame('%PDF-', substr($previewPdf, 0, 5));
            $this->assertGreaterThan(0, preg_match_all('/\/Type\s*\/Page\b/', $previewPdf));

            $response = $this->get(route('convocatorias.pdf', $convocatoria));
            $response->assertOk()
                ->assertHeader('content-type', 'application/pdf');
            $downloadPath = $response->baseResponse->getFile()->getPathname();
            $pdf = file_get_contents($downloadPath);
            $this->assertIsString($pdf);
            $this->assertSame('%PDF-', substr($pdf, 0, 5));
            $this->assertGreaterThan(0, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
        } finally {
            foreach ([$previewPath, $downloadPath] as $temporaryPath) {
                if ($temporaryPath !== null && is_file($temporaryPath) && ! unlink($temporaryPath)) {
                    throw new \RuntimeException('No fue posible eliminar el PDF temporal de prueba.');
                }
            }
        }
    }

    public function test_open_non_docente_detail_previews_its_pdf_and_shows_the_pdf_download_link(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $this->publishTaggedTemplate(ConvocatoriaPlantilla::TYPE_NON_TEACHING, 'plantilla-no-docente-detalle.docx', [
            '${numero_convocatoria} | ${descripcion_plaza}',
        ]);

        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Abierta',
            'requisitos_especificos' => 'Disponibilidad para rolar turnos.',
            'detalles_especificos' => [
                'numero_convocatoria' => 'ND-WEB-01',
                'instituto' => 'Instituto Tecnológico de Prueba',
                'grupo_puesto' => 'Servicios generales',
                'categoria_nivel' => 'Nivel 4',
                'plazas_disponibles' => 2,
                'jornada_horario' => 'Turno matutino',
                'escolaridad_minima' => 'Bachillerato',
                'competencias' => 'Atención al público',
                'requisitos_ingreso' => 'Disponibilidad de horario',
            ],
        ]);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee('Descargar convocatoria en PDF')
            ->assertSee(route('convocatorias.pdf', $convocatoria), false)
            ->assertSee('Vista previa en PDF de convocatoria abierta')
            ->assertSee(route('convocatorias.pdf.preview', $convocatoria), false)
            ->assertSee('Convocatoria abierta en formato oficial')
            ->assertDontSee('Consultar también la versión web del formato')
            ->assertDontSee('Navegación por páginas de la convocatoria');
    }

    public function test_open_pdf_download_returns_the_filled_docx_as_a_valid_pdf(): void
    {
        Storage::fake('onedrive_sync');
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => 'Abierta',
            'detalles_especificos' => [
                'instituto' => 'Instituto de prueba',
                'numero_convocatoria' => 'DOC-ABIERTA-01',
                'area_materia' => 'Matemáticas aplicadas',
                'perfil_academico' => 'Maestría en matemáticas.',
            ],
        ]);

        $response = $this->get(route('convocatorias.pdf', $convocatoria));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('convocatoria-'.$convocatoria->id.'.pdf');
        $pdfPath = $response->baseResponse->getFile()->getPathname();
        $pdf = file_get_contents($pdfPath);
        $this->assertIsString($pdf);
        $this->assertSame('%PDF-', substr($pdf, 0, 5));

        if (! unlink($pdfPath)) {
            throw new \RuntimeException('No fue posible eliminar el PDF temporal de prueba.');
        }
    }

    public function test_pdf_preview_reuses_conversion_until_convocatoria_or_template_changes(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $cachePath = storage_path('framework/testing/convocatoria-pdf-cache-'.bin2hex(random_bytes(8)));
        config(['cache.stores.file.path' => $cachePath]);
        Cache::purge('file');

        $templatePath = 'convocatoria-plantillas/plantilla-cache-no-docente.docx';
        $this->publishTaggedTemplate(
            ConvocatoriaPlantilla::TYPE_NON_TEACHING,
            basename($templatePath),
            ['${titulo}'],
        );
        $convocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria original',
            'tipo_personal' => 'No docente',
        ]);
        $generatedPdfPaths = [];
        $responsePdfPaths = [];
        $conversionCount = 0;

        $this->mock(LibreOfficeDocxPdfConverter::class)
            ->shouldReceive('convert')
            ->times(3)
            ->andReturnUsing(function (string $docxContents) use (&$conversionCount, &$generatedPdfPaths): string {
                $this->assertNotSame('', $docxContents);
                $conversionCount++;
                $pdfPath = tempnam(storage_path('app'), 'convocatoria-cache-test-');

                if ($pdfPath === false) {
                    throw new \RuntimeException('No fue posible preparar el PDF temporal de prueba.');
                }

                $generatedPdfPaths[] = $pdfPath;
                $pdfContents = '%PDF-1.4 '.$conversionCount;

                if (file_put_contents($pdfPath, $pdfContents) !== strlen($pdfContents)) {
                    throw new \RuntimeException('No fue posible escribir el PDF temporal de prueba.');
                }

                return $pdfPath;
            });

        try {
            $preview = $this->get(route('convocatorias.pdf.preview', $convocatoria))->assertOk();
            $responsePdfPaths[] = $preview->baseResponse->getFile()->getPathname();
            $download = $this->get(route('convocatorias.pdf', $convocatoria))
                ->assertOk()
                ->assertDownload('convocatoria-'.$convocatoria->id.'.pdf');
            $responsePdfPaths[] = $download->baseResponse->getFile()->getPathname();

            $this->assertSame(1, $conversionCount);
            $this->assertSame(
                file_get_contents($responsePdfPaths[0]),
                file_get_contents($responsePdfPaths[1]),
            );

            Storage::disk('local')->put(
                $templatePath,
                $this->createTaggedTemplateDocx(['${titulo} (plantilla actualizada)']),
            );
            $updatedTemplatePreview = $this->get(route('convocatorias.pdf.preview', $convocatoria))
                ->assertOk();
            $responsePdfPaths[] = $updatedTemplatePreview->baseResponse->getFile()->getPathname();
            $this->assertSame(2, $conversionCount);

            $convocatoria->forceFill(['titulo' => 'Convocatoria modificada'])->save();
            $updatedConvocatoriaPreview = $this->get(route('convocatorias.pdf.preview', $convocatoria))
                ->assertOk();
            $responsePdfPaths[] = $updatedConvocatoriaPreview->baseResponse->getFile()->getPathname();
            $this->assertSame(3, $conversionCount);
        } finally {
            foreach (array_unique([...$generatedPdfPaths, ...$responsePdfPaths]) as $path) {
                if (is_file($path) && ! unlink($path)) {
                    throw new \RuntimeException('No fue posible eliminar el PDF temporal de prueba.');
                }
            }

            Cache::purge('file');

            if (is_dir($cachePath) && ! File::deleteDirectory($cachePath)) {
                throw new \RuntimeException('No fue posible limpiar la caché temporal de la prueba.');
            }
        }
    }

    public function test_applicant_sees_submitted_convocatorias_as_applied_and_can_open_the_expedient(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $submittedConvocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria ya postulada',
        ]);
        $availableConvocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria disponible',
        ]);
        $postulacion = Postulacion::query()->create([
            'convocatoria_id' => $submittedConvocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);

        $this->actingAs($applicant)
            ->get(route('home'))
            ->assertOk()
            ->assertSee($submittedConvocatoria->titulo)
            ->assertSee($availableConvocatoria->titulo)
            ->assertSee('border-emerald-300', false)
            ->assertSee('bg-emerald-50/70', false)
            ->assertSee('Ver postulación')
            ->assertSee(route('postulaciones.show', $postulacion), false)
            ->assertSee('Ver convocatoria')
            ->assertSee(route('convocatorias.show', $availableConvocatoria), false);

        $this->get(route('convocatorias.show', $submittedConvocatoria))
            ->assertOk()
            ->assertSee('Ver expediente enviado')
            ->assertSee(route('postulaciones.show', $postulacion), false);
    }

    public function test_returned_application_does_not_mark_its_convocatoria_green(): void
    {
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $convocatoria = $this->createConvocatoria(['titulo' => 'Convocatoria devuelta']);
        $postulacion = Postulacion::query()->create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $applicant->id,
            'estatus' => Postulacion::STATUS_RETURNED,
        ]);

        $this->actingAs($applicant)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('id="convocatoria-'.$convocatoria->id.'"', false)
            ->assertSee('border-gray-200 bg-white hover:shadow-lg', false)
            ->assertDontSee('border-emerald-300 bg-emerald-50/70 hover:shadow-lg', false)
            ->assertSee('Ver postulación')
            ->assertSee(route('postulaciones.show', $postulacion), false);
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
            'fecha_inicio' => today(),
            'fecha_fin' => today()->addMonth(),
            'estatus' => 'Activa',
            'requisitos_especificos' => 'Título profesional.',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<int, string>  $paragraphs
     */
    private function createTaggedTemplateDocx(array $paragraphs): string
    {
        $word = new PhpWord;
        $section = $word->addSection();
        foreach ($paragraphs as $paragraph) {
            $textRun = $section->addTextRun();
            $parts = preg_split('/(\$\{[A-Za-z0-9_]+\})/', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($parts === false) {
                throw new \RuntimeException('No fue posible separar los campos de la plantilla DOCX de prueba.');
            }

            foreach ($parts as $part) {
                if (preg_match('/^\$\{([A-Za-z0-9_]+)\}$/', $part, $matches) === 1) {
                    $textRun->addText('${');
                    $textRun->addText($matches[1]);
                    $textRun->addText('}');
                } else {
                    $textRun->addText($part);
                }
            }
        }

        $temporaryDocxPath = tempnam(storage_path('app'), 'convocatoria-template-test-');
        if ($temporaryDocxPath === false) {
            throw new \RuntimeException('No fue posible preparar la plantilla DOCX de prueba.');
        }

        try {
            WordIOFactory::createWriter($word, 'Word2007')->save($temporaryDocxPath);
            $contents = file_get_contents($temporaryDocxPath);
            if ($contents === false) {
                throw new \RuntimeException('No fue posible leer la plantilla DOCX de prueba.');
            }

            return $contents;
        } finally {
            if (is_file($temporaryDocxPath) && ! unlink($temporaryDocxPath)) {
                throw new \RuntimeException('No fue posible eliminar la plantilla DOCX temporal de prueba.');
            }
        }
    }

    /**
     * @param  list<string>  $paragraphs
     */
    private function publishTaggedTemplate(string $type, string $filename, array $paragraphs): void
    {
        $path = 'convocatoria-plantillas/'.$filename;
        Storage::disk('local')->put($path, $this->createTaggedTemplateDocx($paragraphs));
        ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', $type)
            ->where('es_actual', true)
            ->update(['es_actual' => false]);
        ConvocatoriaPlantilla::query()->create([
            'tipo_concurso' => $type,
            'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
            'archivo_nombre' => $filename,
            'archivo_path' => $path,
            'es_actual' => true,
        ]);
    }

    private function createFilledDocxText(Convocatoria $convocatoria): string
    {
        $docxContents = app(ConvocatoriaDocxPdfGenerator::class)->createFilledDocx($convocatoria);
        $temporaryDocxPath = tempnam(storage_path('app'), 'convocatoria-docx-text-test-');
        if ($temporaryDocxPath === false) {
            throw new \RuntimeException('No fue posible preparar el DOCX temporal de prueba.');
        }

        try {
            if (file_put_contents($temporaryDocxPath, $docxContents) !== strlen($docxContents)) {
                throw new \RuntimeException('No fue posible guardar el DOCX temporal de prueba.');
            }

            $zip = new ZipArchive;
            if ($zip->open($temporaryDocxPath) !== true) {
                throw new \RuntimeException('No fue posible abrir el DOCX temporal de prueba.');
            }

            $documentXml = $zip->getFromName('word/document.xml');
            $zip->close();
            if ($documentXml === false) {
                throw new \RuntimeException('El DOCX de prueba no contiene el documento principal esperado.');
            }

            $document = new \DOMDocument;
            if (! $document->loadXML($documentXml)) {
                throw new \RuntimeException('No fue posible leer el texto del DOCX de prueba.');
            }

            return $document->textContent;
        } finally {
            if (is_file($temporaryDocxPath) && ! unlink($temporaryDocxPath)) {
                throw new \RuntimeException('No fue posible eliminar el DOCX temporal de prueba.');
            }
        }
    }
}
