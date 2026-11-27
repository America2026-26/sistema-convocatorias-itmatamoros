@props(['number', 'title', 'cover' => false])

<article
    id="pagina-{{ $number }}"
    aria-labelledby="pagina-{{ $number }}-titulo"
    class="mx-auto flex min-h-[min(1056px,129.4vw)] w-full max-w-[816px] scroll-mt-28 flex-col border border-slate-300 bg-white px-5 py-5 text-slate-900 shadow-xl shadow-slate-900/10 sm:px-8 sm:py-8 lg:px-11"
>
    <header class="shrink-0 space-y-4 border-b border-slate-300 pb-5">
        <div class="grid grid-cols-[minmax(0,1fr)_4.5rem] items-start gap-3 sm:grid-cols-[minmax(0,1fr)_7rem] sm:gap-6">
            <img
                src="{{ asset('images/convocatorias/encabezado-educacion-tecnm.png') }}"
                alt="Secretaría de Educación Pública y Tecnológico Nacional de México"
                class="h-auto w-full max-w-[28rem]"
            >
            <div class="flex flex-col items-center text-center">
                <img
                    src="{{ asset('images/convocatorias/direccion-general.png') }}"
                    alt=""
                    class="h-auto w-12 sm:w-16"
                >
                <span class="mt-1 text-[9px] font-semibold text-slate-700 sm:text-[10px]">Dirección General</span>
            </div>
        </div>

        @if ($cover)
            <div class="space-y-1 text-center uppercase">
                <p class="text-xs font-medium tracking-wide sm:text-sm">Subsecretaría de Educación Superior</p>
                <p class="text-xs font-medium tracking-wide sm:text-sm">Tecnológico Nacional de México</p>
            </div>
        @endif

        <h2
            id="pagina-{{ $number }}-titulo"
            @class([
                'px-3 py-2 text-center font-bold uppercase',
                'border border-slate-500 text-sm tracking-wide sm:text-base' => $cover,
                'bg-slate-800 px-4 py-2 text-sm text-white sm:text-base' => ! $cover,
            ])
        >
            {{ $title }}
        </h2>
    </header>

    <div class="flex-1 py-5">
        {{ $slot }}
    </div>

    <footer class="mt-auto shrink-0 space-y-3 border-t border-slate-300 pt-3">
        <img src="{{ asset('images/convocatorias/franja-vino.png') }}" alt="" class="h-auto w-full">
        <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
            <img
                src="{{ asset('images/convocatorias/margarita-maza-2026.png') }}"
                alt="2026, año de Margarita Maza"
                class="mx-auto h-auto w-28 sm:mx-0"
            >
            <div class="text-center text-[8px] leading-4 text-slate-600 sm:text-left">
                <p>Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.</p>
                <p>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</p>
            </div>
            <div class="flex items-center justify-center gap-2">
                <img
                    src="{{ asset('images/convocatorias/igualdad-laboral.png') }}"
                    alt="Norma Mexicana en Igualdad Laboral y No Discriminación"
                    class="h-10 w-10 object-contain"
                >
                <img
                    src="{{ asset('images/convocatorias/espacio-libre-plastico.png') }}"
                    alt="Espacio libre de plástico"
                    class="h-10 w-16 object-contain"
                >
            </div>
        </div>
        <nav class="flex items-center justify-between border-t border-slate-200 pt-2 text-xs">
            @if ($number > 1)
                <a href="#pagina-{{ $number - 1 }}" class="font-semibold text-rose-900 hover:underline focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2">
                    ← Página anterior
                </a>
            @else
                <span></span>
            @endif
            <span class="font-medium text-slate-600">Página {{ $number }} de 7</span>
            @if ($number < 7)
                <a href="#pagina-{{ $number + 1 }}" class="font-semibold text-rose-900 hover:underline focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2">
                    Página siguiente →
                </a>
            @else
                <span></span>
            @endif
        </nav>
    </footer>
</article>