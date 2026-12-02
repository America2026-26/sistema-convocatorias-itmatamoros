<section class="mx-auto w-full max-w-5xl space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Convocatoria {{ strtolower($convocatoria->tipo_concurso) }} en formato oficial</h1>
            <p class="mt-1 text-sm text-slate-600">El PDF se genera con los datos registrados en el formulario.</p>
        </div>
        <a href="{{ route('convocatorias.pdf', $convocatoria) }}"
            class="inline-flex items-center justify-center border border-rose-900 px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2">
            Descargar convocatoria en PDF
        </a>
    </header>

    <div class="overflow-hidden border border-slate-300 bg-white shadow-sm">
        <iframe
            src="{{ route('convocatorias.pdf.preview', $convocatoria) }}"
            title="Vista previa en PDF de convocatoria {{ strtolower($convocatoria->tipo_concurso) }}"
            class="h-[80vh] min-h-[720px] w-full"
        ></iframe>
    </div>
    <p class="text-center text-sm text-slate-600">
        ¿No se muestra el documento?
        <a href="{{ route('convocatorias.pdf.preview', $convocatoria) }}" target="_blank" rel="noopener"
            class="font-semibold text-rose-900 underline">Abrir la vista previa en otra pestaña</a>.
    </p>

    <div class="flex flex-wrap items-center justify-between gap-4 border border-slate-200 bg-white p-4">
        <div class="min-w-0">
            @if ($postulacionExistente)
                <p class="text-sm text-emerald-800">
                    Ya enviaste una postulación a esta convocatoria.
                    <a href="{{ route('postulaciones.show', $postulacionExistente) }}" class="font-semibold underline">Ver expediente enviado</a>
                </p>
            @elseif (! $convocatoria->isOpen())
                <p class="text-sm text-slate-600">Esta convocatoria no está recibiendo postulaciones actualmente.</p>
            @elseif (auth()->check() && auth()->user()->role === \App\Models\User::ROLE_USER)
                <a href="{{ route('postulaciones.create', $convocatoria) }}"
                    class="inline-flex justify-center rounded-md bg-rose-900 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2">
                    Postularme
                </a>
            @elseif (! auth()->check())
                <p class="text-sm text-slate-600">
                    <a href="{{ route('login') }}" class="font-semibold text-rose-900 hover:underline">Inicia sesión</a>
                    o <a href="{{ route('register') }}" class="font-semibold text-rose-900 hover:underline">crea una cuenta</a> para postularte.
                </p>
            @else
                <p class="text-sm text-slate-600">Las cuentas de dictaminador y administrador no pueden presentar postulaciones.</p>
            @endif
        </div>
    </div>

</section>
