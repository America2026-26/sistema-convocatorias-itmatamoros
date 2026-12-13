@extends('layouts.app')

@section('title', 'Administrar cuentas - Sistema de Convocatorias')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
                <h1 class="text-2xl font-bold text-gray-900">Cuentas de usuario</h1>
                <p class="mt-1 text-sm text-gray-600">
                    {{ auth()->user()->isAdmin()
                        ? 'Administra los usuarios, dictaminadores y cuentas de Recursos Humanos.'
                        : 'Consulta las cuentas de usuarios, dictaminadores y Recursos Humanos.' }}
                </p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row">
                <a href="{{ route('admin.users.reviews.index') }}"
                    class="inline-flex items-center justify-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-950 transition hover:bg-amber-100">
                    Revisar cuentas
                    <span class="rounded-full bg-amber-200 px-2 py-0.5 text-xs">{{ $pendingAccountsCount }}</span>
                </a>
                <a href="{{ route('admin.postulaciones.index') }}"
                    class="inline-flex items-center justify-center rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                    Ver expedientes
                </a>
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('admin.users.create') }}"
                        class="inline-flex items-center justify-center rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                        Crear cuenta
                    </a>
                @endif
            </div>
        </div>

        @if (session('status'))
            <p role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if (session('error'))
            <p role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="space-y-3 lg:hidden">
            @forelse ($users as $user)
                <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="break-words font-semibold text-gray-900">{{ $user->name }}</h2>
                            <p class="mt-1 break-all text-sm text-gray-600">{{ $user->email }}</p>
                            <span class="mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $user->account_status === \App\Models\User::ACCOUNT_STATUS_PENDING ? 'bg-amber-100 text-amber-800' : ($user->account_status === \App\Models\User::ACCOUNT_STATUS_REJECTED ? 'bg-red-100 text-red-800' : 'bg-emerald-100 text-emerald-800') }}">
                                {{ $user->accountStatusLabel() }}
                            </span>
                        </div>
                        <span class="shrink-0 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">
                            {{ $user->roleLabel() }}
                        </span>
                    </div>

                    <dl class="mt-3 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Tipo de perfil</dt>
                            <dd class="mt-1 break-words text-gray-800">{{ $user->tipo_usuario ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Clave o plaza</dt>
                            <dd class="mt-1 break-words text-gray-800">{{ $user->clave_presupuestal ?? $user->plaza_jornada ?? '—' }}</dd>
                        </div>
                    </dl>

                    @if (auth()->user()->isAdmin())
                        <div class="mt-4 flex flex-col gap-2 border-t border-gray-100 pt-3 sm:flex-row">
                            <a href="{{ route('admin.users.edit', $user) }}"
                                class="inline-flex justify-center rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 sm:flex-1">
                                Editar
                            </a>
                            <form action="{{ route('admin.users.destroy', $user) }}" method="POST"
                                onsubmit="return confirm('¿Eliminar esta cuenta?')" class="sm:flex-1">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="w-full rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50">
                                    Eliminar
                                </button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">
                    Todavía no hay cuentas registradas.
                </p>
            @endforelse
        </div>

        <div class="hidden overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm lg:block">
            <table class="w-full min-w-[920px] text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th scope="col" class="px-5 py-3">Nombre</th>
                        <th scope="col" class="px-5 py-3">Correo</th>
                        <th scope="col" class="px-5 py-3">Rol</th>
                        <th scope="col" class="px-5 py-3">Tipo de perfil</th>
                        <th scope="col" class="px-5 py-3">Clave o plaza</th>
                        <th scope="col" class="px-5 py-3">Estado</th>
                        @if (auth()->user()->isAdmin())
                            <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($users as $user)
                        <tr>
                            <td class="px-5 py-4 font-medium text-gray-900">{{ $user->name }}</td>
                            <td class="px-5 py-4 text-gray-700">{{ $user->email }}</td>
                            <td class="px-5 py-4 text-gray-700">{{ $user->roleLabel() }}</td>
                            <td class="px-5 py-4 text-gray-700">{{ $user->tipo_usuario ?? '—' }}</td>
                            <td class="px-5 py-4 text-gray-700">{{ $user->clave_presupuestal ?? $user->plaza_jornada ?? '—' }}</td>
                            <td class="px-5 py-4">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $user->account_status === \App\Models\User::ACCOUNT_STATUS_PENDING ? 'bg-amber-100 text-amber-800' : ($user->account_status === \App\Models\User::ACCOUNT_STATUS_REJECTED ? 'bg-red-100 text-red-800' : 'bg-emerald-100 text-emerald-800') }}">
                                    {{ $user->accountStatusLabel() }}
                                </span>
                            </td>
                            @if (auth()->user()->isAdmin())
                                <td class="px-5 py-4">
                                    <div class="flex justify-end gap-3">
                                        <a href="{{ route('admin.users.edit', $user) }}"
                                            class="font-semibold text-rose-900 hover:underline">Editar</a>
                                        <form action="{{ route('admin.users.destroy', $user) }}" method="POST"
                                            onsubmit="return confirm('¿Eliminar esta cuenta?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="font-semibold text-red-700 hover:underline">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->isAdmin() ? 7 : 6 }}" class="px-5 py-8 text-center text-gray-500">
                                Todavía no hay cuentas registradas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $users->links() }}</div>
    </section>
@endsection
