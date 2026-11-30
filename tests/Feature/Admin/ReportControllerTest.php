<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrators_and_human_resources_can_download_annual_and_semester_pdfs(): void
    {
        $this->travelTo('2026-11-29 12:00:00');

        foreach ([User::ROLE_ADMIN, User::ROLE_HR] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user);

            $annualPdf = $this->get(route('admin.reports.annual'));
            $annualPdf->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringContainsString(
                'reporte-anual-2026.pdf',
                (string) $annualPdf->headers->get('content-disposition'),
            );
            $this->assertGreaterThan(
                0,
                preg_match_all('/\/Type\s*\/Page\b/', (string) $annualPdf->getContent()),
            );

            $semesterPdf = $this->get(route('admin.reports.semester'));
            $semesterPdf->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringContainsString(
                'reporte-semestral-2-2026.pdf',
                (string) $semesterPdf->headers->get('content-disposition'),
            );

            $firstSemesterPdf = $this->get(route('admin.reports.semester', [
                'year' => 2026,
                'semester' => 1,
            ]));
            $firstSemesterPdf->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringContainsString(
                'reporte-semestral-1-2026.pdf',
                (string) $firstSemesterPdf->headers->get('content-disposition'),
            );
        }
    }

    public function test_guests_and_non_administrative_roles_cannot_download_reports(): void
    {
        $this->get(route('admin.reports.annual'))->assertRedirect(route('login'));

        foreach ([User::ROLE_USER, User::ROLE_REVIEWER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));

            $this->get(route('admin.reports.annual'))->assertForbidden();
            $this->get(route('admin.reports.semester'))->assertForbidden();
        }
    }

    public function test_reports_reject_future_years_and_invalid_semesters(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        $humanResources = User::factory()->create(['role' => User::ROLE_HR]);

        $this->actingAs($humanResources)
            ->from(route('dashboard'))
            ->get(route('admin.reports.annual', ['year' => 2027]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('year');

        $this->from(route('dashboard'))
            ->get(route('admin.reports.semester', [
                'year' => 2026,
                'semester' => 3,
            ]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('semester');
    }
}
