<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_requires_and_persists_sex_for_the_first_administrator(): void
    {
        $this->artisan('app:create-admin-user')
            ->expectsQuestion('Administrator name', 'Administrador de prueba')
            ->expectsQuestion('Administrator email', 'admin-test@example.com')
            ->expectsQuestion('Administrator sex', User::SEX_WOMAN)
            ->expectsQuestion('Administrator password (minimum 12 characters)', 'Clave-segura-2026')
            ->expectsQuestion('Confirm password', 'Clave-segura-2026')
            ->expectsOutput('Administrator account created for admin-test@example.com.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'admin-test@example.com',
            'role' => User::ROLE_ADMIN,
            'sexo' => User::SEX_WOMAN,
        ]);
    }
}
