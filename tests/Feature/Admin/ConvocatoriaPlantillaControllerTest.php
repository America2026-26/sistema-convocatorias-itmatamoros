<?php

namespace Tests\Feature\Admin;

use App\Models\ConvocatoriaPlantilla;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConvocatoriaPlantillaControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_human_resources_can_publish_docx_versions_and_download_them(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        Storage::fake('local');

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
                    'documento' => UploadedFile::fake()->create(
                        'formato.docx',
                        30,
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    ),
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
            Storage::disk('local')->assertExists($publishedVersion->archivo_path);

            $download = $this->get(route('admin.convocatoria-plantillas.docx', $publishedVersion));
            $download->assertOk();
            $this->assertStringContainsString(
                'plantilla-'.strtolower($type).'-2026-11.docx',
                (string) $download->headers->get('content-disposition'),
            );

            $this->get(route('admin.convocatoria-plantillas.pdf', $publishedVersion))
                ->assertNotFound();
        }

        $this->assertDatabaseCount('convocatoria_plantillas', 4);
    }

    public function test_current_system_templates_are_listed_and_available_as_pdfs(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $this->get(route('admin.convocatoria-plantillas.index'))
            ->assertOk()
            ->assertSee('Historial de plantillas')
            ->assertSee('Plantilla anterior al historial')
            ->assertSee('DOCX no disponible');

        foreach (ConvocatoriaPlantilla::TYPES as $type) {
            $template = ConvocatoriaPlantilla::query()
                ->where('tipo_concurso', $type)
                ->where('origen', ConvocatoriaPlantilla::ORIGIN_SYSTEM)
                ->firstOrFail();
            $response = $this->get(route('admin.convocatoria-plantillas.pdf', $template));

            $response->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('content-type'));
            $this->assertStringContainsString('%PDF', $response->getContent());
        }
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
        $this->assertSame([], Storage::disk('local')->allFiles('convocatoria-plantillas'));
    }
}
