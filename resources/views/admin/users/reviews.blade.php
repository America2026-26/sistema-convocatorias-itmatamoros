@extends('layouts.app')

@section('title', 'Revisión de cuentas - Sistema de Convocatorias')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6">
            <x-back-button href="{{ route('admin.users.index') }}" label="Volver a cuentas" />
            <h1 class="mt-3 text-2xl font-bold text-gray-900">Revisión de cuentas</h1>
            <p class="mt-1 max-w-3xl text-sm leading-6 text-gray-600">
                Revisa la información que capturó cada aspirante. Los nombres, CURP y RFC no se contrastan con los archivos Excel; la aprobación o el rechazo queda registrado en la bitácora.
            </p>
        </div>

        @if (session('status'))
            <p role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
                {{ session('status') }}
            </p>
        @endif

        <div class="space-y-4">
            @forelse ($accounts as $account)
                <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex flex-col gap-3 border-b border-gray-100 pb-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <h2 class="break-words text-lg font-semibold text-gray-900">{{ $account->name }}</h2>
                            <p class="mt-1 break-all text-sm text-gray-600">{{ $account->email }}</p>
                            <p class="mt-1 text-xs text-gray-500">
                                Registro: {{ $account->created_at->format('d/m/Y H:i') }}
                            </p>
                        </div>
                        <span class="inline-flex w-fit shrink-0 rounded-full px-3 py-1 text-xs font-semibold {{ $account->account_status === \App\Models\User::ACCOUNT_STATUS_PENDING ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800' }}">
                            {{ $account->accountStatusLabel() }}
                        </span>
                    </div>

                    <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Nombre(s)</dt>
                            <dd class="mt-1 break-words text-gray-900">{{ $account->nombre }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Apellido paterno</dt>
                            <dd class="mt-1 break-words text-gray-900">{{ $account->apellido_paterno }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Apellido materno</dt>
                            <dd class="mt-1 break-words text-gray-900">{{ $account->apellido_materno }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">CURP</dt>
                            <dd class="mt-1 break-all font-mono text-gray-900">{{ $account->curp }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">RFC</dt>
                            <dd class="mt-1 break-all font-mono text-gray-900">{{ $account->rfc }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Diagonal institucional</dt>
                            <dd class="mt-1 break-all font-mono text-gray-900">{{ $account->diagonal }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Tipo de aspirante</dt>
                            <dd class="mt-1 text-gray-900">
                                {{ $account->tipo_usuario === 'aspirante_docente' ? 'Docente' : 'No docente / administrativa' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Sexo</dt>
                            <dd class="mt-1 text-gray-900">{{ \App\Models\User::SEX_LABELS[$account->sexo] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">Plaza identificada</dt>
                            <dd class="mt-1 break-words text-gray-900">{{ $account->plaza_jornada ?? $account->clave_presupuestal ?? 'Sin coincidencia en catálogo' }}</dd>
                        </div>
                    </dl>

                    <div class="mt-5 flex flex-col gap-2 border-t border-gray-100 pt-4 sm:flex-row sm:justify-end">
                        <form action="{{ route('admin.users.reviews.update', $account) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="account_status" value="{{ \App\Models\User::ACCOUNT_STATUS_APPROVED }}">
                            <button type="submit"
                                class="w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-700 focus:ring-offset-2 sm:w-auto">
                                Aprobar cuenta
                            </button>
                        </form>

                        @if ($account->account_status === \App\Models\User::ACCOUNT_STATUS_PENDING)
                            <form action="{{ route('admin.users.reviews.update', $account) }}" method="POST"
                                onsubmit="return confirm('¿Confirmas que deseas rechazar esta solicitud?')">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="account_status" value="{{ \App\Models\User::ACCOUNT_STATUS_REJECTED }}">
                                <button type="submit"
                                    class="w-full rounded-lg border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-700 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-600 focus:ring-offset-2 sm:w-auto">
                                    Rechazar cuenta
                                </button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-gray-300 bg-gray-50 px-5 py-10 text-center">
                    <h2 class="font-semibold text-gray-900">No hay cuentas por revisar</h2>
                    <p class="mt-1 text-sm text-gray-600">Las nuevas solicitudes aparecerán aquí. Las cuentas rechazadas permanecen rechazadas y ya no pueden aprobarse desde esta sección.</p>
                </div>
            @endforelse
        </div>

        <div class="mt-5">{{ $accounts->links() }}</div>
    </section>
@endsection
