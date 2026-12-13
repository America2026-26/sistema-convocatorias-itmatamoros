<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CatalogoPlaza;
use App\Models\User;
use App\Services\TeachingPlazaAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): RedirectResponse|View
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.register');
    }

    public function store(Request $request, TeachingPlazaAvailability $plazaAvailability): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower((string) $request->input('email')),
            'curp' => Str::upper((string) $request->input('curp')),
            'rfc' => Str::upper((string) $request->input('rfc')),
            'diagonal' => Str::upper(trim((string) $request->input('diagonal'))),
        ]);

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido_paterno' => ['required', 'string', 'max:100'],
            'apellido_materno' => ['required', 'string', 'max:100'],
            'sexo' => ['required', Rule::in(User::SEXES)],
            'curp' => ['required', 'alpha_num', 'size:18', 'unique:users,curp'],
            'rfc' => ['required', 'alpha_num', 'min:12', 'max:13', 'unique:users,rfc'],
            'tipo_usuario' => ['required', Rule::in(User::APPLICANT_TYPES)],
            'diagonal' => ['required', 'string', 'size:6', 'unique:users,diagonal'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        DB::transaction(function () use ($data, $plazaAvailability): void {
            if (User::withTrashed()->where('diagonal', $data['diagonal'])->exists()) {
                throw $this->diagonalValidationException('Esta diagonal ya está asociada con una cuenta.');
            }

            $tipoPersonal = $data['tipo_usuario'] === 'aspirante_docente'
                ? CatalogoPlaza::PERSONNEL_TEACHING
                : CatalogoPlaza::PERSONNEL_NON_TEACHING;
            $plazas = CatalogoPlaza::query()
                ->where('diagonal', $data['diagonal'])
                ->lockForUpdate()
                ->limit(2)
                ->get(['id', 'tipo_personal', 'clave_presupuestal']);

            if ($plazas->count() !== 1 || $plazas->first()->tipo_personal !== $tipoPersonal) {
                throw $this->diagonalValidationException(
                    'La diagonal debe existir en el catálogo del tipo de perfil seleccionado.',
                );
            }

            $plaza = $plazas->first();

            $datosCuenta = [
                ...$data,
                'name' => trim("{$data['nombre']} {$data['apellido_paterno']} {$data['apellido_materno']}"),
                'role' => User::ROLE_USER,
            ];

            if ($tipoPersonal === CatalogoPlaza::PERSONNEL_TEACHING) {
                $codigoPlaza = $plazaAvailability->positionCodeFromBudgetKey($plaza->clave_presupuestal);

                if ($codigoPlaza !== null) {
                    $datosCuenta['plaza_jornada'] = $codigoPlaza;
                }
            } else {
                $datosCuenta['clave_presupuestal'] = $plaza->clave_presupuestal;
            }

            $user = User::create($datosCuenta);
            $user->forceFill([
                'account_status' => User::ACCOUNT_STATUS_PENDING,
            ])->save();

            AuditLog::record('user.created', null, $user, [
                'source' => 'registration',
                'account' => $user->only([
                    'nombre',
                    'apellido_paterno',
                    'apellido_materno',
                    'curp',
                    'rfc',
                    'tipo_usuario',
                    'account_status',
                    'plaza_jornada',
                    'clave_presupuestal',
                ]),
            ]);

        });

        return redirect()->route('login')
            ->with('status', 'Tu solicitud fue enviada. Recursos Humanos o administración deberá aprobarla antes de que puedas iniciar sesión.');
    }

    private function diagonalValidationException(string $message): ValidationException
    {
        return ValidationException::withMessages([
            'diagonal' => $message,
        ]);
    }
}
