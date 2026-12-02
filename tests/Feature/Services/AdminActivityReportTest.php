<?php

namespace Tests\Feature\Services;

use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\AdminActivityReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminActivityReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_summarizes_registrations_and_postulations_within_a_period(): void
    {
        $this->travelTo('2026-03-15 12:00:00');

        $man = User::factory()->create([
            'name' => 'Ana Hombre',
            'role' => User::ROLE_USER,
            'sexo' => User::SEX_MAN,
        ]);
        $woman = User::factory()->create([
            'name' => 'Berta Mujer',
            'role' => User::ROLE_USER,
            'sexo' => User::SEX_WOMAN,
        ]);
        $unknownSex = User::factory()->create([
            'name' => 'Clara Sin dato',
            'role' => User::ROLE_USER,
            'sexo' => null,
        ]);
        User::factory()->create([
            'name' => 'Diana Sin postulaciones',
            'role' => User::ROLE_USER,
            'sexo' => User::SEX_WOMAN,
        ]);
        User::factory()->create(['role' => User::ROLE_ADMIN]);
        $historicalApplicant = User::factory()->create([
            'name' => 'Elena Histórica',
            'role' => User::ROLE_USER,
            'sexo' => User::SEX_WOMAN,
            'created_at' => '2025-12-31 12:00:00',
        ]);

        $openConvocatoria = $this->createConvocatoria('Convocatoria Docente', 'Abierta');
        $closedConvocatoria = $this->createConvocatoria('Convocatoria Cerrada', 'Cerrada');
        $emptyConvocatoria = $this->createConvocatoria('Convocatoria Docente sin postulantes', 'Abierta');
        $historicalConvocatoria = $this->createConvocatoria(
            'Convocatoria Histórica',
            'Cerrada',
            '2025-12-31 12:00:00',
        );
        $openConvocatoria->forceFill([
            'salario' => '24500.50',
            'detalles_especificos' => [
                'clave_presupuestal' => 'PR-001',
                'descripcion_plaza' => 'Profesor de matemáticas',
            ],
        ])->save();

        $this->createPostulacion($man, $openConvocatoria, '2026-07-31 23:59:59');
        $this->createPostulacion($woman, $openConvocatoria, '2026-01-01 00:00:00');
        $this->createPostulacion($man, $closedConvocatoria);
        $this->createPostulacion($unknownSex, $closedConvocatoria);
        $this->createPostulacion($historicalApplicant, $historicalConvocatoria);
        $this->createPostulacion($man, $historicalConvocatoria, '2025-12-31 12:00:00');

        $report = app(AdminActivityReport::class)->forPeriod(
            Carbon::parse('2026-01-01 00:00:00'),
            Carbon::parse('2026-07-31 23:59:59.999999'),
        );

        $this->assertSame(5, $report['usersRegisteredCount']);
        $this->assertSame(2, $report['openConvocatoriasCount']);
        $this->assertSame(1, $report['closedConvocatoriasCount']);
        $this->assertSame(5, $report['applicationsCount']);

        $applicants = collect($report['applicationsByUser'])->keyBy('userName');
        $this->assertSame(2, $applicants['Ana Hombre']['totalConvocatorias']);
        $this->assertSame(1, $applicants['Berta Mujer']['totalConvocatorias']);
        $this->assertSame(0, $applicants['Diana Sin postulaciones']['totalConvocatorias']);
        $this->assertSame(
            ['Convocatoria Cerrada', 'Convocatoria Docente'],
            $applicants['Ana Hombre']['convocatorias'],
        );

        $convocatorias = collect($report['applicationsByConvocatoria'])->keyBy('titulo');
        $this->assertSame([
            'titulo' => 'Convocatoria Docente',
            'tipoConcurso' => 'Abierta',
            'clavePresupuestal' => 'PR-001',
            'descripcionPlaza' => 'Profesor de matemáticas',
            'salario' => '24500.50',
            'totalPostulantes' => 2,
            'hombres' => 1,
            'mujeres' => 1,
            'sinDato' => 0,
        ], $convocatorias['Convocatoria Docente']);
        $this->assertSame(1, $convocatorias['Convocatoria Cerrada']['sinDato']);
        $this->assertSame(0, $convocatorias['Convocatoria Docente sin postulantes']['totalPostulantes']);
        $this->assertSame(1, $convocatorias['Convocatoria Histórica']['totalPostulantes']);
    }

    public function test_pdf_view_renders_budget_key_description_and_salary_for_each_convocatoria(): void
    {
        $html = view('admin.reports.pdf', [
            'periodType' => 'semestral',
            'periodLabel' => 'Primer semestre 2026',
            'periodStart' => Carbon::parse('2026-01-01'),
            'periodEnd' => Carbon::parse('2026-07-31'),
            'usersRegisteredCount' => 1,
            'openConvocatoriasCount' => 1,
            'closedConvocatoriasCount' => 0,
            'applicationsCount' => 1,
            'applicationsByUser' => [],
            'applicationsByConvocatoria' => [[
                'titulo' => 'Convocatoria docente',
                'tipoConcurso' => 'Abierta',
                'clavePresupuestal' => 'PR-001',
                'descripcionPlaza' => 'Profesor de matemáticas',
                'salario' => '24500.50',
                'totalPostulantes' => 1,
                'hombres' => 1,
                'mujeres' => 0,
                'sinDato' => 0,
            ]],
        ])->render();

        $this->assertStringContainsString('Clave presupuestal', $html);
        $this->assertStringContainsString('PR-001', $html);
        $this->assertStringContainsString('Profesor de matemáticas', $html);
        $this->assertStringContainsString('$24,500.50', $html);
    }

    private function createConvocatoria(
        string $title,
        string $type,
        string $createdAt = '2026-03-15 12:00:00',
    ): Convocatoria {
        $convocatoria = Convocatoria::query()->create([
            'titulo' => $title,
            'tipo_concurso' => $type,
            'tipo_personal' => 'Docente',
            'categoria_nivel' => 'Profesor Asociado',
            'plaza_disponible' => '1 plaza',
            'jornada_horario' => 'Tiempo completo',
            'fecha_inicio' => '2026-03-15',
            'fecha_fin' => '2026-04-15',
            'estatus' => 'Activa',
        ]);
        $convocatoria->forceFill(['created_at' => Carbon::parse($createdAt)])->saveQuietly();

        return $convocatoria;
    }

    private function createPostulacion(
        User $user,
        Convocatoria $convocatoria,
        string $createdAt = '2026-03-15 12:00:00',
    ): Postulacion {
        $postulacion = Postulacion::query()->create([
            'convocatoria_id' => $convocatoria->id,
            'user_id' => $user->id,
            'estatus' => Postulacion::STATUS_PENDING,
        ]);
        $postulacion->forceFill(['created_at' => Carbon::parse($createdAt)])->saveQuietly();

        return $postulacion;
    }
}
