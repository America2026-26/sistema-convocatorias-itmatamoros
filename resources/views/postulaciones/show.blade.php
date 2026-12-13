@extends('layouts.app')

@section('title', 'Estatus de postulación - Sistema de Convocatorias')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('postulaciones.index') }}" label="Volver a mis postulaciones" />
        @php
            $perfil = data_get($postulacion->informacion, 'perfil', []);
        @endphp
        @if (session('status'))
            <p role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        @if ($postulacion->estatus === \App\Models\Postulacion::STATUS_RETURNED)
            <div class="mt-4 flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-amber-950">El administrador devolvió tu expediente para correcciones. Para modificar documentos o información adicional, usa el botón; el expediente seguirá en solo lectura fuera del formulario.</p>
                <a href="{{ route('postulaciones.edit', $postulacion) }}" class="shrink-0 rounded-lg bg-amber-700 px-4 py-2 text-center text-sm font-semibold text-white transition hover:bg-amber-800">Editar expediente</a>
            </div>
        @endif
        <article class="mt-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-900">{{ $postulacion->convocatoria->tipo_personal }}</span>
            <h1 class="mt-3 text-2xl font-bold text-gray-900">{{ $postulacion->convocatoria->titulo }}</h1>
            <p class="mt-3 text-sm text-gray-600">Enviada el {{ $postulacion->created_at->format('d/m/Y H:i') }}</p>
            <p class="mt-4 inline-flex rounded-full bg-gray-100 px-3 py-1.5 text-sm font-semibold text-gray-800">
                Estatus:
                {{ match ($postulacion->estatus) {
                    \App\Models\Postulacion::STATUS_PENDING => 'Pendiente de validación administrativa',
                    \App\Models\Postulacion::STATUS_RETURNED => 'Devuelta para edición',
                    \App\Models\Postulacion::STATUS_ADMIN_APPROVED => 'Validada por Administración',
                    \App\Models\Postulacion::STATUS_ADMIN_REJECTED => 'Rechazada por Administración',
                    \App\Models\Postulacion::STATUS_APPROVED => 'Aprobada',
                    \App\Models\Postulacion::STATUS_REJECTED => 'Rechazada',
                    default => ucfirst($postulacion->estatus),
                } }}
            </p>
            @if ($postulacion->estatus === \App\Models\Postulacion::STATUS_PENDING)
                @if ($postulacion->devolucion_solicitada_en)
                    <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                        Tu solicitud para corregir el expediente fue enviada el
                        {{ $postulacion->devolucion_solicitada_en->format('d/m/Y H:i') }}. El administrador la revisará.
                    </p>
                @elseif ($postulacion->convocatoria->isOpen())
                    <form action="{{ route('postulaciones.request-editing', $postulacion) }}" method="POST"
                        class="mt-4 flex flex-col gap-3 rounded-lg border border-gray-200 bg-gray-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                        @csrf
                        <p class="text-sm text-gray-700">¿Necesitas corregir tus documentos? Solicita al administrador que habilite la edición antes del cierre.</p>
                        <button type="submit" class="shrink-0 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-900 transition hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-amber-700">
                            Solicitar corrección
                        </button>
                    </form>
                @endif
            @endif
            @if ($postulacion->resultado_final)
                <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-4">
                    <h2 class="font-semibold text-emerald-950">
                        {{ $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED
                            || $postulacion->resultado_definitivo_en
                            || $postulacion->inconformidad?->revisado_en
                            ? 'Dictamen definitivo de la Comisión Dictaminadora'
                            : 'Dictamen preliminar de la Comisión Dictaminadora' }}
                    </h2>
                    <p class="mt-1 text-sm text-emerald-900">
                        {{ $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED ? 'Resultó beneficiado(a)' : 'No resultó beneficiado(a)' }}
                    </p>
                    @if ($postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED)
                        <p class="mt-2 text-sm text-emerald-900">
                            Este dictamen está sujeto a la verificación del proceso administrativo que se realiza ante el Tecnológico Nacional de México.
                        </p>
                    @endif
                    @if (data_get($postulacion->informacion, 'proceso_ejercido'))
                        <p class="mt-2 text-sm text-emerald-900">
                            Proceso ejercido:
                            {{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[data_get($postulacion->informacion, 'proceso_ejercido')] ?? data_get($postulacion->informacion, 'proceso_ejercido') }}
                        </p>
                    @endif
                    @if (
                        $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED
                        && $postulacion->resultado_definitivo_en
                        && ! $postulacion->inconformidad
                    )
                        <p class="mt-2 text-sm text-emerald-900">
                            La Comisión registró el dictamen definitivo firmado una vez concluido el plazo de inconformidad sin una solicitud.
                        </p>
                    @endif
                    @if ($postulacion->documento_resultado_definitivo_path && $postulacion->documento_resultado_definitivo_storage_disk)
                        <a href="{{ route('postulaciones.resultado-definitivo', $postulacion) }}"
                            class="mt-3 inline-flex rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-900">
                            Descargar PDF del dictamen definitivo
                        </a>
                        @if (
                            $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED
                            && $postulacion->documento_resultado_path
                            && $postulacion->documento_resultado_storage_disk
                        )
                            <a href="{{ route('postulaciones.resultado', $postulacion) }}"
                                class="mt-3 inline-flex rounded-lg border border-emerald-300 bg-white px-4 py-2 text-sm font-semibold text-emerald-950 transition hover:bg-emerald-50">
                                Consultar PDF del dictamen preliminar
                            </a>
                        @endif
                    @elseif ($postulacion->inconformidad?->documento_resolucion_path)
                        <a href="{{ route('postulaciones.inconformidades.resolution', $postulacion->inconformidad) }}"
                            class="mt-3 inline-flex rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-900">
                            Descargar resolución definitiva firmada
                        </a>
                    @elseif ($postulacion->documento_resultado_path)
                        <a href="{{ route('postulaciones.resultado', $postulacion) }}"
                            class="mt-3 inline-flex rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-900">
                            {{ $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED
                                ? 'Descargar PDF del dictamen definitivo'
                                : 'Descargar PDF del dictamen preliminar' }}
                        </a>
                    @endif
                </div>
            @endif

            @if ($postulacion->inconformidad)
                @php
                    $inconformidad = $postulacion->inconformidad;
                @endphp
                <section class="mt-4 rounded-xl border border-violet-200 bg-violet-50 p-4 sm:p-5">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <h2 class="font-semibold text-violet-950">Seguimiento de inconformidad</h2>
                        <span @class([
                            'w-fit rounded-full px-3 py-1 text-xs font-semibold',
                            'bg-amber-100 text-amber-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PENDING,
                            'bg-emerald-100 text-emerald-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE,
                            'bg-red-100 text-red-900' => $inconformidad->estatus === \App\Models\Inconformidad::STATUS_NO_PROCEDENTE,
                        ])>
                            {{ match ($inconformidad->estatus) {
                                \App\Models\Inconformidad::STATUS_PENDING => 'Pendiente de revisión por la Comisión',
                                \App\Models\Inconformidad::STATUS_PROCEDENTE => 'Dictamen rectificado',
                                \App\Models\Inconformidad::STATUS_NO_PROCEDENTE => 'Dictamen ratificado',
                                default => ucfirst($inconformidad->estatus),
                            } }}
                        </span>
                    </div>
                    <p class="mt-2 text-sm text-violet-950">{{ $inconformidad->motivo }}</p>
                    @if ($inconformidad->revisado_en)
                        <p class="mt-2 text-xs text-violet-900">Revisada el {{ $inconformidad->revisado_en->format('d/m/Y H:i') }}</p>
                    @endif
                    @if ($inconformidad->estatus === \App\Models\Inconformidad::STATUS_PENDING)
                        @php
                            $resolutionDeadline = $inconformidad->resolutionDeadline($postulacion->convocatoria);
                            $resolutionDeadlineRule = $inconformidad->resolutionDeadlineRule($postulacion->convocatoria);
                        @endphp
                        @if ($resolutionDeadline && $resolutionDeadlineRule)
                            <p class="mt-2 text-sm text-violet-900">
                                {{ $resolutionDeadlineRule }} Fecha límite: {{ $resolutionDeadline->format('d/m/Y') }}.
                            </p>
                            @if ($inconformidad->isResolutionOverdue($postulacion->convocatoria))
                                <p role="status" class="mt-1 text-sm font-semibold text-red-800">
                                    El plazo institucional venció y la inconformidad continúa pendiente de resolución.
                                </p>
                            @endif
                        @else
                            <p role="status" class="mt-2 text-sm text-violet-900">
                                No se pudo calcular el plazo institucional de resolución; administración debe verificar las fechas oficiales de la convocatoria.
                            </p>
                        @endif
                    @endif
                    @if ($inconformidad->comentarios_resolucion)
                        <div class="mt-3 rounded-lg border border-violet-200 bg-white/70 p-3">
                            <h3 class="text-sm font-semibold text-violet-950">Resolución de la Comisión Dictaminadora</h3>
                            <p class="mt-1 whitespace-pre-line text-sm text-violet-900">{{ $inconformidad->comentarios_resolucion }}</p>
                            <p class="mt-2 text-sm font-semibold text-violet-950">
                                Resultado definitivo:
                                {{ $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_APPROVED ? 'Beneficiado(a)' : 'No beneficiado(a)' }}
                            </p>
                            @if (
                                $inconformidad->estatus === \App\Models\Inconformidad::STATUS_PROCEDENTE
                                && $postulacion->resultado_final === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED
                            )
                                <p class="mt-2 text-sm text-violet-900">
                                    La Comisión rectificó el dictamen, pero la resolución definitiva mantiene el resultado no aprobado. Consulta el fundamento y el PDF firmado.
                                </p>
                            @endif
                        </div>
                    @endif

                    @if (
                        $inconformidad->documento_resolucion_path
                        && ! $postulacion->documento_resultado_definitivo_path
                    )
                        <a href="{{ route('postulaciones.inconformidades.resolution', $inconformidad) }}"
                            class="mt-3 inline-flex rounded-lg bg-violet-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-violet-800">
                            Descargar resolución definitiva firmada
                        </a>
                    @endif

                    <x-postulacion-pdf-viewer
                        :postulacion="$postulacion"
                        :documents="collect()"
                        document-route="postulaciones.documento-requerido"
                        :legacy-url="route('postulaciones.inconformidades.documento', $postulacion)"
                        legacy-title="PDF de inconformidad"
                        legacy-aria-label="Mostrar PDF de inconformidad"
                        :viewer-key="'inconformidad-'.$inconformidad->id"
                        heading="Documento presentado"
                    />
                    <a href="{{ route('postulaciones.inconformidades.documento', ['postulacion' => $postulacion, 'download' => 1]) }}"
                        class="mt-3 inline-flex rounded-lg border border-violet-300 bg-white px-4 py-2 text-sm font-semibold text-violet-950 transition hover:bg-violet-100">
                        Descargar PDF de inconformidad
                    </a>
                </section>
            @endif
            @if (! $postulacion->inconformidad && $postulacion->estatus === \App\Models\Postulacion::STATUS_REJECTED)
                <section class="mt-4 rounded-xl border border-sky-200 bg-sky-50 p-4 sm:p-5">
                    <h2 class="font-semibold text-sky-950">Revisión documental del primer filtro</h2>
                    <p class="mt-2 text-sm text-sky-900">
                        El plazo institucional de inconformidad se habilita contra el dictamen preliminar no aprobado del segundo filtro. El rechazo documental del primer filtro no inicia ese plazo.
                    </p>
                </section>
            @endif
            @if (! $postulacion->inconformidad && $postulacion->hasAppealablePreliminaryResult())
                @php
                    $inconformidadDeadline = $postulacion->inconformidadDeadline();
                    $inconformidadPeriodOpen = $postulacion->isInconformidadPeriodOpen();
                @endphp
                <section class="mt-4 rounded-xl border border-violet-200 bg-violet-50 p-4 sm:p-5">
                    <h2 class="font-semibold text-violet-950">Presentar inconformidad</h2>
                    <p class="mt-1 text-sm text-violet-900">
                        Presenta tu escrito dirigido a la Comisión Dictaminadora contra el dictamen preliminar no aprobado del segundo filtro. Adjunta el motivo y el PDF correspondiente. Solo se permite una solicitud por expediente.
                    </p>
                    @if ($inconformidadPeriodOpen)
                        <p class="mt-2 text-sm text-violet-900">
                            Puedes presentarla hasta el {{ $inconformidadDeadline->format('d/m/Y') }}, dentro de los 10 días naturales posteriores a la notificación del dictamen preliminar del segundo filtro.
                        </p>
                    <form action="{{ route('postulaciones.inconformidades.store', $postulacion) }}" method="POST"
                        enctype="multipart/form-data" data-async-page-update class="mt-4 space-y-4">
                        @csrf
                        <label class="block text-sm font-medium text-violet-950">
                            Motivo de inconformidad
                            <textarea name="motivo" rows="5" maxlength="10000" required
                                class="mt-1 block w-full rounded-lg border-violet-300 bg-white text-sm text-gray-900 focus:border-violet-700 focus:ring-violet-700">{{ old('motivo') }}</textarea>
                        </label>
                        <label class="block text-sm font-medium text-violet-950">
                            PDF de inconformidad (máximo 10 MB)
                            <input type="file" name="documento" accept="application/pdf,.pdf" required
                                class="mt-1 block w-full rounded-lg border border-violet-300 bg-white p-2 text-sm text-gray-900">
                        </label>
                        <button type="submit"
                            class="rounded-lg bg-violet-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-violet-800 focus:outline-none focus:ring-2 focus:ring-violet-700 focus:ring-offset-2">
                            Enviar inconformidad
                        </button>
                    </form>
                    @else
                        <p role="status" class="mt-3 text-sm text-violet-900">
                            @if ($inconformidadDeadline)
                                El plazo de 10 días naturales para presentar una inconformidad ya venció el {{ $inconformidadDeadline->format('d/m/Y') }}.
                            @else
                                No se encontró la fecha del dictamen y el plazo para presentar una inconformidad no está disponible.
                            @endif
                        </p>
                        <button type="button" disabled
                            class="mt-3 cursor-not-allowed rounded-lg bg-violet-300 px-4 py-2.5 text-sm font-semibold text-violet-800">
                            Plazo de inconformidad vencido
                        </button>
                    @endif
                </section>
            @endif

            <section class="mt-6 border-t border-gray-100 pt-5">
                <h2 class="font-bold text-gray-900">Información compartida</h2>
                @if ($postulacion->convocatoria->tipo_concurso === 'Cerrada')
                    <div class="mt-3">
                        <h3 class="text-sm font-semibold text-gray-700">Procesos solicitados</h3>
                        <ul class="mt-1 list-inside list-disc text-sm text-gray-700">
                            @foreach ((array) data_get($postulacion->informacion, 'procesos_solicitados', []) as $process)
                                <li>{{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] ?? $process }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-gray-500">Nombre completo</dt><dd class="mt-1 text-gray-900">{{ $perfil['nombre_completo'] ?? trim(collect([$perfil['nombre'] ?? null, $perfil['apellido_paterno'] ?? null, $perfil['apellido_materno'] ?? null])->filter()->implode(' ')) ?: $postulacion->user->name }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Correo</dt><dd class="mt-1 text-gray-900">{{ $perfil['email'] ?? $postulacion->user->email }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Clave presupuestal</dt><dd class="mt-1 text-gray-900">{{ $perfil['clave_presupuestal'] ?? $postulacion->user->clave_presupuestal ?? $postulacion->user->plaza_jornada ?? 'No proporcionada' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Diagonal</dt><dd class="mt-1 text-gray-900">{{ $perfil['diagonal'] ?? $postulacion->user->diagonal ?? 'No proporcionada' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Antigüedad</dt><dd class="mt-1 text-gray-900">{{ $perfil['antiguedad'] ?? 'No proporcionada' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">CURP</dt><dd class="mt-1 text-gray-900">{{ $perfil['curp'] ?? 'No proporcionada' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">RFC</dt><dd class="mt-1 text-gray-900">{{ $perfil['rfc'] ?? 'No proporcionado' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-gray-500">Tipo de perfil</dt><dd class="mt-1 text-gray-900">{{ $perfil['tipo_usuario'] ?? 'No especificado' }}</dd></div>
                </dl>
                @if (data_get($postulacion->informacion, 'texto'))
                    <div class="mt-4">
                        <h3 class="text-sm font-semibold text-gray-700">Información adicional</h3>
                        <p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ data_get($postulacion->informacion, 'texto') }}</p>
                    </div>
                @endif
            </section>

            <x-postulacion-pdf-viewer
                :postulacion="$postulacion"
                :documents="$postulacion->documentos"
                document-route="postulaciones.documento-requerido"
                :legacy-url="$postulacion->documento_path ? route('postulaciones.documento', $postulacion) : null"
                heading="Documentación enviada"
                empty-message="No se registraron documentos para esta postulación."
            />

            @if ($postulacion->comentarios_revision)
                <div class="mt-6 rounded-lg bg-rose-50 p-4">
                    <h2 class="font-semibold text-rose-950">
                        {{ $postulacion->estatus === \App\Models\Postulacion::STATUS_APPROVED ? 'Indicaciones para el segundo filtro' : 'Observaciones' }}
                    </h2>
                    <p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ $postulacion->comentarios_revision }}</p>
                </div>
            @endif
        </article>
    </section>
@endsection
