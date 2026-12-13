@extends('layouts.app')

@section('title', 'Expedientes de usuarios - Sistema de Convocatorias')

@section('content')
    <section class="mx-auto max-w-6xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
                <p class="text-xs font-semibold uppercase tracking-wide text-rose-900">Administración</p>
                <h1 class="mt-1 text-2xl font-bold text-gray-950">Expedientes de usuarios</h1>
                <p class="mt-1 text-sm text-gray-600">Consulta la información de postulaciones y devuelve expedientes para correcciones antes del dictamen.</p>
            </div>
            <a href="{{ route('admin.dashboard') }}" class="text-sm font-semibold text-rose-900 hover:underline">&larr; Panel de administración</a>
        </header>

        @if (session('status'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="space-y-4">
            @forelse ($users as $user)
                <details class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <summary class="flex cursor-pointer list-none flex-col gap-3 px-5 py-4 transition hover:bg-gray-50 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <h2 class="truncate font-semibold text-gray-950">{{ $user->name }}</h2>
                            <p class="mt-1 truncate text-sm text-gray-600">{{ $user->email }}</p>
                        </div>
                        <span class="inline-flex w-fit shrink-0 rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold text-rose-900">
                            {{ $user->postulaciones->count() }} {{ $user->postulaciones->count() === 1 ? 'expediente' : 'expedientes' }}
                        </span>
                    </summary>

                    <div class="space-y-4 border-t border-gray-100 bg-gray-50/70 p-4 sm:p-5">
                        @foreach ($user->postulaciones as $postulacion)
                            <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                                <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                    <div class="min-w-0">
                                        <span @class([
                                            'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold',
                                            'bg-amber-100 text-amber-900' => $postulacion->estatus === \App\Models\Postulacion::STATUS_PENDING,
                                            'bg-violet-100 text-violet-900' => $postulacion->estatus === \App\Models\Postulacion::STATUS_RETURNED,
                                            'bg-emerald-100 text-emerald-900' => $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED,
                                            'bg-sky-100 text-sky-900' => $postulacion->estatus === \App\Models\Postulacion::STATUS_ADMIN_APPROVED,
                                            'bg-red-100 text-red-900' => $postulacion->estatus === \App\Models\Postulacion::STATUS_REJECTED,
                                            'bg-red-100 text-red-900' => $postulacion->estatus === \App\Models\Postulacion::STATUS_ADMIN_REJECTED,
                                        ])>
                                            {{ match ($postulacion->estatus) {
                                                \App\Models\Postulacion::STATUS_PENDING => 'Pendiente',
                                                \App\Models\Postulacion::STATUS_RETURNED => 'Devuelta para edición',
                                                \App\Models\Postulacion::STATUS_APPROVED => 'Aprobada',
                                                \App\Models\Postulacion::STATUS_REJECTED => 'Rechazada',
                                                \App\Models\Postulacion::STATUS_ADMIN_APPROVED => 'Validada por Administración',
                                                \App\Models\Postulacion::STATUS_ADMIN_REJECTED => 'Rechazada por Administración',
                                                default => ucfirst($postulacion->estatus),
                                            } }}
                                        </span>
                                        <h3 class="mt-2 font-bold text-gray-950">{{ $postulacion->convocatoria->titulo }}</h3>
                                        <p class="mt-1 text-xs text-gray-500">Enviada el {{ $postulacion->created_at->format('d/m/Y H:i') }}</p>
                                    </div>
                                </div>

                                @php($perfil = data_get($postulacion->informacion, 'perfil', []))
                                <dl class="mt-4 grid grid-cols-1 gap-3 rounded-lg bg-slate-50 p-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                                    <div><dt class="text-xs font-semibold text-gray-500">Nombre completo</dt><dd class="mt-1 text-gray-800">{{ $perfil['nombre_completo'] ?? $user->name }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-gray-500">Correo</dt><dd class="mt-1 break-words text-gray-800">{{ $perfil['email'] ?? $user->email }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-gray-500">Clave presupuestal</dt><dd class="mt-1 text-gray-800">{{ $perfil['clave_presupuestal'] ?? $user->clave_presupuestal ?? $user->plaza_jornada ?? 'No proporcionada' }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-gray-500">Diagonal</dt><dd class="mt-1 text-gray-800">{{ $perfil['diagonal'] ?? $user->diagonal ?? 'No proporcionada' }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-gray-500">Antigüedad</dt><dd class="mt-1 text-gray-800">{{ $perfil['antiguedad'] ?? 'No proporcionada' }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-gray-500">CURP</dt><dd class="mt-1 text-gray-800">{{ $perfil['curp'] ?? 'No proporcionada' }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-gray-500">RFC</dt><dd class="mt-1 text-gray-800">{{ $perfil['rfc'] ?? 'No proporcionado' }}</dd></div>
                                </dl>

                                @if (data_get($postulacion->informacion, 'texto'))
                                    <div class="mt-4 rounded-lg bg-slate-50 p-3">
                                        <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Información adicional</h4>
                                        <p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ data_get($postulacion->informacion, 'texto') }}</p>
                                    </div>
                                @endif

                                @if (in_array(auth()->user()->role, \App\Models\User::ADMINISTRATIVE_ROLES, true))
                                    <x-postulacion-pdf-viewer
                                        :postulacion="$postulacion"
                                        :documents="$postulacion->documentos"
                                        document-route="admin.postulaciones.documento-requerido"
                                        heading="Documentos del expediente"
                                        empty-message="No se registraron documentos para esta postulación."
                                    />

                                    <h3 class="mt-5 text-sm font-bold text-slate-900">Historial de envíos</h3>
                                    @foreach ($postulacion->versiones as $version)
                                        <details class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
                                            <summary class="cursor-pointer font-semibold text-slate-900">
                                                Versión {{ str_pad((string) $version->numero_version, 3, '0', STR_PAD_LEFT) }}
                                                <span class="ml-2 text-sm font-normal text-slate-600">
                                                    Enviada el {{ $version->enviado_en?->format('d/m/Y H:i') ?? 'Sin fecha registrada' }}
                                                </span>
                                            </summary>

                                            @if (data_get($version->informacion, 'texto'))
                                                <div class="mt-3 rounded-lg bg-white p-3">
                                                    <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Información adicional de esta versión</h4>
                                                    <p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ data_get($version->informacion, 'texto') }}</p>
                                                </div>
                                            @endif

                                            <ul class="mt-3 space-y-2">
                                                @foreach ($version->documentos ?? [] as $documento)
                                                    <li>
                                                        <a
                                                            href="{{ route('admin.postulaciones.version-documento', [$postulacion, $version, $documento['clave']]) }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            class="flex items-center justify-between rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-800 transition hover:bg-slate-100"
                                                        >
                                                            <span>{{ $documento['nombre'] ?? $documento['clave'] }}</span>
                                                            <span class="text-xs text-rose-900">Ver PDF</span>
                                                        </a>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endforeach
                                @endif

                                @if ($postulacion->devolucion_solicitada_en)
                                    <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3">
                                        <p class="text-sm font-semibold text-amber-950">Solicitud de corrección pendiente</p>
                                        <p class="mt-1 text-xs text-amber-900">
                                            Enviada el {{ $postulacion->devolucion_solicitada_en->format('d/m/Y H:i') }}.
                                        </p>
                                    </div>
                                @endif

                                @if ($postulacion->estatus === \App\Models\Postulacion::STATUS_PENDING && $postulacion->convocatoria->isOpen())
                                    <section class="mt-4 space-y-3 border-t border-gray-100 pt-4">
                                        <div class="grid gap-3 lg:grid-cols-2">
                                            <form action="{{ route('admin.postulaciones.approve-administratively', $postulacion) }}"
                                                method="POST" data-async-page-update
                                                class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                                                @csrf
                                                @method('PATCH')
                                                <h4 class="font-semibold text-emerald-950">Validación administrativa</h4>
                                                <p class="mt-1 text-xs leading-5 text-emerald-900">Al aprobarlo, el expediente quedará reservado para el primer filtro del dictaminador al cerrar recepción.</p>
                                                <button type="submit"
                                                    class="mt-3 w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800">
                                                    Aprobar expediente
                                                </button>
                                            </form>

                                            <form action="{{ route('admin.postulaciones.reject-administratively', $postulacion) }}"
                                                method="POST" data-async-page-update
                                                class="rounded-xl border border-red-200 bg-red-50 p-4">
                                                @csrf
                                                @method('PATCH')
                                                <label for="rechazo-{{ $postulacion->id }}" class="font-semibold text-red-950">
                                                    Motivo de rechazo
                                                </label>
                                                <textarea id="rechazo-{{ $postulacion->id }}" name="comentarios_revision"
                                                    rows="3" required maxlength="5000"
                                                    class="mt-2 w-full rounded-lg border border-red-200 bg-white px-3 py-2 text-sm text-gray-900"
                                                    placeholder="Indica qué falta o por qué no puede continuar..."></textarea>
                                                <button type="submit"
                                                    class="mt-3 w-full rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800">
                                                    Rechazar expediente
                                                </button>
                                            </form>
                                        </div>

                                        @if ($postulacion->convocatoria->acceptsEditingCorrections())
                                            <form action="{{ route('admin.postulaciones.return-for-editing', $postulacion) }}" method="POST"
                                                data-return-form
                                                data-return-user="{{ $user->name }}"
                                                data-return-convocatoria="{{ $postulacion->convocatoria->titulo }}">
                                                @csrf
                                                <button type="button" data-return-open
                                                    class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-900 transition hover:bg-amber-100">
                                                    {{ $postulacion->devolucion_solicitada_en ? 'Aceptar solicitud y devolver para edición' : 'Devolver expediente para edición' }}
                                                </button>
                                            </form>
                                        @else
                                            <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">
                                                El plazo de correcciones terminó dos días antes del cierre. Ya no se puede devolver el expediente.
                                            </p>
                                        @endif
                                    </section>
                                @elseif ($postulacion->estatus === \App\Models\Postulacion::STATUS_PENDING)
                                    <p class="mt-4 border-t border-gray-100 pt-4 text-sm text-gray-500">La convocatoria ya cerró. Los expedientes pendientes serán rechazados automáticamente si venció la recepción.</p>
                                @elseif ($postulacion->estatus === \App\Models\Postulacion::STATUS_RETURNED)
                                    <p class="mt-4 border-t border-gray-100 pt-4 text-sm text-violet-800">Esperando las correcciones del usuario.</p>
                                @endif

                                @if ($postulacion->inconformidad)
                                    @php($inconformidad = $postulacion->inconformidad)
                                    <section class="mt-4 rounded-xl border border-violet-200 bg-violet-50 p-4">
                                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                            <h4 class="font-semibold text-violet-950">Seguimiento de inconformidad</h4>
                                            <span class="w-fit rounded-full bg-white px-3 py-1 text-xs font-semibold text-violet-900">
                                                {{ match ($inconformidad->estatus) {
                                                    \App\Models\Inconformidad::STATUS_PENDING => 'Pendiente de segunda revisión',
                                                    \App\Models\Inconformidad::STATUS_PROCEDENTE => 'Procedente',
                                                    \App\Models\Inconformidad::STATUS_NO_PROCEDENTE => 'No procedente',
                                                    default => ucfirst($inconformidad->estatus),
                                                } }}
                                            </span>
                                        </div>
                                        <p class="mt-2 whitespace-pre-line text-sm text-violet-950">{{ $inconformidad->motivo }}</p>
                                        @if ($inconformidad->comentarios_resolucion)
                                            <p class="mt-3 rounded-lg bg-white/70 p-3 text-sm text-violet-950">
                                                <span class="font-semibold">Resolución:</span>
                                                {{ $inconformidad->comentarios_resolucion }}
                                            </p>
                                        @endif
                                        <x-postulacion-pdf-viewer
                                            :postulacion="$postulacion"
                                            :documents="collect()"
                                            document-route="admin.postulaciones.documento-requerido"
                                            :legacy-url="route('admin.postulaciones.inconformidades.documento', $postulacion)"
                                            legacy-title="PDF de inconformidad"
                                            legacy-aria-label="Mostrar PDF de inconformidad"
                                            :viewer-key="'admin-inconformidad-'.$inconformidad->id"
                                            heading="Documento presentado"
                                        />
                                        <a href="{{ route('admin.postulaciones.inconformidades.documento', ['postulacion' => $postulacion, 'download' => 1]) }}"
                                            class="mt-3 inline-flex rounded-lg border border-violet-300 bg-white px-4 py-2 text-sm font-semibold text-violet-950 transition hover:bg-violet-100">
                                            Descargar PDF de inconformidad
                                        </a>
                                    </section>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </details>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">Todavía no hay usuarios con expedientes enviados.</p>
            @endforelse
        </div>

        <div>{{ $users->links() }}</div>

        <div data-return-modal
            class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm"
            role="dialog" aria-modal="true" aria-labelledby="return-expediente-title"
            aria-describedby="return-expediente-message" aria-hidden="true">
            <div data-return-modal-panel
                class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl sm:p-6">
                <div class="flex items-start gap-4">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-800">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-2" />
                        </svg>
                    </div>
                    <div>
                        <h2 id="return-expediente-title" class="text-lg font-bold text-gray-900">Devolver expediente para edición</h2>
                        <p id="return-expediente-message" data-return-modal-message class="mt-2 text-sm leading-6 text-gray-600">
                            El usuario recibirá una notificación y podrá corregir su expediente.
                        </p>
                    </div>
                </div>
                <div class="mt-5">
                    <label for="return-expediente-comments" class="block text-sm font-semibold text-gray-800">
                        Observaciones para el usuario <span class="text-red-700">*</span>
                    </label>
                    <textarea id="return-expediente-comments" data-return-comments rows="4" required maxlength="5000"
                        class="mt-2 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:border-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-900/20"
                        placeholder="Indica qué documento falta, qué información corregir o qué debe aclararse..."></textarea>
                </div>
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-return-cancel
                        class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-rose-700">
                        Cancelar
                    </button>
                    <button type="button" data-return-confirm
                        class="rounded-lg bg-amber-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-800 focus:outline-none focus:ring-2 focus:ring-amber-700 focus:ring-offset-2">
                        Sí, devolver expediente
                    </button>
                </div>
            </div>
        </div>
    </section>
@endsection
