<?php

namespace Tests\Feature\Admin;

use App\Models\ConvocatoriaPlantilla;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class ConvocatoriaPlantillaControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_human_resources_can_publish_docx_versions_and_download_them(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        Storage::fake('local');
        Storage::fake('onedrive_sync');

        foreach ([
            [User::ROLE_ADMIN, ConvocatoriaPlantilla::TYPE_OPEN],
            [User::ROLE_HR, ConvocatoriaPlantilla::TYPE_CLOSED],
        ] as [$role, $type]) {
            $publisher = User::factory()->create(['role' => $role]);
            $previousVersion = ConvocatoriaPlantilla::query()
                ->where('tipo_concurso', $type)
                ->where('es_actual', true)
                ->firstOrFail();

            $this->actingAs($publisher)
                ->post(route('admin.convocatoria-plantillas.store'), [
                    'tipo_concurso' => $type,
                    'documento' => $this->docxFile('formato.docx'),
                ])
                ->assertRedirect(route('admin.convocatoria-plantillas.index'));

            $publishedVersion = ConvocatoriaPlantilla::query()
                ->where('tipo_concurso', $type)
                ->where('origen', ConvocatoriaPlantilla::ORIGIN_UPLOAD)
                ->firstOrFail();

            $this->assertDatabaseHas('convocatoria_plantillas', [
                'id' => $previousVersion->id,
                'es_actual' => false,
            ]);
            $this->assertDatabaseHas('convocatoria_plantillas', [
                'id' => $publishedVersion->id,
                'es_actual' => true,
                'publicado_por' => $publisher->id,
                'archivo_nombre' => 'formato.docx',
            ]);
            $this->assertSame('onedrive_sync', $publishedVersion->storage_disk);
            Storage::disk('onedrive_sync')->assertExists($publishedVersion->archivo_path);

            $download = $this->get(route('admin.convocatoria-plantillas.docx', $publishedVersion));
            $download->assertOk();
            $this->assertStringContainsString(
                'plantilla-'.strtolower($type).'-2026-11.docx',
                (string) $download->headers->get('content-disposition'),
            );

            $pdf = $this->get(route('admin.convocatoria-plantillas.pdf', $publishedVersion));
            $pdf->assertOk()
                ->assertDownload('plantilla-'.strtolower($type).'-2026-11.pdf')
                ->assertHeader('content-type', 'application/pdf')
                ->assertHeader('x-content-type-options', 'nosniff');
            $pdfPath = $pdf->baseResponse->getFile()->getPathname();
            $contents = file_get_contents($pdfPath);
            $this->assertIsString($contents);
            $this->assertSame('%PDF-', substr($contents, 0, 5));
            if (! unlink($pdfPath)) {
                throw new \RuntimeException('No fue posible eliminar el PDF temporal de prueba.');
            }

            $response = $this->get(route('admin.convocatoria-plantillas.index'));
            $response
                ->assertOk()
                ->assertSee(route('admin.convocatoria-plantillas.open-word', $publishedVersion), false)
                ->assertSee(route('admin.convocatoria-plantillas.pdf', $publishedVersion), false);
        }

        $this->assertDatabaseCount('convocatoria_plantillas', 4);
    }

    public function test_current_system_templates_are_listed_without_sample_pdfs(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $response = $this->get(route('admin.convocatoria-plantillas.index'));
        $response
            ->assertOk()
            ->assertSee('Historial de plantillas')
            ->assertSee('name="tipo_concurso" value="Abierta"', false)
            ->assertSee('name="tipo_concurso" value="Cerrada"', false)
            ->assertSee('name="tipo_concurso" value="No docente"', false)
            ->assertSee('Plantilla de convocatorias No Docente')
            ->assertSee('todas las convocatorias no docentes, sean abiertas o cerradas')
            ->assertSee('<details data-template-history', false)
            ->assertDontSee('<details data-template-history open', false)
            ->assertSee('Plantilla anterior al historial')
            ->assertSee('data-office-upload-card', false)
            ->assertSee('Seleccionar plantilla DOCX')
            ->assertSee('PDF de muestra no disponible')
            ->assertSee('DOCX / PDF no disponibles')
            ->assertSee('Cómo preparar las plantillas')
            ->assertSee('Guía PDF pendiente de carga')
            ->assertSee('Variables DOCX disponibles')
            ->assertSee('${hora_inicio_m}', false)
            ->assertSee('${generales}', false)
            ->assertSee('${alternativa1}', false)
            ->assertSee('${alternativa2}', false)
            ->assertSee('${ur}', false)
            ->assertDontSee('${tipo_plaza}', false)
            ->assertSee('${diagonal}', false)
            ->assertSee('${jornada}', false)
            ->assertSee('${clave_o_grupo}', false)
            ->assertSee('${despensa_mensual}', false)
            ->assertSee('${dia_desierto}', false)
            ->assertSee('${fecha_inicio_dit}', false)
            ->assertSee('${fecha_fin_dit}', false)
            ->assertSee('${fecha_resultados_pre}', false)
            ->assertSee('${fecha_inconformidad}', false)
            ->assertSee('${hora_inicio_in}', false)
            ->assertSee('${hora_fin_in}', false)
            ->assertSee('${fecha_dictamen_def}', false)
            ->assertSee('Fecha de publicación o emisión en formato largo.');

        $this->assertSame(3, substr_count((string) $response->getContent(), 'data-async-page-update'));

        foreach ([ConvocatoriaPlantilla::TYPE_OPEN, ConvocatoriaPlantilla::TYPE_CLOSED] as $type) {
            $template = ConvocatoriaPlantilla::query()
                ->where('tipo_concurso', $type)
                ->where('origen', ConvocatoriaPlantilla::ORIGIN_SYSTEM)
                ->firstOrFail();
            $this->get(route('admin.convocatoria-plantillas.pdf', $template))
                ->assertNotFound();
        }
    }

    public function test_admin_can_publish_a_shared_non_teaching_template_for_open_and_closed_calls(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($administrator)
            ->post(route('admin.convocatoria-plantillas.store'), [
                'tipo_concurso' => ConvocatoriaPlantilla::TYPE_NON_TEACHING,
                'documento' => $this->docxFile('convocatoria-no-docente.docx'),
            ])
            ->assertRedirect(route('admin.convocatoria-plantillas.index'));

        $template = ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', ConvocatoriaPlantilla::TYPE_NON_TEACHING)
            ->where('origen', ConvocatoriaPlantilla::ORIGIN_UPLOAD)
            ->firstOrFail();

        $this->assertDatabaseHas('convocatoria_plantillas', [
            'id' => $template->id,
            'es_actual' => true,
            'publicado_por' => $administrator->id,
            'archivo_nombre' => 'convocatoria-no-docente.docx',
        ]);
        $this->assertSame('onedrive_sync', $template->storage_disk);
        Storage::disk('onedrive_sync')->assertExists($template->archivo_path);

        $this->get(route('admin.convocatoria-plantillas.index'))
            ->assertOk()
            ->assertSee('Convocatoria No Docente')
            ->assertSee('convocatoria-no-docente.docx');
    }

    public function test_uploaded_template_pdf_is_generated_from_the_full_docx_template(): void
    {
        Storage::fake('local');
        $templateContents = file_get_contents(resource_path('convocatorias/Convocatoria_Abierta_2026.docx'));
        $this->assertIsString($templateContents);
        $templatePath = 'convocatoria-plantillas/plantilla-con-logos.docx';
        Storage::disk('local')->put($templatePath, $templateContents);
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $plantilla = ConvocatoriaPlantilla::query()->create([
            'tipo_concurso' => ConvocatoriaPlantilla::TYPE_OPEN,
            'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
            'archivo_nombre' => 'Convocatoria_Abierta_2026.docx',
            'archivo_path' => $templatePath,
            'es_actual' => false,
            'publicado_por' => $administrator->id,
        ]);
        $downloadedPdfPath = null;
        $originalExecutionTimeLimit = (int) ini_get('max_execution_time');
        $this->assertTrue(set_time_limit(5));

        try {
            $response = $this->actingAs($administrator)
                ->get(route('admin.convocatoria-plantillas.pdf', $plantilla));
            $response->assertOk()
                ->assertHeader('content-type', 'application/pdf');
            $downloadedPdfPath = $response->baseResponse->getFile()->getPathname();
            $pdfContents = file_get_contents($downloadedPdfPath);
            $this->assertIsString($pdfContents);
            $this->assertSame('%PDF-', substr($pdfContents, 0, 5));
            $this->assertGreaterThan(100_000, strlen($pdfContents));
            $this->assertSame('5', ini_get('max_execution_time'));
        } finally {
            set_time_limit($originalExecutionTimeLimit);

            if ($downloadedPdfPath !== null && is_file($downloadedPdfPath) && ! unlink($downloadedPdfPath)) {
                throw new \RuntimeException('No fue posible eliminar el PDF temporal de prueba.');
            }
        }
    }

    public function test_template_history_is_collapsible_and_paginates_five_versions(): void
    {
        Storage::fake('local');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach (range(1, 6) as $version) {
            $template = ConvocatoriaPlantilla::query()->create([
                'tipo_concurso' => ConvocatoriaPlantilla::TYPE_OPEN,
                'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
                'archivo_nombre' => "plantilla-version-{$version}.docx",
                'archivo_path' => "convocatoria-plantillas/plantilla-version-{$version}.docx",
                'es_actual' => false,
                'publicado_por' => $administrator->id,
            ]);
            $template->forceFill(['created_at' => now()->addSeconds($version)])->save();
        }

        $this->actingAs($administrator)
            ->withSession(['status' => null])
            ->get(route('admin.convocatoria-plantillas.index'))
            ->assertOk()
            ->assertSee('plantilla-version-6.docx')
            ->assertSee('plantilla-version-2.docx')
            ->assertDontSee('plantilla-version-1.docx')
            ->assertDontSee('<details data-template-history open', false);

        $pageTwo = $this->get(route('admin.convocatoria-plantillas.index', ['page' => 2]));
        $pageTwo->assertOk()
            ->assertSee('plantilla-version-1.docx')
            ->assertDontSee('plantilla-version-2.docx');
    }

    public function test_deleting_template_versions_cleans_files_restores_previous_active_and_protects_system_templates(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($administrator);

        foreach (['plantilla-primera.docx', 'plantilla-segunda.docx'] as $filename) {
            $this->post(route('admin.convocatoria-plantillas.store'), [
                'tipo_concurso' => ConvocatoriaPlantilla::TYPE_OPEN,
                'documento' => $this->docxFile($filename),
            ])->assertRedirect(route('admin.convocatoria-plantillas.index'));
        }

        $versions = ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', ConvocatoriaPlantilla::TYPE_OPEN)
            ->where('origen', ConvocatoriaPlantilla::ORIGIN_UPLOAD)
            ->orderBy('id')
            ->get();
        $previousVersion = $versions->firstOrFail();
        $activeVersion = $versions->last();

        $managementPage = $this->get(route('admin.convocatoria-plantillas.index'));
        $managementPage->assertOk();
        $this->assertSame(5, substr_count((string) $managementPage->getContent(), 'data-async-page-update'));

        $this->delete(route('admin.convocatoria-plantillas.destroy', $previousVersion))
            ->assertRedirect(route('admin.convocatoria-plantillas.index'));

        $this->assertDatabaseMissing('convocatoria_plantillas', ['id' => $previousVersion->id]);
        $this->assertDatabaseHas('convocatoria_plantillas', [
            'id' => $activeVersion->id,
            'es_actual' => true,
        ]);
        Storage::disk('onedrive_sync')->assertMissing($previousVersion->archivo_path);

        $this->delete(route('admin.convocatoria-plantillas.destroy', $activeVersion))
            ->assertRedirect(route('admin.convocatoria-plantillas.index'));

        $systemTemplate = ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', ConvocatoriaPlantilla::TYPE_OPEN)
            ->where('origen', ConvocatoriaPlantilla::ORIGIN_SYSTEM)
            ->firstOrFail();
        $this->assertDatabaseHas('convocatoria_plantillas', [
            'id' => $systemTemplate->id,
            'es_actual' => true,
        ]);
        Storage::disk('onedrive_sync')->assertMissing($activeVersion->archivo_path);

        $this->delete(route('admin.convocatoria-plantillas.destroy', $systemTemplate))
            ->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 4);
    }

    public function test_template_upload_guide_downloads_as_a_private_pdf_when_available(): void
    {
        Storage::fake('local');
        Storage::fake('onedrive_sync');
        Storage::disk('local')->put('guias/plantillas-convocatoria.pdf', "%PDF-1.4\nGuía de plantillas");

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.convocatoria-plantillas.guide'));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('cache-control', 'no-store, private');
        $this->assertStringContainsString('guia-publicacion-plantillas.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_guests_and_non_administrative_roles_cannot_manage_or_download_templates(): void
    {
        $systemTemplate = ConvocatoriaPlantilla::query()
            ->where('origen', ConvocatoriaPlantilla::ORIGIN_SYSTEM)
            ->firstOrFail();
        $this->get(route('admin.convocatoria-plantillas.index'))
            ->assertRedirect(route('login'));
        $this->get(route('admin.convocatoria-plantillas.pdf', $systemTemplate))
            ->assertRedirect(route('login'));

        foreach ([User::ROLE_USER, User::ROLE_REVIEWER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));

            $this->get(route('admin.convocatoria-plantillas.index'))->assertForbidden();
            $this->post(route('admin.convocatoria-plantillas.store'), [])->assertForbidden();
            $this->get(route('admin.convocatoria-plantillas.pdf', $systemTemplate))->assertForbidden();
        }
    }

    public function test_upload_rejects_non_docx_and_invalid_docx_content(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        Storage::fake('local');

        $invalidFiles = [
            UploadedFile::fake()->create('plantilla.pdf', 20, 'application/pdf'),
            UploadedFile::fake()->create('plantilla.docx', 20, 'text/plain'),
            UploadedFile::fake()->create(
                'plantilla-grande.docx',
                20481,
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ),
        ];

        foreach ($invalidFiles as $file) {
            $this->from(route('admin.convocatoria-plantillas.index'))
                ->post(route('admin.convocatoria-plantillas.store'), [
                    'tipo_concurso' => ConvocatoriaPlantilla::TYPE_OPEN,
                    'documento' => $file,
                ])
                ->assertRedirect(route('admin.convocatoria-plantillas.index'))
                ->assertSessionHasErrors('documento');
        }

        $this->assertDatabaseCount('convocatoria_plantillas', 2);
        $this->assertSame([], Storage::disk('onedrive_sync')->allFiles('convocatoria-plantillas'));
    }

    private function docxFile(string $filename): UploadedFile
    {
        $word = new PhpWord;
        $word->addSection()->addText('Contenido de prueba de la plantilla.');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'plantilla-docx-');

        if ($temporaryPath === false) {
            throw new \RuntimeException('No fue posible crear el DOCX de prueba.');
        }

        try {
            IOFactory::createWriter($word, 'Word2007')->save($temporaryPath);
            $contents = file_get_contents($temporaryPath);
        } finally {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                throw new \RuntimeException('No fue posible eliminar el DOCX temporal de prueba.');
            }
        }

        if ($contents === false) {
            throw new \RuntimeException('No fue posible leer el DOCX de prueba.');
        }

        $file = UploadedFile::fake()->create(
            $filename,
            1,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        );

        if (file_put_contents($file->getPathname(), $contents) === false) {
            throw new \RuntimeException('No fue posible guardar el DOCX de prueba.');
        }

        return $file;
    }
}
