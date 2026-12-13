<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CatalogoPlaza;
use App\Models\Convocatoria;
use App\Models\User;
use App\Services\TeachingPlazaAvailability;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'pendingAccountsCount' => User::query()
                ->where('role', User::ROLE_USER)
                ->whereIn('account_status', User::ACCOUNT_REVIEW_STATUSES)
                ->count(),
            'users' => User::query()
                ->whereIn('role', User::MANAGED_ROLES)
                ->orderBy('name')
                ->paginate(25),
        ]);
    }

    public function create(TeachingPlazaAvailability $plazaAvailability): View
    {
        return view('admin.users.create', [
            'roles' => User::MANAGED_ROLES,
            'applicantTypes' => User::APPLICANT_TYPES,
            'teachingPositionOptions' => $plazaAvailability->teachingPositionOptions(),
            'nonTeachingPlazas' => $this->nonTeachingPlazas(),
        ]);
    }

    public function store(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
    ): RedirectResponse {
        $data = $this->validatedData($request, $plazaAvailability);
        $actor = $request->user();

        $user = DB::transaction(function () use ($data, $actor): User {
            $user = User::create([
                ...$data,
                'name' => $this->fullName($data),
            ]);

            AuditLog::record('user.created', $actor, $user, [
                'source' => 'admin',
                'changed_fields' => array_values(array_diff(array_keys($data), ['password'])),
                'account' => $this->auditableAttributes($user),
            ]);

            return $user;
        });

        return redirect()->route('admin.users.index')
            ->with('status', "La cuenta de {$user->name} fue creada.");
    }

    public function edit(User $user, TeachingPlazaAvailability $plazaAvailability): View
    {
        abort_unless(in_array($user->role, User::ROLES, true), 404);

        return view('admin.users.edit', [
            'user' => $user,
            'roles' => $user->role === User::ROLE_ADMIN
                ? User::ROLES
                : User::MANAGED_ROLES,
            'applicantTypes' => User::APPLICANT_TYPES,
            'teachingPositionOptions' => $this->teachingPositionOptions($plazaAvailability, $user),
            'nonTeachingPlazas' => $this->nonTeachingPlazas($user),
        ]);
    }

    public function update(
        Request $request,
        User $user,
        TeachingPlazaAvailability $plazaAvailability,
    ): RedirectResponse {
        $data = $this->validatedData($request, $plazaAvailability, $user);
        $actor = $request->user();
        $updatedName = $this->fullName($data);

        if ($user->role === User::ROLE_ADMIN
            && ! in_array($data['role'], User::ROLES, true)) {
            abort(404);
        }

        if ($actor->is($user) && ($data['role'] ?? $user->role) !== User::ROLE_ADMIN) {
            return back()->withInput()->withErrors([
                'role' => 'No puedes quitarte tus propios permisos de administrador.',
            ]);
        }

        DB::transaction(function () use ($data, $user, $actor): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->role === User::ROLE_ADMIN
                && ($data['role'] ?? $user->role) !== User::ROLE_ADMIN
                && User::query()->where('role', User::ROLE_ADMIN)->lockForUpdate()->count() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'No se puede quitar el último administrador del sistema.',
                ]);
            }

            $before = $this->auditableAttributes($user);
            $passwordChanged = filled($data['password'] ?? null);

            $user->fill(collect($data)->except('password')->all());
            $user->name = $this->fullName($data);

            if ($passwordChanged) {
                $user->password = Hash::make($data['password']);
            }

            $user->save();

            $after = $this->auditableAttributes($user);
            AuditLog::record('user.updated', $actor, $user, [
                'before' => $before,
                'after' => $after,
                'password_changed' => $passwordChanged,
            ]);
        });

        return redirect()->route('admin.users.index')
            ->with('status', "La cuenta de {$updatedName} fue actualizada.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, User::MANAGED_ROLES, true), 404);

        if ($request->user()->is($user)) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta de administrador.');
        }

        DB::transaction(function () use ($request, $user): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            AuditLog::record('user.deleted', $request->user(), $user, [
                'deleted_user' => $this->auditableAttributes($user),
            ]);

            $user->delete();
        });

        return redirect()->route('admin.users.index')
            ->with('status', 'La cuenta fue eliminada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(
        Request $request,
        TeachingPlazaAvailability $plazaAvailability,
        ?User $user = null,
    ): array {
        $request->merge([
            'email' => Str::lower((string) $request->input('email')),
            'curp' => filled($request->input('curp')) ? Str::upper((string) $request->input('curp')) : null,
            'rfc' => filled($request->input('rfc')) ? Str::upper((string) $request->input('rfc')) : null,
            'plaza_jornada' => filled($request->input('plaza_jornada'))
                ? Str::upper((string) $request->input('plaza_jornada'))
                : null,
            'clave_presupuestal' => filled($request->input('clave_presupuestal'))
                ? Str::upper((string) $request->input('clave_presupuestal'))
                : null,
        ]);
        $teachingPositionOptions = $this->teachingPositionOptions($plazaAvailability, $user);
        $nonTeachingBudgetKeys = $this->nonTeachingPlazas($user)
            ->pluck('clave_presupuestal')
            ->all();

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido_paterno' => ['required', 'string', 'max:100'],
            'apellido_materno' => ['required', 'string', 'max:100'],
            'sexo' => ['required', Rule::in(User::SEXES)],
            'curp' => [
                'exclude_unless:role,'.User::ROLE_USER,
                'required',
                'alpha_num',
                'size:18',
                Rule::unique('users', 'curp')->ignore($user?->id),
            ],
            'rfc' => [
                'exclude_unless:role,'.User::ROLE_USER,
                'required',
                'alpha_num',
                'min:12',
                'max:13',
                Rule::unique('users', 'rfc')->ignore($user?->id),
            ],
            'tipo_usuario' => [
                'exclude_unless:role,'.User::ROLE_USER,
                'required',
                Rule::in(User::APPLICANT_TYPES),
            ],
            'plaza_jornada' => [
                'exclude_unless:role,'.User::ROLE_USER,
                'exclude_unless:tipo_usuario,aspirante_docente',
                'required',
                'string',
                Rule::in(array_keys($teachingPositionOptions)),
            ],
            'clave_presupuestal' => [
                'exclude_unless:role,'.User::ROLE_USER,
                'exclude_unless:tipo_usuario,aspirante_no_docente',
                'required',
                'string',
                'max:100',
                Rule::in($nonTeachingBudgetKeys),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'role' => [
                'required',
                Rule::in($user?->role === User::ROLE_ADMIN ? User::ROLES : User::MANAGED_ROLES),
            ],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ]);

        $data['plaza_jornada'] = null;
        $data['clave_presupuestal'] = null;

        if ($data['role'] === User::ROLE_USER && $data['tipo_usuario'] === 'aspirante_docente') {
            $data['plaza_jornada'] = $request->input('plaza_jornada');
        } elseif ($data['role'] === User::ROLE_USER && $data['tipo_usuario'] === 'aspirante_no_docente') {
            $data['clave_presupuestal'] = $request->input('clave_presupuestal');
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function teachingPositionOptions(
        TeachingPlazaAvailability $plazaAvailability,
        ?User $user = null,
    ): array {
        $options = $plazaAvailability->teachingPositionOptions();

        if (
            $user?->plaza_jornada
            && ! array_key_exists($user->plaza_jornada, $options)
            && array_key_exists($user->plaza_jornada, Convocatoria::TEACHING_POSITIONS)
        ) {
            $options[$user->plaza_jornada] = Convocatoria::TEACHING_POSITIONS[$user->plaza_jornada];
        }

        return $options;
    }

    /**
     * @return Collection<int, CatalogoPlaza>
     */
    private function nonTeachingPlazas(?User $user = null): Collection
    {
        $plazas = CatalogoPlaza::query()
            ->where('tipo_personal', CatalogoPlaza::PERSONNEL_NON_TEACHING)
            ->orderBy('clave_presupuestal')
            ->get(['id', 'clave_presupuestal', 'descripcion_plaza'])
            ->unique('clave_presupuestal')
            ->values();

        if (
            $user?->clave_presupuestal
            && ! $plazas->contains('clave_presupuestal', $user->clave_presupuestal)
        ) {
            $plazas->push(new CatalogoPlaza([
                'clave_presupuestal' => $user->clave_presupuestal,
                'descripcion_plaza' => 'Clave presupuestal previamente asignada',
            ]));
        }

        return $plazas;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditableAttributes(User $user): array
    {
        return $user->only([
            'name',
            'email',
            'nombre',
            'apellido_paterno',
            'apellido_materno',
            'curp',
            'rfc',
            'tipo_usuario',
            'plaza_jornada',
            'clave_presupuestal',
            'role',
            'sexo',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fullName(array $data): string
    {
        return trim(implode(' ', array_filter([
            $data['nombre'] ?? null,
            $data['apellido_paterno'] ?? null,
            $data['apellido_materno'] ?? null,
        ])));
    }
}
