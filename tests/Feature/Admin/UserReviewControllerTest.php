<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserReviewControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_human_resources_can_review_pending_accounts_but_rejections_are_final(): void
    {
        $account = User::factory()->create([
            'name' => '<script>alert("account")</script>',
            'email' => 'applicant@example.com',
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABCD001231XYZ',
            'diagonal' => 'DIA-001',
            'tipo_usuario' => 'aspirante_docente',
        ]);
        $account->forceFill(['account_status' => User::ACCOUNT_STATUS_PENDING])->save();
        $humanResources = User::factory()->create(['role' => User::ROLE_HR]);

        $this->actingAs($humanResources)
            ->get(route('admin.users.reviews.index'))
            ->assertOk()
            ->assertSeeText($account->email)
            ->assertSeeText($account->curp)
            ->assertSeeText($account->rfc)
            ->assertSeeText($account->diagonal)
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("account")</script>', false);

        $this->patch(route('admin.users.reviews.update', $account), [
            'account_status' => User::ACCOUNT_STATUS_REJECTED,
        ])->assertRedirect(route('admin.users.reviews.index'));

        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'account_status' => User::ACCOUNT_STATUS_REJECTED,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $humanResources->id,
            'user_id' => $account->id,
            'event' => 'user.rejected',
        ]);

        $pendingAccount = User::factory()->create([
            'email' => 'pending@example.com',
        ]);
        $pendingAccount->forceFill(['account_status' => User::ACCOUNT_STATUS_PENDING])->save();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.users.reviews.index'))
            ->assertOk()
            ->assertSeeText($pendingAccount->email)
            ->assertDontSeeText($account->email);

        $this->patch(route('admin.users.reviews.update', $account), [
            'account_status' => User::ACCOUNT_STATUS_APPROVED,
        ])->assertNotFound();

        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'account_status' => User::ACCOUNT_STATUS_REJECTED,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'user_id' => $account->id,
            'event' => 'user.approved',
        ]);

        $this->patch(route('admin.users.reviews.update', $pendingAccount), [
            'account_status' => User::ACCOUNT_STATUS_APPROVED,
        ])->assertRedirect(route('admin.users.reviews.index'));

        $this->assertDatabaseHas('users', [
            'id' => $pendingAccount->id,
            'account_status' => User::ACCOUNT_STATUS_APPROVED,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'user_id' => $pendingAccount->id,
            'event' => 'user.approved',
        ]);
    }

    public function test_only_administrators_and_human_resources_can_review_applicants(): void
    {
        $account = User::factory()->create();
        $account->forceFill(['account_status' => User::ACCOUNT_STATUS_PENDING])->save();

        $this->get(route('admin.users.reviews.index'))
            ->assertRedirect(route('login'));

        foreach ([User::ROLE_USER, User::ROLE_REVIEWER] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('admin.users.reviews.index'))
                ->assertForbidden();

            $this->patch(route('admin.users.reviews.update', $account), [
                'account_status' => User::ACCOUNT_STATUS_APPROVED,
            ])->assertForbidden();
        }
    }

    public function test_review_rejects_invalid_status_and_non_applicant_targets(): void
    {
        $humanResources = User::factory()->create(['role' => User::ROLE_HR]);
        $pendingApplicant = User::factory()->create();
        $pendingApplicant->forceFill(['account_status' => User::ACCOUNT_STATUS_PENDING])->save();
        $adminAccount = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($humanResources)
            ->from(route('admin.users.reviews.index'))
            ->patch(route('admin.users.reviews.update', $pendingApplicant), [
                'account_status' => User::ROLE_ADMIN,
            ])
            ->assertRedirect(route('admin.users.reviews.index'))
            ->assertSessionHasErrors('account_status');

        $this->patch(route('admin.users.reviews.update', $adminAccount), [
            'account_status' => User::ACCOUNT_STATUS_APPROVED,
        ])->assertNotFound();

        $this->assertDatabaseHas('users', [
            'id' => $pendingApplicant->id,
            'account_status' => User::ACCOUNT_STATUS_PENDING,
        ]);
        $this->assertSame(0, AuditLog::query()->count());
    }
}
