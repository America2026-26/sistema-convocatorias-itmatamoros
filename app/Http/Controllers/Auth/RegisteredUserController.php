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
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(TeachingPlazaAvailability $plazaAvailability): RedirectResponse|View
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.register', [
            'teachingPositionOptions' => $plazaAvailability->teachingPositionOptions(),
        ]);
    }

    public function store(Request $request, TeachingPlazaAvailability $plazaAvailability): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower((string) $request->input('email')),
            'curp' => Str::upper((string) $request->input('curp')),
            'rfc' => Str::upper((string) $request->input('rfc')),
            'clave_presupuestal' => Str::upper((string) $request->input('clave_presupuestal')),
        ]);
        $nonTeachingBudgetKeys = CatalogoPlaza::query()
            ->where('tipo_personal', CatalogoPlaza::PERSONNEL_NON_TEACHING)
            ->pluck('clave_presupuestal')
            ->all();

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido_paterno' => ['required', 'string', 'max:100'],
            'apellido_materno' => ['required', 'string', 'max:100'],
            'sexo' => ['required', Rule::in(User::SEXES)],
            'curp' => ['required', 'alpha_num', 'size:18', 'unique:users,curp'],
            'rfc' => ['required', 'alpha_num', 'min:12', 'max:13', 'unique:users,rfc'],
            'tipo_usuario' => ['required', Rule::in(User::APPLICANT_TYPES)],
            'plaza_jornada' => [
                'exclude_unless:tipo_usuario,aspirante_docente',
                'required',
                'string',
                Rule::in(array_keys($plazaAvailability->teachingPositionOptions())),
            ],
            'clave_presupuestal' => [
                'exclude_unless:tipo_usuario,aspirante_no_docente',
                'required',
                'string',
                'max:100',
                Rule::in($nonTeachingBudgetKeys),
            ],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data): User {
            $user = User::create([
                ...$data,
                'name' => trim("{$data['nombre']} {$data['apellido_paterno']} {$data['apellido_materno']}"),
                'role' => User::ROLE_USER,
            ]);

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
}
