<?php

namespace Tests\Feature\Admin;

use App\Models\Convocatoria;
use App\Models\ConvocatoriaExcel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConvocatoriaExcelControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_human_resources_can_publish_versioned_excel_files(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $humanResources = User::factory()->create(['role' => User::ROLE_HR]);
        $convocatoria = $this->createConvocatoria();

        $this->actingAs($admin)
            ->get(route('admin.convocatorias.excels.index', $convocatoria))
            ->assertOk()
            ->assertSee('Información salarial por plaza')
            ->assertSee('Información de plazas');

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.excels.store', $convocatoria), [
                'archivo_salarios' => $this->excelFile('salarios-inicial.xlsx'),
                'archivo_plazas' => $this->excelFile('plazas.xlsx'),
            ])
            ->assertRedirect(route('admin.convocatorias.excels.index', $convocatoria));

        $this->actingAs($humanResources)
            ->post(route('admin.convocatorias.excels.store', $convocatoria), [
                'archivo_salarios' => $this->excelFile('salarios-actualizados.xls'),
            ])
            ->assertRedirect(route('admin.convocatorias.excels.index', $convocatoria));

        $files = ConvocatoriaExcel::query()->orderBy('id')->get();
        $this->assertCount(3, $files);
        $this->assertFalse($files[0]->es_actual);
        $this->assertTrue($files[1]->es_actual);
        $this->assertTrue($files[2]->es_actual);
        $this->assertSame(User::ROLE_ADMIN, $files[0]->publicador->role);
        $this->assertSame(User::ROLE_HR, $files[2]->publicador->role);

        foreach ($files as $file) {
            Storage::disk('local')->assertExists($file->ruta_archivo);
        }

        $this->actingAs($humanResources)
            ->get(route('admin.convocatorias.excels.download', [$convocatoria, $files[2]]))
            ->assertOk()
            ->assertDownload('convocatoria-'.$convocatoria->id.'-salarios-'.now()->format('Y-m').'.xls')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_non_administrative_roles_cannot_view_or_download_excel_files(): void
    {
        $convocatoria = $this->createConvocatoria();
        $document = ConvocatoriaExcel::create([
            'convocatoria_id' => $convocatoria->id,
            'tipo' => ConvocatoriaExcel::TYPE_SALARIES,
            'nombre_archivo' => 'confidencial.xlsx',
            'ruta_archivo' => 'convocatoria-excels/confidencial.xlsx',
            'es_actual' => true,
        ]);
        Storage::fake('local');
        Storage::disk('local')->put($document->ruta_archivo, 'private spreadsheet');

        foreach ([User::ROLE_USER, User::ROLE_REVIEWER] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('admin.convocatorias.excels.index', $convocatoria))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('admin.convocatorias.excels.download', [$convocatoria, $document]))
                ->assertForbidden();
        }
    }

    public function test_upload_requires_at_least_one_valid_excel_file(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria();

        $this->actingAs($admin)
            ->from(route('admin.convocatorias.excels.index', $convocatoria))
            ->post(route('admin.convocatorias.excels.store', $convocatoria))
            ->assertSessionHasErrors('archivos');

        $this->actingAs($admin)
            ->from(route('admin.convocatorias.excels.index', $convocatoria))
            ->post(route('admin.convocatorias.excels.store', $convocatoria), [
                'archivo_salarios' => UploadedFile::fake()->create('salarios.pdf', 20, 'application/pdf'),
            ])
            ->assertSessionHasErrors('archivo_salarios');

        $this->assertDatabaseCount('convocatoria_excels', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_public_convocatoria_does_not_expose_private_excel_documents(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria();

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.excels.store', $convocatoria), [
                'archivo_salarios' => $this->excelFile('confidential-salary.xlsx'),
            ])
            ->assertRedirect();

        $this->get(route('convocatorias.show', $convocatoria))
            ->assertOk()
            ->assertDontSee('confidential-salary.xlsx')
            ->assertDontSee(route('admin.convocatorias.excels.download', [
                $convocatoria,
                ConvocatoriaExcel::query()->firstOrFail(),
            ]));
    }

    public function test_convocatoria_deletion_removes_its_private_excel_files(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $convocatoria = $this->createConvocatoria();

        $this->actingAs($admin)
            ->post(route('admin.convocatorias.excels.store', $convocatoria), [
                'archivo_plazas' => $this->excelFile('plazas.xlsx'),
            ])
            ->assertRedirect();

        $document = ConvocatoriaExcel::query()->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('admin.convocatorias.destroy', $convocatoria))
            ->assertRedirect(route('admin.convocatorias.index'));

        $this->assertDatabaseMissing('convocatorias', ['id' => $convocatoria->id]);
        $this->assertDatabaseMissing('convocatoria_excels', ['id' => $document->id]);
        Storage::disk('local')->assertMissing($document->ruta_archivo);
    }

    private function createConvocatoria(): Convocatoria
    {
        return Convocatoria::create([
            'titulo' => 'Convocatoria de prueba',
            'tipo_concurso' => 'Abierta',
            'tipo_personal' => 'Docente',
            'categoria_nivel' => 'Nivel 17',
            'plaza_disponible' => '1 plaza',
            'jornada_horario' => 'Tiempo completo',
            'fecha_inicio' => today()->toDateString(),
            'fecha_fin' => today()->addDays(10)->toDateString(),
            'estatus' => 'Activa',
        ]);
    }

    private function excelFile(string $filename): UploadedFile
    {
        $mimeType = str_ends_with($filename, '.xls')
            ? 'application/vnd.ms-excel'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return UploadedFile::fake()->create($filename, 100, $mimeType);
    }
}
