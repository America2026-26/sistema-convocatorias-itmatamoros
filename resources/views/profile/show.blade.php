@extends('layouts.app')

@section('title', 'Mi perfil - Sistema de Convocatorias')

@section('content')
    <section class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6">
            <div class="flex items-center gap-3">
                <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
                <h1 class="text-2xl font-bold text-gray-900">Mi perfil</h1>
            </div>
            <p class="mt-1 text-sm text-gray-600">Información registrada en tu cuenta.</p>
        </div>

        @if (session('status'))
            <p role="status" class="mb-4 max-w-4xl rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </p>
        @endif

        <div class="mr-auto max-w-4xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-lg shadow-slate-900/5">
            <div class="relative overflow-hidden bg-gradient-to-br from-rose-950 via-rose-900 to-rose-800 px-6 py-8 sm:px-8 sm:py-10">
                <span aria-hidden="true" class="pointer-events-none absolute -right-16 -top-24 h-64 w-64 rounded-full border border-white/10"></span>
                <span aria-hidden="true" class="pointer-events-none absolute -bottom-32 right-20 h-56 w-56 rounded-full border border-white/10"></span>
                <div class="relative flex flex-col items-center gap-5 text-center sm:flex-row sm:items-center sm:gap-7 sm:text-left">
                    <button type="button" data-photo-modal-open aria-label="Administrar foto de perfil"
                        aria-haspopup="dialog"
                        class="group relative flex h-28 w-28 shrink-0 items-center justify-center overflow-hidden rounded-full border-4 border-white/80 bg-white/15 text-white shadow-xl shadow-black/20 focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-4 focus:ring-offset-rose-900 sm:h-32 sm:w-32">
                        @if ($user->profile_photo_path)
                            <img src="{{ route('profile.photo', ['v' => $user->profile_photo_path]) }}" alt=""
                                class="h-full w-full object-cover">
                        @else
                            <svg class="h-14 w-14" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M20 21a8 8 0 0 0-16 0m8-10a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z" />
                            </svg>
                        @endif
                        <span class="absolute inset-0 flex items-center justify-center bg-black/55 text-white opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100">
                            <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M4 7h3l2-3h6l2 3h3a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Zm8 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z" />
                            </svg>
                        </span>
                        <span class="absolute bottom-1 right-1 flex h-8 w-8 items-center justify-center rounded-full bg-white text-rose-900 ring-2 ring-rose-900">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M4 7h3l2-3h6l2 3h3a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Zm8 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z" />
                            </svg>
                        </span>
                        <span class="sr-only">Cambiar o administrar foto de perfil</span>
                    </button>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold uppercase tracking-[0.18em] text-rose-100">Perfil de usuario</p>
                        <h2 class="mt-2 break-words text-3xl font-bold tracking-tight text-white sm:text-4xl">{{ $user->name }}</h2>
                        <p class="mt-2 break-words text-base text-rose-100 sm:text-lg">{{ $user->email }}</p>
                        <span class="mt-4 inline-flex rounded-full border border-white/20 bg-white/10 px-3 py-1 text-sm font-semibold capitalize text-white">
                            {{ $user->role }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="px-6 py-6 sm:px-8 sm:py-8">
                <div class="mb-5">
                    <h3 class="text-lg font-bold text-slate-900">Información de la cuenta</h3>
                    <p class="mt-1 text-sm text-slate-500">Datos personales registrados en el sistema.</p>
                </div>

                <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Nombre(s)</dt>
                        <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->nombre ?: 'No registrado' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Apellido paterno</dt>
                        <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->apellido_paterno ?: 'No registrado' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Apellido materno</dt>
                        <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->apellido_materno ?: 'No registrado' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tipo de perfil</dt>
                        <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->tipo_usuario ?: 'No registrado' }}</dd>
                    </div>
                    @if ($user->role === \App\Models\User::ROLE_USER && $user->tipo_usuario === 'aspirante_docente')
                        <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Plaza de Jornada</dt>
                            <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->plaza_jornada ?: 'No registrada' }}</dd>
                        </div>
                    @endif
                    @if ($user->role === \App\Models\User::ROLE_USER && $user->tipo_usuario === 'aspirante_no_docente')
                        <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Clave presupuestal</dt>
                            <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->clave_presupuestal ?: 'No registrada' }}</dd>
                        </div>
                    @endif
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">CURP</dt>
                        <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->curp ?: 'No registrado' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">RFC</dt>
                        <dd class="mt-2 break-words text-base font-medium text-slate-900">{{ $user->rfc ?: 'No registrado' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Rol del sistema</dt>
                        <dd class="mt-2 text-base font-medium capitalize text-slate-900">{{ $user->role }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Sexo</dt>
                        <dd class="mt-2 text-base font-medium capitalize text-slate-900">{{ $user->sexo ?: 'No registrado' }}</dd>
                    </div>
                </dl>
            </div>
        </div>

        <div data-photo-modal
            @if ($errors->has('photo')) data-photo-modal-autopen @endif
            class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm"
            role="dialog" aria-modal="true" aria-labelledby="photo-modal-title" aria-hidden="true">
            <div data-photo-modal-panel
                class="max-h-[min(90vh,48rem)] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="photo-modal-title" class="text-lg font-bold text-gray-900">Foto de perfil</h2>
                        <p class="mt-1 text-sm text-gray-600">Cambia o elimina tu imagen.</p>
                    </div>
                    <button type="button" data-photo-modal-close aria-label="Cerrar ventana"
                        class="rounded-lg p-2 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-rose-700">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 6 12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                @if ($user->profile_photo_path)
                    <div data-photo-current class="mt-5 flex flex-col items-center gap-4">
                        <img src="{{ route('profile.photo', ['v' => $user->profile_photo_path]) }}" alt="Foto de perfil actual"
                            class="h-48 w-48 rounded-full border-4 border-gray-100 object-cover shadow-sm">
                        <div class="flex flex-wrap justify-center gap-3">
                            <button type="button" data-photo-choose
                                class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                                Cambiar foto
                            </button>
                            <form action="{{ route('profile.photo.destroy') }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="rounded-lg border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-700 transition hover:bg-red-50">
                                    Eliminar foto
                                </button>
                            </form>
                        </div>
                    </div>
                @else
                    <div data-photo-empty class="mt-5 flex flex-col items-center gap-4 py-4">
                        <span class="flex h-40 w-40 items-center justify-center rounded-full bg-indigo-100 text-indigo-700">
                            <svg class="h-16 w-16" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M20 21a8 8 0 0 0-16 0m8-10a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z" />
                            </svg>
                        </span>
                        <p class="text-sm text-gray-600">Aún no has elegido una foto.</p>
                        <button type="button" data-photo-choose
                            class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                            Elegir foto
                        </button>
                    </div>
                @endif

                <div data-photo-editor class="mt-5 hidden">
                    <p class="mb-3 text-center text-sm text-gray-600">
                        Arrastra la imagen para moverla y ajusta el zoom al recorte circular.
                    </p>
                    <div data-photo-crop-stage
                        class="relative mx-auto aspect-square w-full max-w-64 touch-none cursor-grab overflow-hidden rounded-full border-4 border-gray-200 bg-white active:cursor-grabbing"
                        aria-label="Área de recorte circular">
                        <canvas data-photo-crop-preview width="256" height="256"
                            aria-label="Vista previa del recorte de foto"
                            class="pointer-events-none absolute inset-0 h-full w-full select-none"></canvas>
                    </div>
                    <label for="photo-zoom" class="mt-4 block text-sm font-semibold text-gray-700">Zoom</label>
                    <input id="photo-zoom" data-photo-zoom type="range" min="1" max="3" step="0.01" value="1"
                        class="mt-2 w-full accent-rose-900">
                    <p class="mt-1 text-xs text-gray-500">El área dentro del círculo será tu foto.</p>
                    <button type="button" data-photo-choose
                        class="mx-auto mt-3 block text-sm font-semibold text-rose-900 hover:underline">
                        Elegir otra imagen
                    </button>

                    @error('photo')
                        <p role="alert" class="mt-3 text-sm text-red-700">{{ $message }}</p>
                    @enderror

                    <form data-photo-upload-form action="{{ route('profile.photo.update') }}" method="POST"
                        enctype="multipart/form-data" class="mt-5 flex flex-wrap justify-center gap-3">
                        @csrf
                        <input data-photo-input id="photo" name="photo" type="file"
                            accept="image/jpeg,image/png,image/webp" class="sr-only">
                        <button type="button" data-photo-cancel-selection
                            class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                            Cancelar
                        </button>
                        <button type="submit" data-photo-submit disabled
                            class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800 disabled:cursor-not-allowed disabled:opacity-50">
                            Guardar foto
                        </button>
                    </form>
                </div>
                <p class="mt-5 text-center text-xs text-gray-500">
                    Solo se admiten JPG, PNG o WebP.
                </p>
            </div>
        </div>
    </section>
@endsection
