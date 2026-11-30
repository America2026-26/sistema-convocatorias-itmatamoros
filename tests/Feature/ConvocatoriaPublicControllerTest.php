<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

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

    #[DataProvider('docentePdfVariants')]
    public function test_published_docente_convocatorias_download_a_valid_pdf(
        string $tipoConcurso,
        array $details,
    ): void {
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => $tipoConcurso,
            'detalles_especificos' => $details,
        ]);

        $response = $this->get(route('convocatorias.pdf', $convocatoria));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame('%PDF-', substr((string) $response->getContent(), 0, 5));
    }

    public static function docentePdfVariants(): array
    {
        return [
            'concurso abierto' => [
                'Abierta',
                [
                    'numero_convocatoria' => 'DOC-001',
                    'instituto' => 'Instituto de prueba',
                    'plazas_seleccionadas' => ['E3817'],
                    'area_conocimiento' => 'Ciencias Exactas e Ingenierías',
                    'area_materia' => 'Matemáticas',
                    'asignaturas' => ['Álgebra'],
                    'pruebas_evaluacion' => ['Interrogatorio sobre la materia'],
                ],
            ],
            'concurso cerrado' => [
                'Cerrada',
                [
                    'numero_convocatoria' => 'DOC-002',
                    'instituto' => 'Instituto de prueba',
                    'procesos_cerrados' => ['promocion', 'compactacion'],
                    'categoria_actual' => 'Profesor Asociado',
                    'categoria_aspirada' => 'Profesor Titular',
                    'plazas_seleccionadas' => ['E3817'],
                ],
            ],
        ];
    }

    public function test_draft_convocatorias_are_hidden_and_closed_non_docente_convocatorias_download_pdf(): void
    {
        $draft = $this->createConvocatoria(['estatus' => 'Borrador']);
        $closedNonDocente = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'grupo_puesto' => 'Administrativo',
                'categoria_vacante' => 'Nivel 4',
                'factor_aptitud' => 'Evaluación de aptitud.',
                'factor_conocimientos' => 'Cursos internos acreditados.',
                'factor_disciplina' => 'Historial disciplinario.',
                'factor_puntualidad' => 'Registro de puntualidad.',
            ],
        ]);

        $this->get(route('convocatorias.pdf', $draft))->assertNotFound();

        $response = $this->get(route('convocatorias.pdf', $closedNonDocente));
        $pdf = (string) $response->getContent();

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame(7, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
    }

    public function test_closed_non_docente_detail_uses_the_paginated_template_and_pdf_link(): void
    {
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'numero_convocatoria' => 'ND-CERRADA-01',
                'grupo_puesto' => 'Administrativo',
                'categoria_vacante' => 'Nivel 4',
                'antiguedad_minima_meses' => 6,
                'factor_aptitud' => 'Evaluación de aptitud.',
            ],
        ]);

        $response = $this->get(route('convocatorias.show', $convocatoria));
        $html = (string) $response->getContent();

        $response->assertOk()
            ->assertSee('Navegación por páginas de la convocatoria cerrada')
            ->assertSee('Convocatoria No docente N°')
            ->assertSee('ND-CERRADA-01')
            ->assertSee('GRUPO DEL PUESTO')
            ->assertSee('Factor de aptitud')
            ->assertSee('Anexo 2.- Documentación requerida para el personal no docente.')
            ->assertSee('Descargar convocatoria en PDF')
            ->assertSee(route('convocatorias.pdf', $convocatoria), false)
            ->assertDontSee('TABLA DE PROMOCIONES EN CONVOCATORIA CERRADA PARA PERSONAL DOCENTE')
            ->assertDontSee('E3XXX')
            ->assertDontSee('Aquí incluir el texto');
        $this->assertSame(7, substr_count($html, 'class="page"'));
    }

    public function test_closed_docente_detail_uses_the_reference_template_with_dynamic_data(): void
    {
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'numero_convocatoria' => 'DOC-CERRADA-02',
                'instituto' => 'Instituto Tecnológico de Prueba',
                'clave_presupuestal' => 'E3817',
                'descripcion_plaza' => 'Profesor de carrera',
                'categoria_aspirada' => 'Profesor Titular',
                'requisitos_reglamentarios' => 'Cumplir los requisitos de la categoría.',
            ],
        ]);

        $response = $this->get(route('convocatorias.show', $convocatoria));
        $html = (string) $response->getContent();

        $response->assertOk()
            ->assertSee('Navegación por páginas de la convocatoria cerrada')
            ->assertSee('DOC-CERRADA-02')
            ->assertSee('Instituto Tecnológico de Prueba')
            ->assertSee('E3817')
            ->assertSee('Profesor Titular')
            ->assertSee('Cumplir los requisitos de la categoría.')
            ->assertSee('I. Reglamentarios:')
            ->assertSee('Aquí incluir el texto de equidad de género sobre no pedir exámenes etc.')
            ->assertSee('images/convocatorias/encabezado-educacion-tecnm.png')
            ->assertSee(route('convocatorias.pdf', $convocatoria), false)
            ->assertDontSee('E3XXX')
            ->assertDontSee('XXX,XX');
        $this->assertSame(7, substr_count($html, 'class="page"'));
    }

    public function test_open_non_docente_pdf_uses_the_open_template_and_includes_position_requirements(): void
    {
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Abierta',
            'categoria_nivel' => 'Nivel administrativo 6',
            'plaza_disponible' => 2,
            'jornada_horario' => 'Lunes a viernes, 08:00 a 16:00',
            'salario' => 18500,
            'requisitos_especificos' => 'Disponibilidad para viajar.',
            'detalles_especificos' => [
                'numero_convocatoria' => 'ND-ABIERTA-01',
                'instituto' => 'Instituto Tecnológico de Prueba',
                'grupo_puesto' => 'Administrativo',
                'categoria_nivel' => 'Nivel administrativo 6',
                'plazas_disponibles' => 2,
                'salario' => '18500.00',
                'jornada_horario' => 'Lunes a viernes, 08:00 a 16:00',
                'adscripcion' => 'Departamento de Recursos Humanos',
                'escolaridad_minima' => 'Licenciatura terminada',
                'competencias' => 'Manejo de expedientes y paquetería de oficina',
                'requisitos_ingreso' => 'Cumplir con el reglamento institucional',
            ],
        ]);

        $html = view('convocatorias.pdf-abierta', [
            'convocatoria' => $convocatoria,
            'details' => $convocatoria->detalles_especificos,
            'documentRequirements' => $convocatoria->applicantDocumentRequirements(),
        ])->render();

        $this->assertSame(7, substr_count($html, '<section class="page">'));
        $this->assertStringContainsString('Convocatoria No Docente N° ND-ABIERTA-01', $html);
        $this->assertStringContainsString('Grupo del puesto', $html);
        $this->assertStringContainsString('Administrativo', $html);
        $this->assertStringContainsString('Licenciatura terminada', $html);
        $this->assertStringContainsString('Manejo de expedientes y paquetería de oficina', $html);
        $this->assertStringContainsString('Solicitud de empleo o Curriculum Vitae en PDF', $html);
        $this->assertStringNotContainsString('Anexo 2. Actividades realizadas', $html);
        $this->assertStringNotContainsString('Artículo 129', $html);
    }

    public function test_open_non_docente_convocatoria_can_download_its_seven_page_pdf(): void
    {
        $convocatoria = $this->createConvocatoria([
            'tipo_personal' => 'No docente',
            'tipo_concurso' => 'Abierta',
            'detalles_especificos' => [
                'grupo_puesto' => 'Servicios generales',
                'categoria_nivel' => 'Nivel 4',
                'escolaridad_minima' => 'Bachillerato',
                'competencias' => 'Atención al público',
                'requisitos_ingreso' => 'Disponibilidad de horario',
            ],
        ]);

        $response = $this->get(route('convocatorias.pdf', $convocatoria));
        $pdf = (string) $response->getContent();

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame(7, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
    }

    public function test_open_non_docente_detail_uses_the_open_template_and_shows_the_pdf_download_link(): void
    {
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
            ->assertSee('Navegación por páginas de la convocatoria')
            ->assertSee('Convocatoria No Docente N° ND-WEB-01')
            ->assertSee('Grupo del puesto')
            ->assertSee('Bachillerato')
            ->assertSee('Atención al público')
            ->assertSee('Disponibilidad para rolar turnos.')
            ->assertSee('Solicitud de empleo o Curriculum Vitae en PDF')
            ->assertDontSee('Artículo 129')
            ->assertDontSee('Anexo 2. Actividades realizadas');
    }

    public function test_open_pdf_uses_its_academic_needs_template(): void
    {
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => 'Abierta',
            'detalles_especificos' => [
                'instituto' => 'Instituto de prueba',
                'numero_convocatoria' => 'DOC-ABIERTA-01',
                'fecha_emision' => '2026-11-27',
                'area_materia' => 'Matemáticas aplicadas',
                'perfil_academico' => 'Maestría en matemáticas.',
            ],
        ]);

        $html = view('convocatorias.pdf-abierta', [
            'convocatoria' => $convocatoria,
            'details' => $convocatoria->detalles_especificos,
            'documentRequirements' => $convocatoria->applicantDocumentRequirements(),
        ])->render();

        $this->assertSame(7, substr_count($html, '<section class="page">'));
        $this->assertStringContainsString('images/convocatorias/encabezado-completo-pdf.png', $html);
        $this->assertStringContainsString('Convocatoria Docente N° DOC-ABIERTA-01', $html);
        $this->assertStringContainsString('DOC-ABIERTA-01', $html);
        $this->assertStringContainsString('27 de noviembre de 2026', $html);
        $this->assertStringContainsString('Matemáticas aplicadas', $html);
        $this->assertStringContainsString('Maestría en matemáticas.', $html);
    }

    public function test_open_pdf_download_renders_seven_letter_pages(): void
    {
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
        $pdf = (string) $response->getContent();

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame(7, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
    }

    public function test_closed_pdf_uses_its_promotion_template(): void
    {
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => 'Cerrada',
            'detalles_especificos' => [
                'instituto' => 'Instituto de prueba',
                'numero_convocatoria' => 'DOC-CERRADA-01',
                'categoria_actual' => 'Profesor Asociado',
                'categoria_aspirada' => 'Profesor Titular',
                'clave_presupuestal' => 'CP-2026-01',
            ],
        ]);

        $response = $this->get(route('convocatorias.pdf', $convocatoria));
        $pdf = (string) $response->getContent();

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame(7, preg_match_all('/\/Type\s*\/Page\b/', $pdf));

        $html = view('convocatorias.pdfCerrada', [
            'convocatoria' => $convocatoria,
            'details' => $convocatoria->detalles_especificos,
            'documentRequirements' => $convocatoria->applicantDocumentRequirements(),
            'pdfMode' => true,
        ])->render();

        $this->assertStringContainsString('CONVOCATORIA CERRADA', $html);
        $this->assertStringContainsString('CP-2026-01', $html);
        $this->assertStringContainsString('Profesor Titular', $html);
        $this->assertSame(7, substr_count($html, 'class="page"'));
        $this->assertStringNotContainsString('FICTISIO', $html);
    }

    public function test_open_docente_detail_uses_the_official_web_template_and_shows_its_logos(): void
    {
        $convocatoria = $this->createConvocatoria([
            'tipo_concurso' => 'Abierta',
            'detalles_especificos' => [
                'numero_convocatoria' => 'DOC-ABIERTA-01',
                'lugar_emision' => 'Matamoros, Tamaulipas',
                'fecha_emision' => '2026-11-27',
                'instituto' => 'Instituto Tecnológico de Matamoros',
                'clave_presupuestal' => '14 OX E3617 00.0 XXXXXX',
                'descripcion_plaza' => 'Profesor de carrera en Matemáticas',
                'categoria_nivel' => 'Profesor Asociado',
                'plazas_seleccionadas' => ['E3617'],
                'plazas_disponibles' => 1,
                'horas' => '20',
                'salario' => '18000.00',
                'area_conocimiento' => 'Arte, Arquitectura y Diseño',
                'area_materia' => 'Matemáticas',
                'asignaturas' => ['Álgebra'],
                'jornada_dias' => 'Lunes a viernes',
                'horario_laboral' => '08:00 a 16:00',
                'perfil_academico' => 'Maestría en Matemáticas.',
                'pruebas_evaluacion' => ['Interrogatorio sobre la materia'],
            ],
        ]);

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertSee('Subsecretaría de Educación Superior')
            ->assertSee('Convocatoria Docente N° DOC-ABIERTA-01')
            ->assertSee('Clave presupuestal de la plaza')
            ->assertSee('14 OX E3617 00.0 XXXXXX')
            ->assertSee('Profesor de carrera en Matemáticas')
            ->assertSee('encabezado-educacion-tecnm.png')
            ->assertSee('margarita-maza-2026.png')
            ->assertSee('Arte, Arquitectura y Diseño')
            ->assertSee('Ciencias Biológicas y Agropecuarias')
            ->assertSee('Condiciones generales para el proceso')
            ->assertSee('Periodos de convocatoria, trámites e inconformidades')
            ->assertSee('Dictamen Definitivo')
            ->assertSee('Resultados')
            ->assertSee('Anexo 1. Consideraciones para el procedimiento en la estructura de la convocatoria')
            ->assertSee('Anexo 2. Actividades realizadas en los Institutos Tecnológicos consideradas como experiencia profesional')
            ->assertSee('Diseño de software')
            ->assertSee('Responsable de la revisión de prácticas profesionales')
            ->assertSee('Excelencia en Educación Tecnológica')
            ->assertSee('Página 7 de 7')
            ->assertSee('Navegación por páginas de la convocatoria');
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

    #[DataProvider('publicPresentationVariants')]
    public function test_home_and_detail_show_all_variant_information_and_required_documents(
        string $tipoPersonal,
        string $tipoConcurso,
        array $details,
        array $visibleText,
        array $visibleDocuments,
    ): void {
        $convocatoria = $this->createConvocatoria([
            'titulo' => 'Convocatoria con requisitos completos',
            'tipo_personal' => $tipoPersonal,
            'tipo_concurso' => $tipoConcurso,
            'requisitos_especificos' => 'Información adicional publicada.',
            'detalles_especificos' => $details,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee($convocatoria->titulo);

        $response = $this->get(route('convocatorias.show', $convocatoria));
        $response->assertOk()
            ->assertSee($convocatoria->titulo)
            ->assertSee('Información adicional publicada.');

        foreach ($visibleText as $text) {
            $response->assertSee($text);
        }

        foreach ($visibleDocuments as $document) {
            $response->assertSee($document);
        }
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, list<string>, list<string>}>
     */
    public static function publicPresentationVariants(): array
    {
        return [
            'docente abierta' => [
                'Docente',
                'Abierta',
                [
                    'categoria_nivel' => 'Profesor Asociado',
                    'plazas_seleccionadas' => ['E3617'],
                    'plazas_disponibles' => 2,
                    'jornada_horario' => 'Tiempo completo',
                    'salario' => '18000.00',
                    'area_materia' => 'Álgebra',
                    'perfil_academico' => 'Doctorado en Matemáticas.',
                    'pruebas_evaluacion' => ['Interrogatorio'],
                    'documentacion_obligatoria' => 'Acreditación de experiencia.',
                ],
                ['Plazas de la convocatoria', 'E3617', 'Nivel 17', '½ Tiempo', 'Disciplina del área de conocimiento', 'Álgebra', 'Doctorado en Matemáticas.', 'Interrogatorio', 'Acreditación de experiencia.'],
                ['Currículum Vitae documentado en PDF', 'Debe incluir constancias de experiencia docente y profesional.', 'Cédula profesional en PDF'],
            ],
            'docente cerrada' => [
                'Docente',
                'Cerrada',
                [
                    'categoria_actual' => 'Profesor Asociado',
                    'categoria_aspirada' => 'Profesor Titular',
                    'plazas_seleccionadas' => ['E3815'],
                    'fecha_evaluacion' => '2026-12-10',
                    'antiguedad_minima_meses' => 12,
                    'constancias_merito' => 'Constancias de publicaciones recientes.',
                    'comision_dictaminadora' => 'Comisión académica institucional',
                ],
                ['Plazas de la convocatoria', 'E3815', 'Nivel 15', 'Tiempo Completo', 'Categoría aspirada', 'Profesor Titular', 'Categoría actual', 'Profesor Asociado', 'Fecha de evaluación', '12 meses', 'Constancias de publicaciones recientes.'],
                ['Constancia de antigüedad definitiva en PDF', 'al menos un año de servicio ininterrumpido', 'Evaluaciones del desempeño docente en PDF'],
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
                ['Grupo del puesto', 'Departamento de Sistemas', 'Escolaridad mínima', 'Mantenimiento y redes.', 'Cumplir el reglamento institucional.'],
                ['Solicitud de empleo o Curriculum Vitae en PDF', 'Adjunte ambos documentos en un solo archivo PDF.', 'Certificado médico general en PDF'],
            ],
            'no docente cerrada' => [
                'No docente',
                'Cerrada',
                [
                    'grupo_puesto' => 'Administrativo',
                    'categoria_vacante' => 'Nivel 4',
                    'fecha_aplicacion_factores' => '2026-12-10',
                    'antiguedad_minima_meses' => 6,
                    'factor_aptitud' => 'Evaluación de aptitud.',
                    'factor_conocimientos' => 'Cursos internos acreditados.',
                    'factor_disciplina' => 'Historial disciplinario.',
                    'factor_puntualidad' => 'Registro de puntualidad.',
                ],
                ['Grupo del puesto', 'Categoría de la vacante', '6 meses', 'Cursos internos acreditados.', 'Historial disciplinario.', 'Registro de puntualidad.'],
                ['Constancia de base y antigüedad en PDF', 'mínimo de seis meses de base', 'Constancia de historial laboral o expediente en PDF'],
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
            'fecha_inicio' => today(),
            'fecha_fin' => today()->addMonth(),
            'estatus' => 'Activa',
            'requisitos_especificos' => 'Título profesional.',
            ...$overrides,
        ]);
    }
}
