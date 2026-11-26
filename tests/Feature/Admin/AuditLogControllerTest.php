<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Inconformidad;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_history_displays_evaluation_decisions_with_responsible_reviewer(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $applicant = User::factory()->create(['role' => User::ROLE_USER]);
        $details = [
            'postulacion_id' => 42,
            'convocatoria_id' => 7,
        ];

        AuditLog::record('postulacion.reviewed', $reviewer, $applicant, [
            ...$details,
            'estatus' => Postulacion::STATUS_REJECTED,
        ]);
        AuditLog::record('postulacion.final_result_recorded', $reviewer, $applicant, [
            ...$details,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'tipo_dictamen' => 'preliminar_no_beneficiado',
        ]);
        AuditLog::record('postulacion.definitive_result_recorded', $reviewer, $applicant, [
            ...$details,
            'resultado_final' => Postulacion::FINAL_STATUS_NOT_APPROVED,
            'tipo_dictamen' => 'definitivo_no_beneficiado_sin_inconformidad',
        ]);
        AuditLog::record('postulacion.inconformidad_resolved', $reviewer, $applicant, [
            ...$details,
            'decision' => Inconformidad::STATUS_PROCEDENTE,
            'resultado_definitivo' => Postulacion::FINAL_STATUS_APPROVED,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('Decisiones de evaluación, accesos y cambios')
            ->assertSee('Primer filtro: no aprobada')
            ->assertSee('Dictamen preliminar: no beneficiado')
            ->assertSee('Dictamen definitivo: no beneficiado')
            ->assertSee('Inconformidad: procedente; dictamen rectificado. Resultado definitivo: beneficiado')
            ->assertSee('Responsable: '.$reviewer->name)
            ->assertSee('Convocatoria #7')
            ->assertSee('Expediente #42');
    }
}
