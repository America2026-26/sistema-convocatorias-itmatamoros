@extends('layouts.app')

@section('title', 'Registro de Aspirante - Sistema de Convocatorias')

@section('content')
    <div class="flex min-h-[70vh] flex-col items-center justify-center px-4 py-10 sm:px-6 sm:py-12 lg:px-8">
        <div class="mb-5 w-full max-w-2xl">
            <a href="{{ route('login') }}" aria-label="Volver al inicio de sesión"
                class="inline-flex h-10 w-10 items-center justify-center rounded-full text-gray-600 transition hover:bg-gray-200 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-rose-900 focus:ring-offset-2">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 18-6-6 6-6M9 12h12" />
                </svg>
            </a>
        </div>
        <div class="mb-8 w-full max-w-2xl text-center">
            <div class="mx-auto mb-6 flex w-full flex-col items-center gap-3 sm:flex-row sm:justify-center sm:gap-4">
                <img
                    src="https://dev.matamoros.tecnm.mx/tecnm_itm/sitio/drive/logo-del-tec-guindo-289x300.png"
                    alt="Logotipo del Instituto Tecnológico de Matamoros"
                    class="h-11 w-auto shrink-0 object-contain sm:h-14"
                >
                <span class="max-w-xs text-lg font-bold leading-tight text-gray-900 sm:max-w-none sm:text-xl">
                    Instituto Tecnológico de Matamoros
                </span>
            </div>
            <h1 class="text-2xl font-extrabold leading-tight tracking-tight text-gray-900 sm:text-3xl">Registro de Cuenta de Aspirante</h1>
            <p class="mx-auto mt-2 max-w-xl text-sm leading-6 text-gray-600">Ingresa tus datos personales para solicitar plazas docentes o no docentes</p>
        </div>

        <div class="w-full max-w-2xl rounded-2xl border border-gray-200 bg-white px-5 py-7 shadow-lg sm:px-8 sm:py-8">
            <form action="{{ route('register.store') }}" method="POST" class="space-y-5" data-account-form>
                @csrf
                @if ($errors->any())
                    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                        <p class="mb-2 font-semibold">Revisa los datos del formulario:</p>
                        <ul class="list-inside list-disc">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div>
                    <label for="nombre" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Nombre(s)</label>
                    <input id="nombre" type="text" name="nombre" value="{{ old('nombre') }}" maxlength="100" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-rose-900 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="apellido_paterno" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Apellido Paterno</label>
                        <input id="apellido_paterno" type="text" name="apellido_paterno" value="{{ old('apellido_paterno') }}" maxlength="100" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-rose-900 focus:outline-none">
                    </div>
                    <div>
                        <label for="apellido_materno" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Apellido Materno</label>
                        <input id="apellido_materno" type="text" name="apellido_materno" value="{{ old('apellido_materno') }}" maxlength="100" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-rose-900 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label for="sexo" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Sexo</label>
                    <select id="sexo" name="sexo" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-rose-900 focus:outline-none">
                        <option value="">Selecciona una opción</option>
                        @foreach (\App\Models\User::SEX_LABELS as $sex => $label)
                            <option value="{{ $sex }}" @selected(old('sexo') === $sex)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="curp" class="block text-xs font-semibold text-gray-700 uppercase mb-1">CURP</label>
                        <input id="curp" type="text" name="curp" value="{{ old('curp') }}" maxlength="18" minlength="18" required placeholder="18 caracteres"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm uppercase focus:ring-2 focus:ring-rose-900 focus:outline-none">
                    </div>
                    <div>
                        <label for="rfc" class="block text-xs font-semibold text-gray-700 uppercase mb-1">RFC</label>
                        <input id="rfc" type="text" name="rfc" value="{{ old('rfc') }}" maxlength="13" minlength="12" required placeholder="12 o 13 caracteres"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm uppercase focus:ring-2 focus:ring-rose-900 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label for="tipo_usuario" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Tipo de Perfil</label>
                    <select id="tipo_usuario" name="tipo_usuario" data-applicant-type required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-rose-900 focus:outline-none">
                        <option value="aspirante_docente" @selected(old('tipo_usuario', 'aspirante_docente') === 'aspirante_docente')>Aspirante a Plaza Docente</option>
                        <option value="aspirante_no_docente" @selected(old('tipo_usuario') === 'aspirante_no_docente')>Aspirante a Plaza No Docente / Administrativa</option>
                    </select>
                </div>

                <div data-teaching-position-field @if (old('tipo_usuario', 'aspirante_docente') !== 'aspirante_docente') hidden @endif>
                    <label for="plaza_jornada" class="mb-1 block text-xs font-semibold uppercase text-gray-700">Plaza de Jornada</label>
                    <select id="plaza_jornada" name="plaza_jornada" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-rose-900">
                        <option value="">Selecciona una plaza docente</option>
                        @foreach ($teachingPositionOptions as $positionCode => $positionLabel)
                            <option value="{{ $positionCode }}" @selected(old('plaza_jornada') === $positionCode)>
                                {{ $positionCode }} — {{ $positionLabel }}
                            </option>
                        @endforeach
                    </select>
                    @if ($teachingPositionOptions === [])
                        <p class="mt-1 text-xs text-gray-500">No hay claves docentes cargadas en el catálogo vigente.</p>
                    @endif
                    @error('plaza_jornada')
                        <p role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div data-non-teaching-budget-key-field @if (old('tipo_usuario', 'aspirante_docente') !== 'aspirante_no_docente') hidden @endif>
                    <label for="clave_presupuestal" class="mb-1 block text-xs font-semibold uppercase text-gray-700">Clave presupuestal no docente</label>
                    <input id="clave_presupuestal" name="clave_presupuestal" type="text"
                        value="{{ old('clave_presupuestal') }}" maxlength="100" autocomplete="off"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase focus:outline-none focus:ring-2 focus:ring-rose-900">
                    <p class="mt-1 text-xs leading-5 text-gray-500">
                        Escribe la clave asignada. No se mostrarán claves no docentes como opciones durante el registro.
                    </p>
                    @error('clave_presupuestal')
                        <p role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="email" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Correo Electrónico</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="correo@ejemplo.com"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-rose-900 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div data-password-field>
                        <label for="password" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Contraseña</label>
                        <div class="relative">
                            <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="••••••••"
                                   class="w-full rounded-lg border border-gray-300 px-3 py-2 pr-20 text-sm focus:outline-none focus:ring-2 focus:ring-rose-900">
                            <button type="button" data-password-toggle data-password-label="contraseña"
                                aria-controls="password" aria-label="Mostrar contraseña" aria-pressed="false"
                                class="absolute inset-y-0 right-0 inline-flex items-center rounded-r-lg px-3 text-xs font-semibold text-rose-900 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-rose-700">
                                <span data-password-toggle-label>Mostrar</span>
                            </button>
                        </div>
                    </div>
                    <div data-password-field>
                        <label for="password_confirmation" class="block text-xs font-semibold text-gray-700 uppercase mb-1">Confirmar Contraseña</label>
                        <div class="relative">
                            <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" placeholder="••••••••"
                                   class="w-full rounded-lg border border-gray-300 px-3 py-2 pr-20 text-sm focus:outline-none focus:ring-2 focus:ring-rose-900">
                            <button type="button" data-password-toggle data-password-label="confirmación de contraseña"
                                aria-controls="password_confirmation" aria-label="Mostrar confirmación de contraseña" aria-pressed="false"
                                class="absolute inset-y-0 right-0 inline-flex items-center rounded-r-lg px-3 text-xs font-semibold text-rose-900 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-rose-700">
                                <span data-password-toggle-label>Mostrar</span>
                            </button>
                        </div>
                    </div>
                </div>

                <button type="submit" class="w-full bg-rose-900 hover:bg-rose-800 text-white font-semibold py-2.5 rounded-lg shadow-md transition duration-200 text-sm">
                    Registrar Cuenta e Iniciar Sesión
                </button>
            </form>

            <div class="mt-6 text-center border-t border-gray-100 pt-4">
                <p class="text-xs text-gray-600">
                    ¿Ya tienes una cuenta registrada? 
                    <a href="{{ route('login') }}" class="font-bold text-rose-900 hover:underline">Inicia Sesión aquí</a>
                </p>
            </div>
        </div>

    </div>
@endsection