<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CatalogoPlaza;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationAndRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_form_uses_a_diagonal_instead_of_position_fields(): void
    {
        $this->get('/registro')
            ->assertOk()
            ->assertSee('Diagonal institucional')
            ->assertSee('maxlength="6"', false)
            ->assertSee('La cuenta quedará pendiente de aprobación')
            ->assertSee('name="diagonal"', false)
            ->assertDontSee('name="plaza_jornada"', false)
            ->assertDontSee('name="clave_presupuestal"', false)
            ->assertSee('name="sexo"', false)
            ->assertSee('Hombre')
            ->assertSee('Mujer');
    }

    public function test_password_visibility_controls_are_available_on_all_account_forms(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-password-toggle', false)
            ->assertSee('aria-controls="password"', false);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-controls="password_confirmation"', false);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $account = User::factory()->create(['role' => User::ROLE_REVIEWER]);

        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-controls="password_confirmation"', false);

        $this->get(route('admin.users.edit', $account))
            ->assertOk()
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-controls="password_confirmation"', false);
    }

    public function test_registration_creates_a_pending_account_without_starting_a_session(): void
    {
        $plaza = $this->createCatalogPlaza('PLAZA-E3817-001');

        $response = $this->post('/registro', [
            'nombre' => 'ANA',
            'apellido_paterno' => 'LOPEZ  ',
            'apellido_materno' => 'RUIZ',
            'sexo' => User::SEX_WOMAN,
            'curp' => 'abcd001231hdfxxx01',
            'rfc' => 'abc001231xyz',
            'tipo_usuario' => 'aspirante_docente',
            'diagonal' => $plaza->diagonal,
            'email' => 'ANA@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
            'role' => User::ROLE_ADMIN,
            'account_status' => User::ACCOUNT_STATUS_APPROVED,
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Tu solicitud fue enviada. Recursos Humanos o administración deberá aprobarla antes de que puedas iniciar sesión.');

        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('ANA LOPEZ RUIZ', $user->name);
        $this->assertSame(User::SEX_WOMAN, $user->sexo);
        $this->assertSame('ABCD001231HDFXXX01', $user->curp);
        $this->assertSame('ABC001231XYZ', $user->rfc);
        $this->assertSame($plaza->diagonal, $user->diagonal);
        $this->assertArrayNotHasKey('diagonal', $user->toArray());
        $this->assertArrayNotHasKey('rfc', $user->toArray());
        $this->assertSame('aspirante_docente', $user->tipo_usuario);
        $this->assertSame('E3817', $user->plaza_jornada);
        $this->assertSame(User::ROLE_USER, $user->role);
        $this->assertSame(User::ACCOUNT_STATUS_PENDING, $user->account_status);
        $this->assertTrue(Hash::check('password-seguro', $user->password));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.created',
            'user_id' => $user->id,
        ]);
    }

    public function test_registration_accepts_identity_data_that_does_not_match_the_catalog(): void
    {
        $plaza = $this->createCatalogPlaza('PLAZA-E3817-001');

        $attributes = [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_MAN,
            'curp' => 'abcd001231hdfxxx01',
            'rfc' => 'abc001231xyz',
            'tipo_usuario' => 'aspirante_docente',
            'diagonal' => '',
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ];

        $this->from('/registro')->post('/registro', $attributes)
            ->assertRedirect('/registro')
            ->assertSessionHasErrors('diagonal');

        $attributes['diagonal'] = $plaza->diagonal;
        $attributes['rfc'] = 'XYZ001231ABC';

        $this->from('/registro')->post('/registro', $attributes)
            ->assertRedirect(route('login'))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('XYZ001231ABC', $user->rfc);
        $this->assertSame(User::ACCOUNT_STATUS_PENDING, $user->account_status);
        $this->assertGuest();

        $duplicateDiagonal = $attributes;
        $duplicateDiagonal['curp'] = 'QRST001231HDFXXX02';
        $duplicateDiagonal['rfc'] = 'QRST001231XYZ';
        $duplicateDiagonal['email'] = 'otra@example.com';

        $this->from('/registro')->post('/registro', $duplicateDiagonal)
            ->assertRedirect('/registro')
            ->assertSessionHasErrors('diagonal');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_a_diagonal_that_is_not_in_the_catalog(): void
    {
        $this->from('/registro')->post('/registro', [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_MAN,
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABC001231XYZ',
            'tipo_usuario' => 'aspirante_docente',
            'diagonal' => 'ABC123',
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ])->assertRedirect('/registro')
            ->assertSessionHasErrors('diagonal');

        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
    }

    public function test_registration_requires_a_six_character_diagonal(): void
    {
        $attributes = [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_MAN,
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABC001231XYZ',
            'tipo_usuario' => 'aspirante_docente',
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ];

        foreach (['ABCDE', 'ABCDEFG'] as $diagonal) {
            $this->from('/registro')->post('/registro', [
                ...$attributes,
                'diagonal' => $diagonal,
            ])->assertRedirect('/registro')
                ->assertSessionHasErrors('diagonal');
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_accepts_a_catalog_diagonal_without_catalog_identity_data(): void
    {
        $plaza = $this->createCatalogPlaza('PLAZA-E3817-001');
        $plaza->forceFill([
            'nombre' => null,
            'rfc' => null,
            'curp' => null,
        ])->save();

        $this->post('/registro', [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_MAN,
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABC001231XYZ',
            'tipo_usuario' => 'aspirante_docente',
            'diagonal' => $plaza->diagonal,
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ])->assertRedirect(route('login'));

        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('E3817', $user->plaza_jornada);
        $this->assertSame(User::ACCOUNT_STATUS_PENDING, $user->account_status);
    }

    public function test_non_teaching_registration_derives_its_key_from_the_diagonal(): void
    {
        $plaza = $this->createCatalogPlaza('ND-001', CatalogoPlaza::PERSONNEL_NON_TEACHING);

        $this->get('/registro')
            ->assertOk()
            ->assertSee('Diagonal institucional')
            ->assertDontSee('name="clave_presupuestal"', false);

        $this->post('/registro', [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_MAN,
            'curp' => 'abcd001231hdfxxx01',
            'rfc' => 'abc001231xyz',
            'tipo_usuario' => 'aspirante_no_docente',
            'diagonal' => $plaza->diagonal,
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ])->assertRedirect(route('login'));

        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();

        $this->assertSame('aspirante_no_docente', $user->tipo_usuario);
        $this->assertNull($user->plaza_jornada);
        $this->assertSame('ND-001', $user->clave_presupuestal);
        $this->assertSame(User::ACCOUNT_STATUS_PENDING, $user->account_status);
        $this->assertSame(User::SEX_MAN, $user->sexo);
        $this->assertGuest();
    }

    public function test_registration_rejects_diagonals_from_the_other_personnel_catalog(): void
    {
        $teachingPlaza = $this->createCatalogPlaza('PLAZA-E3817-001');
        $nonTeachingPlaza = $this->createCatalogPlaza('ND-001', CatalogoPlaza::PERSONNEL_NON_TEACHING);

        $attributes = [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_MAN,
            'curp' => 'abcd001231hdfxxx01',
            'rfc' => 'abc001231xyz',
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ];

        $this->from('/registro')->post('/registro', [
            ...$attributes,
            'tipo_usuario' => 'aspirante_docente',
            'diagonal' => $nonTeachingPlaza->diagonal,
        ])->assertRedirect('/registro')
            ->assertSessionHasErrors('diagonal');

        $this->from('/registro')->post('/registro', [
            ...$attributes,
            'tipo_usuario' => 'aspirante_no_docente',
            'diagonal' => $teachingPlaza->diagonal,
        ])->assertRedirect('/registro')
            ->assertSessionHasErrors('diagonal');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_duplicate_identity_and_invalid_applicant_type(): void
    {
        User::factory()->create([
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABC001231XYZ',
        ]);

        $this->from('/registro')->post('/registro', [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_WOMAN,
            'curp' => 'abcd001231hdfxxx01',
            'rfc' => 'abc001231xyz',
            'tipo_usuario' => 'admin',
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ])->assertRedirect('/registro')->assertSessionHasErrors([
            'curp',
            'rfc',
            'tipo_usuario',
        ]);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_requires_a_valid_sex_for_every_role(): void
    {
        $attributes = [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABCD001231XYZ',
            'tipo_usuario' => 'aspirante_no_docente',
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ];

        $this->from('/registro')->post('/registro', $attributes)
            ->assertRedirect('/registro')
            ->assertSessionHasErrors('sexo');

        $attributes['sexo'] = 'otro';

        $this->from('/registro')->post('/registro', $attributes)
            ->assertRedirect('/registro')
            ->assertSessionHasErrors('sexo');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_successful_login_writes_a_timestamped_audit_entry(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'password-seguro',
        ]);
        $this->freezeTime();

        $this->post('/login', [
            'email' => 'ANA@example.com',
            'password' => 'password-seguro',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $log = AuditLog::query()->where('event', 'auth.login')->firstOrFail();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($user->id, $log->actor_id);
        $this->assertSame(now()->toDateTimeString(), $log->created_at->toDateTimeString());
    }

    public function test_successful_login_accepts_a_diagonal(): void
    {
        $user = User::factory()->create([
            'diagonal' => 'DIA-001',
            'password' => 'password-seguro',
        ]);

        $this->post('/login', [
            'email' => 'dia-001',
            'password' => 'password-seguro',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login',
            'user_id' => $user->id,
        ]);
    }

    public function test_unapproved_accounts_cannot_start_a_login_session(): void
    {
        foreach ([
            User::ACCOUNT_STATUS_PENDING,
            User::ACCOUNT_STATUS_REJECTED,
        ] as $status) {
            $user = User::factory()->create([
                'email' => $status.'@example.com',
                'password' => 'password-seguro',
            ]);
            $user->forceFill(['account_status' => $status])->save();

            $this->from('/login')->post('/login', [
                'email' => $user->email,
                'password' => 'password-seguro',
            ])->assertRedirect('/login')
                ->assertSessionHasErrors('email');

            $this->assertGuest();
        }

        $this->assertDatabaseMissing('audit_logs', ['event' => 'auth.login']);
    }

    public function test_invalid_login_does_not_create_a_successful_login_record(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->from('/login')->post('/login', [
            'email' => 'ana@example.com',
            'password' => 'incorrecta',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('audit_logs', ['event' => 'auth.login']);
    }

    public function test_only_admin_can_access_account_and_audit_management(): void
    {
        foreach ([User::ROLE_USER, User::ROLE_REVIEWER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));

            $this->get(route('admin.users.index'))->assertForbidden();
            $this->get(route('admin.audit-logs.index'))->assertForbidden();
        }

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
        ]);
        $this->actingAs($admin);

        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.audit-logs.index'))->assertOk();

        $humanResources = User::factory()->create(['role' => User::ROLE_HR]);
        $this->actingAs($humanResources);

        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.audit-logs.index'))->assertOk();
    }

    public function test_human_resources_can_use_admin_tools_but_cannot_manage_user_accounts(): void
    {
        $humanResources = User::factory()->create(['role' => User::ROLE_HR]);
        $account = User::factory()->create(['role' => User::ROLE_USER]);
        $this->actingAs($humanResources);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Panel de Recursos Humanos')
            ->assertSee(route('admin.reports.annual'), false)
            ->assertSee(route('admin.reports.semester'), false);

        $this->get(route('admin.convocatorias.index'))->assertOk();
        $this->get(route('admin.postulaciones.index'))->assertOk();
        $this->get(route('admin.inconformidades.index'))->assertOk();
        $this->get(route('admin.audit-logs.index'))->assertOk();
        $this->get(route('calendario.institucional'))->assertOk()->assertSee('Agregar evento');

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee(route('admin.users.create'), false)
            ->assertDontSee(route('admin.users.edit', $account), false)
            ->assertDontSee(route('admin.users.destroy', $account), false)
            ->assertDontSee('Crear cuenta')
            ->assertDontSee('Editar')
            ->assertDontSee('Eliminar');
        $this->get(route('admin.users.reviews.index'))->assertOk();

        $this->get(route('admin.users.create'))->assertForbidden();
        $this->get(route('admin.users.edit', $account))->assertForbidden();
        $this->post(route('admin.users.store'), [])->assertForbidden();
        $this->put(route('admin.users.update', $account), [])->assertForbidden();
        $this->delete(route('admin.users.destroy', $account))->assertForbidden();

        $this->assertModelExists($account);
    }

    public function test_admin_can_create_update_and_delete_accounts_with_audit_history(): void
    {
        $this->createCatalogPlaza('PLAZA-E3817-001');
        $this->createCatalogPlaza('ND-001', CatalogoPlaza::PERSONNEL_NON_TEACHING);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);

        $this->post(route('admin.users.store'), [
            'nombre' => 'Carlos',
            'apellido_paterno' => 'García',
            'apellido_materno' => 'Pérez',
            'sexo' => User::SEX_MAN,
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABCD001231XYZ',
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3817',
            'email' => 'carlos@example.com',
            'role' => User::ROLE_REVIEWER,
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ])->assertRedirect(route('admin.users.index'));

        $account = User::query()->where('email', 'carlos@example.com')->firstOrFail();
        $this->assertNull($account->curp);
        $this->assertNull($account->rfc);
        $this->assertNull($account->tipo_usuario);
        $this->assertNull($account->plaza_jornada);

        $this->put(route('admin.users.update', $account), [
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Pérez',
            'apellido_materno' => 'García',
            'sexo' => User::SEX_WOMAN,
            'curp' => 'CARL850101HDFXXX01',
            'rfc' => 'CARL850101XYZ',
            'email' => 'carlos.perez@example.com',
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3817',
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('admin.users.index'));

        $account->refresh();
        $this->assertSame('Carlos Pérez García', $account->name);
        $this->assertSame(User::SEX_WOMAN, $account->sexo);
        $this->assertSame(User::ROLE_USER, $account->role);
        $this->assertSame('CARL850101HDFXXX01', $account->curp);
        $this->assertSame('CARL850101XYZ', $account->rfc);
        $this->assertSame('E3817', $account->plaza_jornada);

        $this->delete(route('admin.users.destroy', $account))
            ->assertRedirect(route('admin.users.index'));

        $this->assertSoftDeleted($account);
        $created = AuditLog::query()->where('event', 'user.created')->firstOrFail();
        $updated = AuditLog::query()->where('event', 'user.updated')->firstOrFail();
        $this->assertSame($account->id, data_get($created->details, 'user.id'));
        $this->assertSame($account->id, data_get($updated->details, 'user.id'));
        $this->assertSame('E3817', data_get($updated->details, 'after.plaza_jornada'));
        $this->assertSame($account->id, $created->user_id);
        $this->assertSame($account->id, $updated->user_id);

        $deletion = AuditLog::query()->where('event', 'user.deleted')->firstOrFail();
        $this->assertSame('Carlos Pérez García', data_get($deletion->details, 'user.name'));
        $this->assertArrayNotHasKey('password', $deletion->details);
    }

    public function test_admin_user_form_requests_given_name_only_once(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('data-account-form', false)
            ->assertSee('data-account-role', false)
            ->assertSee('Nombre(s)')
            ->assertSee('Apellido Paterno')
            ->assertSee('Apellido Materno')
            ->assertSee('Sexo')
            ->assertSee('Hombre')
            ->assertSee('Mujer')
            ->assertSee('Recursos Humanos')
            ->assertSee('CURP')
            ->assertSee('RFC')
            ->assertSee('Tipo de Perfil')
            ->assertSee('Plaza de Jornada')
            ->assertSee('Clave presupuestal no docente')
            ->assertSee('Selecciona una plaza docente')
            ->assertDontSee('Nombre completo');
    }

    public function test_admin_requires_a_valid_sex_for_non_applicant_accounts(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $accountData = [
            'nombre' => 'Luis',
            'apellido_paterno' => 'García',
            'apellido_materno' => 'Pérez',
            'email' => 'luis@example.com',
            'role' => User::ROLE_HR,
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ];

        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $accountData)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('sexo');

        $accountData['sexo'] = 'otro';

        $this->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $accountData)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('sexo');

        $accountData['sexo'] = User::SEX_MAN;

        $this->post(route('admin.users.store'), $accountData)
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'luis@example.com',
            'role' => User::ROLE_HR,
            'sexo' => User::SEX_MAN,
        ]);
    }

    public function test_admin_requires_and_updates_the_teaching_jornada_for_applicant_accounts(): void
    {
        $this->createCatalogPlaza('PLAZA-E3817-001');
        $this->createCatalogPlaza('PLAZA-E3815-001');
        $this->createCatalogPlaza('ND-001', CatalogoPlaza::PERSONNEL_NON_TEACHING);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $applicantData = [
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
            'sexo' => User::SEX_WOMAN,
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABCD001231XYZ',
            'tipo_usuario' => 'aspirante_docente',
            'email' => 'ana@example.com',
            'role' => User::ROLE_USER,
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ];
        $incompleteApplicantData = $applicantData;
        unset($incompleteApplicantData['curp'], $incompleteApplicantData['rfc']);

        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $incompleteApplicantData)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors(['curp', 'rfc', 'plaza_jornada']);

        $this->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $applicantData)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('plaza_jornada');

        $applicantData['plaza_jornada'] = 'E9999';

        $this->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $applicantData)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('plaza_jornada');

        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);

        $applicantData['plaza_jornada'] = 'E3817';

        $this->post(route('admin.users.store'), $applicantData)
            ->assertRedirect(route('admin.users.index'));

        $applicant = User::query()->where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_USER, $applicant->role);
        $this->assertSame('aspirante_docente', $applicant->tipo_usuario);
        $this->assertSame('E3817', $applicant->plaza_jornada);

        $this->get(route('admin.users.edit', $applicant))
            ->assertOk()
            ->assertSee('Plaza de Jornada')
            ->assertSee('value="E3817" selected', false);

        $this->put(route('admin.users.update', $applicant), [
            ...$applicantData,
            'tipo_usuario' => 'aspirante_no_docente',
            'plaza_jornada' => 'E3817',
            'clave_presupuestal' => 'ND-001',
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('admin.users.index'));

        $applicant->refresh();
        $this->assertSame('aspirante_no_docente', $applicant->tipo_usuario);
        $this->assertNull($applicant->plaza_jornada);
        $this->assertSame('ND-001', $applicant->clave_presupuestal);

        $teachingApplicantData = [
            ...$applicantData,
            'tipo_usuario' => 'aspirante_docente',
            'password' => '',
            'password_confirmation' => '',
        ];
        unset($teachingApplicantData['plaza_jornada']);

        $this->from(route('admin.users.edit', $applicant))
            ->put(route('admin.users.update', $applicant), $teachingApplicantData)
            ->assertRedirect(route('admin.users.edit', $applicant))
            ->assertSessionHasErrors('plaza_jornada');

        $teachingApplicantData['plaza_jornada'] = 'E3815';

        $this->put(route('admin.users.update', $applicant), $teachingApplicantData)
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame('aspirante_docente', $applicant->refresh()->tipo_usuario);
        $this->assertSame('E3815', $applicant->plaza_jornada);
        $this->assertNull($applicant->clave_presupuestal);
    }

    public function test_admin_creates_account_name_from_given_and_surnames(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'nombre' => 'Luis Alberto',
            'apellido_paterno' => 'García',
            'apellido_materno' => 'Pérez',
            'sexo' => User::SEX_MAN,
            'email' => 'luis@example.com',
            'role' => User::ROLE_HR,
            'password' => 'password-seguro',
            'password_confirmation' => 'password-seguro',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'luis@example.com',
            'name' => 'Luis Alberto García Pérez',
            'nombre' => 'Luis Alberto',
            'role' => User::ROLE_HR,
            'sexo' => User::SEX_MAN,
        ]);
    }

    public function test_admin_cannot_remove_or_demote_the_last_admin(): void
    {
        $this->createCatalogPlaza('PLAZA-E3817-001');

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ruiz',
        ]);
        $this->actingAs($admin);

        $this->put(route('admin.users.update', $admin), [
            'nombre' => $admin->nombre,
            'apellido_paterno' => $admin->apellido_paterno,
            'apellido_materno' => $admin->apellido_materno,
            'sexo' => $admin->sexo,
            'curp' => 'ABCD001231HDFXXX01',
            'rfc' => 'ABCD001231XYZ',
            'email' => $admin->email,
            'role' => User::ROLE_USER,
            'tipo_usuario' => 'aspirante_docente',
            'plaza_jornada' => 'E3817',
            'password' => '',
            'password_confirmation' => '',
        ])->assertSessionHasErrors('role');

        $this->delete(route('admin.users.destroy', $admin))->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => User::ROLE_ADMIN]);
    }

    private function createCatalogPlaza(
        string $budgetKey,
        string $personnelType = CatalogoPlaza::PERSONNEL_TEACHING,
    ): CatalogoPlaza {
        return CatalogoPlaza::query()->create([
            'tipo_personal' => $personnelType,
            'clave_presupuestal' => $budgetKey,
            'nombre' => 'Ana López Ruiz',
            'rfc' => 'ABC001231XYZ',
            'curp' => 'ABCD001231HDFXXX01',
            'diagonal' => strtoupper(substr(hash('sha256', $personnelType.'|'.$budgetKey), 0, 6)),
            'descripcion_plaza' => 'Plaza de prueba '.$budgetKey,
        ]);
    }
}
