<header class="sticky top-0 z-50 brand-surface shadow-lg">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-8">
        <a href="{{ url('/') }}" class="flex min-w-0 items-center gap-3">
            <img src="https://dev.matamoros.tecnm.mx/tecnm_itm/sitio/drive/logo-del-tec-guindo-289x300.png"
                alt="Logotipo del Instituto Tecnológico de Matamoros"
                class="h-11 w-auto shrink-0 object-contain sm:h-14">
            <span class="min-w-0">
                <span class="block text-sm font-bold leading-tight sm:text-base">Sistema de Convocatorias</span>
                <span class="hidden text-xs text-white/80 sm:block">Instituto Tecnológico de Matamoros</span>
            </span>
        </a>

        <div class="flex items-center gap-2">
            @auth
                <nav aria-label="Navegación principal" class="hidden items-center gap-1 xl:flex">
                    <a href="{{ route('dashboard') }}"
                        class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="7" rx="1.5" stroke-width="1.8" />
                            <rect x="14" y="3" width="7" height="7" rx="1.5" stroke-width="1.8" />
                            <rect x="3" y="14" width="7" height="7" rx="1.5" stroke-width="1.8" />
                            <rect x="14" y="14" width="7" height="7" rx="1.5" stroke-width="1.8" />
                        </svg>
                        <span>Panel</span>
                    </a>
                    @if (auth()->user()->hasAdministrativeAccess())
                        <a href="{{ route('admin.convocatorias.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                                <path d="M14 3.75v4h4M8 12h8m-8 3h8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Convocatorias</span>
                        </a>
                        <a href="{{ route('admin.users.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <circle cx="9" cy="8" r="3" stroke-width="1.8" />
                                <path d="M3.5 20a5.5 5.5 0 0 1 11 0M16 5.5a3 3 0 0 1 0 5.8M17 14a5 5 0 0 1 3.5 4.8" stroke-width="1.8" stroke-linecap="round" />
                            </svg>
                            <span>Cuentas</span>
                        </a>
                        <a href="{{ route('admin.postulaciones.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path d="M3.5 7.5a2 2 0 0 1 2-2h5l2 2h6a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2v-10Z" stroke-width="1.8" stroke-linejoin="round" />
                                <path d="M3.5 10h17" stroke-width="1.8" stroke-linecap="round" />
                            </svg>
                            <span>Expedientes</span>
                        </a>
                        <a href="{{ route('admin.inconformidades.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path d="M5 5.5h14v11H9l-4 3v-14Z" stroke-width="1.8" stroke-linejoin="round" />
                                <path d="M8 9h8m-8 3h5" stroke-width="1.8" stroke-linecap="round" />
                            </svg>
                            <span>Inconformidades</span>
                        </a>
                        <a href="{{ route('admin.audit-logs.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" stroke-width="1.8" />
                                <path d="M12 7v5l3 2" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Historial</span>
                        </a>

                    @elseif (auth()->user()->role === \App\Models\User::ROLE_REVIEWER)
                        <a href="{{ route('dictaminador.convocatorias.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                                <path d="M14 3.75v4h4M8 12h8m-8 3h8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Convocatorias</span>
                        </a>
                        <a href="{{ route('dictaminador.postulantes.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <circle cx="9" cy="8" r="3" stroke-width="1.8" />
                                <path d="M3.5 20a5.5 5.5 0 0 1 11 0M16 5.5a3 3 0 0 1 0 5.8M17 14a5 5 0 0 1 3.5 4.8" stroke-width="1.8" stroke-linecap="round" />
                            </svg>
                            <span>Postulantes</span>
                        </a>
                        <a href="{{ route('dictaminador.segundo-filtro.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" stroke-width="1.8" />
                                <path d="m8.5 12 2.3 2.3 4.7-5" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Segundo filtro</span>
                        </a>
                        <a href="{{ route('dictaminador.inconformidades.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path d="M5 5.5h14v11H9l-4 3v-14Z" stroke-width="1.8" stroke-linejoin="round" />
                                <path d="M8 9h8m-8 3h5" stroke-width="1.8" stroke-linecap="round" />
                            </svg>
                            <span>Inconformidades</span>
                        </a>
                    @else
                        <a href="{{ route('home') }}#convocatorias" data-applicant-convocatorias-link
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                                <path d="M14 3.75v4h4M8 12h8m-8 3h8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Convocatorias</span>
                        </a>
                        <a href="{{ route('postulaciones.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path d="M8 4h8a2 2 0 0 1 2 2v14H6V6a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                                <path d="M9 4V3h6v1m-4 8 1.5 1.5L16 10" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Mis postulaciones</span>
                        </a>
                    @endif
                </nav>
            @endauth

            @auth
                <div class="relative" data-notifications-menu>
                    <button type="button" data-notifications-toggle aria-controls="notifications-dropdown"
                        aria-expanded="false" aria-label="Notificaciones, {{ $unreadNotificationsCount }} nuevas"
                        class="relative inline-flex h-10 w-10 items-center justify-center rounded-full text-white transition hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
                        </svg>
                        @if ($unreadNotificationsCount > 0)
                            <span
                                class="absolute right-0 top-0 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white">
                                {{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}
                            </span>
                        @endif
                    </button>
                    <div id="notifications-dropdown" data-notifications-dropdown
                        class="absolute right-0 top-full z-50 mt-2 hidden w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-gray-200 bg-white text-gray-800 shadow-xl">
                        <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">Notificaciones</p>
                                <p class="text-xs text-gray-500">
                                    {{ $unreadNotificationsCount }} sin leer
                                </p>
                            </div>
                            <a href="{{ route('notifications.index') }}"
                                class="text-xs font-semibold text-rose-900 hover:underline">Ver todas</a>
                        </div>
                        <div class="max-h-80 overflow-y-auto">
                            @forelse ($recentNotifications as $notification)
                                <a href="{{ route('notifications.show', $notification->id) }}"
                                    class="block border-b border-gray-100 px-4 py-3 transition hover:bg-gray-50 {{ $notification->read_at ? '' : 'bg-rose-50/70' }}">
                                    <span class="flex items-start gap-3">
                                        @if (!$notification->read_at)
                                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-600"
                                                aria-label="No leída"></span>
                                        @else
                                            <span class="mt-1.5 h-2 w-2 shrink-0"></span>
                                        @endif
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-semibold text-gray-900">
                                                {{ data_get($notification->data, 'titulo', 'Notificación') }}
                                            </span>
                                            <span class="mt-0.5 line-clamp-2 block text-xs text-gray-600">
                                                {{ data_get($notification->data, 'mensaje', '') }}
                                            </span>
                                            <time datetime="{{ $notification->created_at->toIso8601String() }}"
                                                class="mt-1 block text-[11px] text-gray-500">
                                                {{ $notification->created_at->format('d/m/Y H:i') }}
                                            </time>
                                        </span>
                                    </span>
                                </a>
                            @empty
                                <p class="px-4 py-8 text-center text-sm text-gray-500">
                                    No tienes notificaciones.
                                </p>
                            @endforelse
                        </div>
                        <a href="{{ route('notifications.index') }}"
                            class="block bg-gray-50 px-4 py-3 text-center text-sm font-semibold text-gray-700 transition hover:bg-gray-100">
                            Abrir bandeja de notificaciones
                        </a>
                    </div>
                </div>

                <div class="relative flex items-center gap-2" data-profile-menu>
                    <button type="button" data-profile-toggle aria-controls="profile-menu" aria-expanded="false"
                        aria-label="Abrir menú del perfil"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-white/30 bg-white/10 text-white transition hover:border-white/50 hover:bg-white/20 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        @if (auth()->user()->profile_photo_path)
                            <img src="{{ route('profile.photo', ['v' => auth()->user()->profile_photo_path]) }}" alt=""
                                class="h-full w-full rounded-full object-cover">
                        @else
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7"
                                    d="M20 21a8 8 0 0 0-16 0m8-10a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z" />
                            </svg>
                        @endif
                    </button>

                    @if (
                            auth()->user()->role === \App\Models\User::ROLE_USER
                            && auth()->user()->tipo_usuario === 'aspirante_docente'
                            && filled(auth()->user()->plaza_jornada)
                        )
                        <div class="hidden min-w-0 items-center gap-2 lg:flex">
                            <span class="max-w-[12rem] truncate text-xs text-white/80">
                                {{ auth()->user()->name }}
                            </span>
                            <span class="shrink-0 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-white">
                                Plaza {{ auth()->user()->plaza_jornada ?? 'N/A' }}
                            </span>
                        </div>
                    @endif

                    @if (
                            auth()->user()->role === \App\Models\User::ROLE_USER
                            && auth()->user()->tipo_usuario === 'aspirante_no_docente'
                        )
                        <div class="hidden min-w-0 items-center gap-2 lg:flex">
                            <span class="max-w-[12rem] truncate text-xs text-white/80">
                                {{ auth()->user()->name }}
                            </span>
                            @if (filled(auth()->user()->clave_presupuestal))
                                <span class="shrink-0 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-white">
                                    Clave {{ auth()->user()->clave_presupuestal }}
                                </span>
                            @endif
                        </div>
                    @endif

                    @if (
                            auth()->user()->role === \App\Models\User::ROLE_REVIEWER
                        )
                        <div class="hidden min-w-0 items-center gap-2 lg:flex">
                            <span class="max-w-[12rem] truncate text-xs text-white/80">
                                {{ auth()->user()->name }}
                            </span>
                            <span class="shrink-0 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-white">
                                Dictaminador
                            </span>
                        </div>
                    @endif

                    @if (auth()->user()->hasAdministrativeAccess())
                        <div class="hidden min-w-0 items-center gap-2 lg:flex">
                            <span class="max-w-[12rem] truncate text-xs text-white/80">
                                {{ auth()->user()->name }}
                            </span>
                            <span class="shrink-0 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-white">
                                {{ auth()->user()->roleLabel() }}
                            </span>
                        </div>
                    @endif

                    <div id="profile-menu" data-profile-dropdown
                        class="absolute right-0 top-full z-50 mt-2 hidden w-64 overflow-hidden rounded-xl border border-gray-200 bg-white py-2 text-gray-800 shadow-xl">
                        <div class="border-b border-gray-100 px-4 pb-3 pt-2">
                            <p class="truncate text-sm font-semibold text-gray-900">{{ auth()->user()->name }}</p>
                            <p class="truncate text-xs text-gray-500">{{ auth()->user()->email }}</p>
                        </div>
                        <div class="space-y-1 p-2">
                            <a href="{{ route('profile.show') }}"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-gray-50">
                                <svg class="h-5 w-5 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M20 21a8 8 0 0 0-16 0m8-10a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z" />
                                </svg>
                                Mi perfil
                            </a>

                            <a href="{{ route('calendario.institucional') }}"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-gray-50">
                                <svg class="h-5 w-5 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z" />
                                </svg>
                                Calendario Institucional
                            </a>

                            <a href="{{ route('notifications.index') }}"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-gray-50">
                                <svg class="h-5 w-5 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
                                </svg>
                                Notificaciones
                            </a>

                            @if (auth()->user()->hasAdministrativeAccess())
                                <div class="my-1 border-t border-gray-100"></div>
                                <a href="{{ route('admin.convocatoria-plantillas.index') }}"
                                    class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-gray-50">
                                    <svg class="h-5 w-5 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Zm7 0v4h4M8 12h8m-8 4h8" />
                                    </svg>
                                    Plantillas de convocatorias
                                </a>
                                <a href="{{ route('admin.catalogos-excel.index') }}"
                                    class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-gray-50">
                                    <svg class="h-5 w-5 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 1 4 17.5v-12Zm0 0v12M8 7h8m-8 4h8m-8 4h5" />
                                    </svg>
                                    Información complementaria
                                </a>
                            @endif

                            <button type="button" data-theme-toggle aria-pressed="false"
                                class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm transition hover:bg-gray-50">
                                <svg data-theme-sun class="hidden h-5 w-5 text-amber-500" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" aria-hidden="true">
                                    <circle cx="12" cy="12" r="4" stroke-width="1.8" />
                                    <path stroke-linecap="round" stroke-width="1.8"
                                        d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42" />
                                </svg>
                                <svg data-theme-moon class="h-5 w-5 text-indigo-500" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z" />
                                </svg>
                                <span data-theme-label>Modo oscuro</span>
                                
                            </button>
                        </div>
                        <div class="border-t border-gray-100 px-2 pt-2">
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" aria-label="Cerrar sesión" title="Cerrar sesión"
                                    class="inline-flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm text-red-700 transition hover:bg-red-50">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M10 17l5-5-5-5m5 5H3m9-9h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7" />
                                    </svg>
                                    Cerrar sesión
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endauth

            @auth
                <button type="button" data-navbar-toggle aria-controls="mobile-navigation" aria-expanded="false"
                    aria-label="Abrir menú de navegación"
                    class="inline-flex items-center justify-center rounded-lg p-2 text-white transition hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-300 xl:hidden">
                    <svg data-menu-icon class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg data-close-icon class="hidden h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            @endauth
        </div>
    </div>

    @auth
        <nav id="mobile-navigation" data-navbar-menu aria-label="Navegación móvil"
            class="hidden border-t border-white/15 px-4 pb-4 pt-2 xl:hidden">
            <a href="{{ route('dashboard') }}"
                class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <rect x="3" y="3" width="7" height="7" rx="1.5" stroke-width="1.8" />
                    <rect x="14" y="3" width="7" height="7" rx="1.5" stroke-width="1.8" />
                    <rect x="3" y="14" width="7" height="7" rx="1.5" stroke-width="1.8" />
                    <rect x="14" y="14" width="7" height="7" rx="1.5" stroke-width="1.8" />
                </svg>
                <span>Mi panel</span>
            </a>
            @if (auth()->user()->hasAdministrativeAccess())
                <a href="{{ route('admin.convocatorias.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M14 3.75v4h4M8 12h8m-8 3h8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Convocatorias</span>
                </a>
                <a href="{{ route('admin.users.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <circle cx="9" cy="8" r="3" stroke-width="1.8" />
                        <path d="M3.5 20a5.5 5.5 0 0 1 11 0M16 5.5a3 3 0 0 1 0 5.8M17 14a5 5 0 0 1 3.5 4.8" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <span>Cuentas</span>
                </a>
                <a href="{{ route('admin.postulaciones.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M3.5 7.5a2 2 0 0 1 2-2h5l2 2h6a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2v-10Z" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M3.5 10h17" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <span>Expedientes</span>
                </a>
                <a href="{{ route('admin.inconformidades.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M5 5.5h14v11H9l-4 3v-14Z" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M8 9h8m-8 3h5" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <span>Inconformidades</span>
                </a>
                <a href="{{ route('admin.audit-logs.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke-width="1.8" />
                        <path d="M12 7v5l3 2" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Historial</span>
                </a>
            @elseif (auth()->user()->role === \App\Models\User::ROLE_REVIEWER)
                <a href="{{ route('dictaminador.convocatorias.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M14 3.75v4h4M8 12h8m-8 3h8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Convocatorias</span>
                </a>
                <a href="{{ route('dictaminador.postulantes.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <circle cx="9" cy="8" r="3" stroke-width="1.8" />
                        <path d="M3.5 20a5.5 5.5 0 0 1 11 0M16 5.5a3 3 0 0 1 0 5.8M17 14a5 5 0 0 1 3.5 4.8" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <span>Postulantes</span>
                </a>
                <a href="{{ route('dictaminador.segundo-filtro.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke-width="1.8" />
                        <path d="m8.5 12 2.3 2.3 4.7-5" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Segundo filtro</span>
                </a>
                <a href="{{ route('dictaminador.inconformidades.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M5 5.5h14v11H9l-4 3v-14Z" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M8 9h8m-8 3h5" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <span>Inconformidades</span>
                </a>
            @else
                <a href="{{ route('home') }}#convocatorias" data-applicant-convocatorias-link
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M14 3.75v4h4M8 12h8m-8 3h8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Convocatorias</span>
                </a>
                <a href="{{ route('postulaciones.index') }}"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm transition hover:bg-white/10">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M8 4h8a2 2 0 0 1 2 2v14H6V6a2 2 0 0 1 2-2Z" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M9 4V3h6v1m-4 8 1.5 1.5L16 10" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Mis postulaciones</span>
                </a>
            @endif
        </nav>
    @endauth
</header>