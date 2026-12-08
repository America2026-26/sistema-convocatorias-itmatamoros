<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CatalogoExcel;
use App\Models\CatalogoExcelTipo;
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
            'diagonal' => ['required', 'string', 'max:100', 'unique:users,diagonal'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data, $plazaAvailability): User {
            $tiposCatalogo = [
                CatalogoExcel::TYPE_POSITIONS,
                CatalogoExcel::TYPE_NON_TEACHING_POSITIONS,
            ];
            $tiposBloqueados = CatalogoExcelTipo::query()
                ->whereIn('tipo', $tiposCatalogo)
                ->orderBy('tipo')
                ->lockForUpdate()
                ->pluck('tipo')
                ->all();

            if (count($tiposBloqueados) !== count($tiposCatalogo)) {
                throw $this->diagonalValidationException(
                    'El catálogo de personal no está disponible. Comunícate con la jefa de Recursos Humanos.',
                );
            }

            if (User::withTrashed()->where('diagonal', $data['diagonal'])->exists()) {
                throw $this->diagonalValidationException('Esta diagonal ya está asociada con una cuenta.');
            }

            $tipoPersonal = $data['tipo_usuario'] === 'aspirante_docente'
                ? CatalogoPlaza::PERSONNEL_TEACHING
                : CatalogoPlaza::PERSONNEL_NON_TEACHING;
            $plazas = CatalogoPlaza::query()
                ->where('tipo_personal', $tipoPersonal)
                ->where('diagonal', $data['diagonal'])
                ->lockForUpdate()
                ->limit(2)
                ->get();
            $plaza = $plazas->count() === 1 ? $plazas->first() : null;

            if ($plaza === null || ! $this->personalDataMatchesCatalog($data, $plaza)) {
                throw $this->diagonalValidationException(
                    'La diagonal y los datos personales no coinciden con el catálogo vigente. Verifica tu información o comunícate con la jefa de Recursos Humanos.',
                );
            }

            $datosCuenta = [
                ...$data,
                'name' => trim("{$data['nombre']} {$data['apellido_paterno']} {$data['apellido_materno']}"),
                'role' => User::ROLE_USER,
            ];

            if ($tipoPersonal === CatalogoPlaza::PERSONNEL_TEACHING) {
                $codigoPlaza = $plazaAvailability->positionCodeFromBudgetKey($plaza->clave_presupuestal);

                if ($codigoPlaza === null) {
                    throw $this->diagonalValidationException(
                        'La plaza asociada a la diagonal no tiene una clave docente válida. Comunícate con la jefa de Recursos Humanos.',
                    );
                }

                $datosCuenta['plaza_jornada'] = $codigoPlaza;
                $datosCuenta['clave_presupuestal'] = null;
            } else {
                $datosCuenta['plaza_jornada'] = null;
                $datosCuenta['clave_presupuestal'] = $plaza->clave_presupuestal;
            }

            $user = User::create($datosCuenta);

            AuditLog::record('user.created', null, $user, [
                'source' => 'registration',
                'account' => $user->only([
                    'nombre',
                    'apellido_paterno',
                    'apellido_materno',
                    'curp',
                    'rfc',
                    'tipo_usuario',
                    'plaza_jornada',
                    'clave_presupuestal',
                ]),
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function personalDataMatchesCatalog(array $data, CatalogoPlaza $plaza): bool
    {
        $nombreCompleto = trim("{$data['nombre']} {$data['apellido_paterno']} {$data['apellido_materno']}");
        $nombreCatalogo = trim((string) $plaza->nombre);
        $rfcCatalogo = Str::upper(trim((string) $plaza->rfc));
        $curpCatalogo = Str::upper(trim((string) $plaza->curp));

        if ($nombreCatalogo === '' || $rfcCatalogo === '' || $curpCatalogo === '') {
            return false;
        }

        return $this->normalizeName($nombreCompleto) === $this->normalizeName($nombreCatalogo)
            && $data['rfc'] === $rfcCatalogo
            && $data['curp'] === $curpCatalogo;
    }

    private function normalizeName(string $name): string
    {
        $normalized = preg_replace(
            '/[^a-z0-9]+/',
            ' ',
            Str::lower(Str::ascii(trim($name))),
        );

        return trim((string) preg_replace('/\s+/', ' ', $normalized ?? ''));
    }

    private function diagonalValidationException(string $message): ValidationException
    {
        return ValidationException::withMessages([
            'diagonal' => $message,
        ]);
    }
}
