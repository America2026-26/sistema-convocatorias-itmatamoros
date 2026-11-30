@php
    $isTeaching = $convocatoria->tipo_personal === 'Docente';
    $selectedPositions = (array) ($details['plazas_seleccionadas'] ?? []);
    $documents = $convocatoria->applicantDocumentRequirements();
    $publicationDate = isset($details['fecha_emision'])
        ? \Carbon\Carbon::parse($details['fecha_emision'])
        : $convocatoria->fecha_inicio;
    $publicationDeadline = $publicationDate->copy()->addDays(60);
    $knowledgeAreas = \App\Models\Convocatoria::KNOWLEDGE_AREAS;
    $annexTwoActivities = [
        ['Asesoría en concursos de creatividad o innovación tecnológica y/o ciencias básicas (regional y nacional)', '3 meses en regional; 6 meses en nacional', 'Constancia y memoria técnica (creatividad o innovación tecnológica); constancia y diploma (ciencias básicas)'],
        ['Asesoría a empresas bajo acuerdo o bases de coordinación', 'Duración', 'Constancia y acuerdo o bases de coordinación'],
        ['Asesoría en proyectos de emprendedores (PYMES)', 'Duración', 'Constancia y proyecto'],
        ['Asesoría reticular', '6 meses', 'Constancia y programa de trabajo'],
        ['Asesoría/sinodalía de tesis: Licenciatura, Maestría y Doctorado', '3 meses (Licenciatura); 6 meses (Maestría); 12 meses (Doctorado)', 'Constancia o copia de acta'],
        ['Conferencia dictada', '3 meses (local); 6 meses (nacional o internacional)', 'Constancia y conferencia'],
        ['Curso a la industria', 'Duración', 'Constancia y convenio o comisión'],
        ['Curso al personal del mismo subsistema u otros subsistemas', '3 meses', 'Constancia'],
        ['Curso de titulación', '6 meses', 'Constancia'],
        ['Desarrollo o dirección de proyectos de investigación', 'Duración', 'Protocolo, reporte y constancia'],
        ['Diseño y construcción de material y equipo de enseñanza', '6 meses', 'Constancia y memoria técnica'],
        ['Diseño de software', '12 meses', 'Constancia y memoria técnica'],
        ['Dirección o realización de proyectos de desarrollo tecnológico', 'Duración', 'Protocolo, reporte y constancia'],
        ['Elaboración de apuntes, material didáctico y libros', 'Duración', 'Constancia y material'],
        ['Estadía técnica', 'Duración', 'Constancia y reporte'],
        ['Instalación y/o mantenimiento de equipo', '6 meses', 'Constancia'],
        ['Jefe / Auxiliar de taller, laboratorio o área', 'Duración', 'Nombramiento y constancia'],
        ['Monografía elaborada', '6 meses', 'Constancia y monografía'],
        ['Organización de eventos regionales, nacionales o internacionales (responsable)', '3 meses en regional; 6 meses en nacional o internacional', 'Constancia'],
        ['Participación en la dirección y administración de sistemas educativos', 'Duración', 'Nombramiento y constancia'],
        ['Ponencia en eventos académicos', '3 meses (local); 6 meses (nacional)', 'Constancia y ponencia'],
        ['Presidente y secretario de academia', 'Duración', 'Nombramiento y constancia'],
        ['Prototipo elaborado y desarrollado', '12 meses', 'Constancia y memoria técnica'],
        ['Responsable de la revisión de prácticas profesionales (Asesor de Residencias Profesionales)', 'Duración', 'Constancia'],
    ];
@endphp

<section class="mx-auto w-full max-w-[960px] space-y-4">
    <nav aria-label="Navegación por páginas de la convocatoria" class="flex flex-wrap items-center justify-center gap-2 border border-slate-200 bg-white p-3 shadow-sm">
        <span class="text-xs font-semibold uppercase tracking-wide text-slate-600">Páginas</span>
        @foreach (range(1, 7) as $pageNumber)
            <a
                href="#pagina-{{ $pageNumber }}"
                aria-label="Ir a la página {{ $pageNumber }}"
                class="inline-flex h-9 w-9 items-center justify-center border border-slate-300 text-sm font-semibold text-rose-900 transition hover:border-rose-900 hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2"
            >
                {{ $pageNumber }}
            </a>
        @endforeach
    </nav>

    <div class="space-y-6">
        <x-convocatorias.page number="1" title="Convocatoria abierta" :cover="true">
            <div class="space-y-5 text-xs leading-6 sm:text-sm">
                <p class="text-right italic text-slate-700">
                    {{ $details['lugar_emision'] ?? 'Lugar' }}
                    @if (isset($details['fecha_emision']))
                        {{ \Carbon\Carbon::parse($details['fecha_emision'])->locale('es')->translatedFormat('d \de F \de Y') }}
                    @else
                        y fecha
                    @endif
                </p>

                <h3 class="bg-slate-800 px-4 py-2 text-center font-bold text-white">
                    Convocatoria {{ $isTeaching ? 'Docente' : 'No Docente' }} N° {{ $details['numero_convocatoria'] ?? 'Pendiente de asignar' }}
                </h3>
                <p class="text-justify">
                    @if ($isTeaching)
                        Con fundamento en la Ley Federal de los Trabajadores al Servicio del Estado, reglamentaria del apartado B) del artículo 123 de la Constitución Política de los Estados Unidos Mexicanos, Ley de Presupuesto, Contabilidad y Gasto Público Federal, Reglamento de las Condiciones Generales de Trabajo del Personal de la Secretaría de Educación Pública, Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, Artículos: 5, 8, 23, 24, 25, 26, 27, 104, 106, 107, inciso a), 108, 120, 121, 123, 124 inciso a), 126, 127, 128, 129, 130 y 131, que establecen los criterios para el ingreso del personal docente, así como el numeral 22 de la Minuta de Revisión Salarial SEP-SNTE 2024 (“así como nuevas contrataciones con base al dictamen de las comisiones dictaminadoras de los planteles. El recurso de la última categoría y nivel disponible será utilizado de acuerdo con las necesidades académicas para la atención de la matrícula de los planteles.”); la Dirección del {{ $details['instituto'] ?? 'Instituto Tecnológico' }}:
                    @else
                        Con fundamento en la normatividad laboral e institucional vigente aplicable al personal no docente y de acuerdo con las necesidades de servicio del {{ $details['instituto'] ?? 'Instituto Tecnológico' }}, se convoca a las personas interesadas que cumplan con el perfil y los requisitos de ingreso del puesto que se describe:
                    @endif
                </p>

                <h3 class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Convoca a concurso abierto</h3>
                <p class="text-justify">
                    @if ($isTeaching)
                        A todas las personas interesadas en participar en la Convocatoria, para cubrir las necesidades académicas y que cumplan con los requisitos reglamentarios de la plaza que a continuación se señala:
                    @else
                        A todas las personas interesadas en participar en esta convocatoria para cubrir la vacante no docente que se describe:
                    @endif
                </p>

                <div class="overflow-x-auto border border-slate-500">
                    <table class="w-full min-w-[640px] border-collapse text-center text-[10px] leading-4 sm:text-xs">
                        <thead class="bg-slate-100 font-bold uppercase">
                            @if ($isTeaching)
                                <tr>
                                    <th class="border border-slate-500 px-2 py-2">Clave presupuestal de la plaza</th>
                                    <th class="border border-slate-500 px-2 py-2">Descripción de la plaza</th>
                                    <th class="border border-slate-500 px-2 py-2">Salario mensual (concepto 07)</th>
                                    <th class="border border-slate-500 px-2 py-2">Categoría y nivel</th>
                                    <th class="border border-slate-500 px-2 py-2">Horas</th>
                                </tr>
                            @else
                                <tr>
                                    <th class="border border-slate-500 px-2 py-2">Grupo del puesto</th>
                                    <th class="border border-slate-500 px-2 py-2">Categoría o nivel</th>
                                    <th class="border border-slate-500 px-2 py-2">Plazas disponibles</th>
                                    <th class="border border-slate-500 px-2 py-2">Jornada y horario</th>
                                    <th class="border border-slate-500 px-2 py-2">Salario mensual</th>
                                </tr>
                            @endif
                        </thead>
                        <tbody>
                            @if ($isTeaching)
                                @forelse ($selectedPositions as $position)
                                    <tr>
                                        <td class="border border-slate-500 px-2 py-2">{{ $details['clave_presupuestal'] ?? 'Pendiente de asignar' }}</td>
                                        <td class="border border-slate-500 px-2 py-2">{{ $details['descripcion_plaza'] ?? 'No especificada' }}</td>
                                        <td class="border border-slate-500 px-2 py-2">${{ number_format((float) ($details['salario'] ?? $convocatoria->salario ?? 0), 2) }}</td>
                                        <td class="border border-slate-500 px-2 py-2">{{ $details['categoria_nivel'] ?? $convocatoria->categoria_nivel ?? 'No especificada' }}</td>
                                        <td class="border border-slate-500 px-2 py-2">{{ $details['horas'] ?? 'No especificadas' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="border border-slate-500 px-2 py-2 text-slate-500">Sin plazas capturadas</td>
                                    </tr>
                                @endforelse
                            @else
                                <tr>
                                    <td class="border border-slate-500 px-2 py-2">{{ $details['grupo_puesto'] ?? 'No especificado' }}</td>
                                    <td class="border border-slate-500 px-2 py-2">{{ $details['categoria_nivel'] ?? $convocatoria->categoria_nivel ?? 'No especificada' }}</td>
                                    <td class="border border-slate-500 px-2 py-2">{{ $details['plazas_disponibles'] ?? $convocatoria->plaza_disponible ?? 'No especificadas' }}</td>
                                    <td class="border border-slate-500 px-2 py-2">{{ $details['jornada_horario'] ?? $convocatoria->jornada_horario ?? 'No especificada' }}</td>
                                    <td class="border border-slate-500 px-2 py-2">${{ number_format((float) ($details['salario'] ?? $convocatoria->salario ?? 0), 2) }} MXN</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
                <!-- <section class="space-y-2 border-t border-slate-300 pt-3">
                    <h4 class="font-bold uppercase">Plazas de la convocatoria</h4>
                    <p><strong>Vacantes:</strong> {{ $details['plazas_disponibles'] ?? 'No especificadas' }}</p>
                    @if ($selectedPositions !== [])
                        <ul class="list-disc pl-5">
                            @foreach ($selectedPositions as $position)
                                <li>
                                    <span class="font-mono font-semibold">{{ $position }}</span>
                                    @if (isset(\App\Models\Convocatoria::TEACHING_POSITIONS[$position]))
                                        — {{ \App\Models\Convocatoria::TEACHING_POSITIONS[$position] }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section> -->
            </div>
        </x-convocatorias.page>

        <x-convocatorias.page number="2" :title="$isTeaching ? 'Área de conocimiento, requisitos y perfil' : 'Perfil y requisitos del puesto'">
            <div class="space-y-4 text-xs leading-5 sm:text-sm">
                @if ($isTeaching)
                    <div class="overflow-x-auto border border-slate-500">
                        <table class="w-full min-w-[600px] border-collapse">
                            <tbody>
                                <tr>
                                    <th class="w-2/5 border border-slate-500 bg-slate-100 px-3 py-2 text-left align-top">Área de conocimiento</th>
                                    <td class="border border-slate-500 px-3 py-2">
                                        <p class="font-semibold">{{ $details['area_conocimiento'] ?? 'No especificada' }}</p>
                                        <p class="mt-2 font-semibold">Como referencia, Anexo 1. Seleccionar solo una:</p>
                                        <ul class="mt-1 list-disc space-y-1 pl-5">
                                            @foreach ($knowledgeAreas as $area)
                                                <li>{{ $area }} @if (($details['area_conocimiento'] ?? null) === $area)<strong>(seleccionada)</strong>@endif</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Disciplina del área de conocimiento</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['area_materia'] ?? 'No especificada' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Asignaturas (máximo 3 diferentes y pertenecientes al área)</th>
                                    <td class="border border-slate-500 px-3 py-2">
                                        {{ implode(', ', (array) ($details['asignaturas'] ?? [])) ?: 'No especificadas' }}
                                    </td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Jornada de trabajo</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['jornada_dias'] ?? 'No especificada' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Horario de labores</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['horario_laboral'] ?? 'No especificado' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Periodo de contratación</th>
                                    <td class="border border-slate-500 px-3 py-2">6 meses, sujeto al cumplimiento satisfactorio de sus obligaciones docentes con fines de permanencia.</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Adscripción</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['adscripcion'] ?? 'No especificada' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Departamento de adscripción</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['departamento_adscripcion'] ?? 'No especificado' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <section class="space-y-2">
                        <h3 class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Requisitos</h3>
                        <p class="text-justify">
                            <strong>Requisitos reglamentarios:</strong>
                            {{ $details['requisitos_reglamentarios'] ?? 'Escribir el artículo que describe los requisitos reglamentarios correspondientes al nivel y categoría a concursar (Alternativas I y II).' }}
                        </p>
                        <p class="text-justify">
                            Para el personal adscrito al TecNM federal, en caso de ser aplicable, se considerará como experiencia profesional la Tabla de Equivalencia (Anexo 2).
                        </p>
                    </section>

                    <section class="space-y-2">
                        <h3 class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Perfil</h3>
                        <p class="whitespace-pre-line text-justify">{{ $details['perfil_academico'] ?? 'Describir el perfil profesional general requerido.' }}</p>
                        <p>Contar con carreras afines al área de conocimiento.</p>
                        <p class="font-semibold">
                            Nota: El perfil profesional debe ser acorde a la disciplina del área del conocimiento, es decir, no se requerirán conocimientos específicos ajenos al área de conocimiento.
                        </p>
                    </section>
                @else
                    <div class="overflow-x-auto border border-slate-500">
                        <table class="w-full min-w-[600px] border-collapse">
                            <tbody>
                                <tr>
                                    <th class="w-2/5 border border-slate-500 bg-slate-100 px-3 py-2 text-left">Grupo del puesto</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['grupo_puesto'] ?? 'No especificado' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Categoría o nivel</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['categoria_nivel'] ?? $convocatoria->categoria_nivel ?? 'No especificada' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Plazas disponibles</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['plazas_disponibles'] ?? $convocatoria->plaza_disponible ?? 'No especificadas' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Jornada y horario</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['jornada_horario'] ?? $convocatoria->jornada_horario ?? 'No especificada' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Adscripción</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['adscripcion'] ?? 'No especificada' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Escolaridad mínima</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['escolaridad_minima'] ?? 'No especificada' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Competencias requeridas</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['competencias'] ?? 'No especificadas' }}</td>
                                </tr>
                                <tr>
                                    <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Requisitos institucionales de ingreso</th>
                                    <td class="border border-slate-500 px-3 py-2">{{ $details['requisitos_ingreso'] ?? 'No especificados' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif

                @if (filled($convocatoria->requisitos_especificos))
                    <section class="space-y-2 border-t border-slate-300 pt-3">
                        <h3 class="font-bold uppercase">Información adicional</h3>
                        <p class="whitespace-pre-line text-justify">{{ $convocatoria->requisitos_especificos }}</p>
                    </section>
                @endif
            </div>
        </x-convocatorias.page>

        <x-convocatorias.page number="3" title="Condiciones generales para el proceso">
            <div class="space-y-5 text-xs leading-6 sm:text-sm">
                @if ($isTeaching)
                    <ol class="list-decimal space-y-6 pl-5">
                        <li class="pl-1">
                            <p>
                                Los aspirantes se someterán a los procedimientos y pruebas para evaluar su capacidad profesional y docente, de acuerdo con el Artículo 129 del Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, que a la letra dice:
                            </p>
                            <blockquote class="mt-3 space-y-2 pl-3 italic text-slate-700">
                                <p>“Artículo 129. La Comisión Dictaminadora, determinará a cuáles de las siguientes pruebas específicas deberán someterse los aspirantes:</p>
                                <ol class="list-[lower-alpha] space-y-1 pl-5">
                                    <li>Crítica escrita del programa de estudios o de investigación correspondiente.</li>
                                    <li>Exposición escrita de un tema del programa de un máximo de 20 cuartillas.</li>
                                    <li>Exposición oral de los puntos anteriores.</li>
                                    <li>Interrogatorio sobre la materia.</li>
                                    <li>Prueba didáctica, consistente en una exposición cuyo tema se fijará cuando menos con 48 horas de anticipación.</li>
                                    <li>Formulación de un proyecto de investigación sobre un problema determinado.</li>
                                    <li>El desarrollo de las prácticas correspondientes.</li>
                                </ol>
                                <p>
                                    Los exámenes y pruebas de los concursos serán siempre en igualdad de circunstancias y abiertos al público. Para las pruebas escritas se concederá a los concursantes un plazo no mayor de 15 días hábiles para su presentación.”
                                </p>
                            </blockquote>
                        </li>
                        <li class="pl-1">
                            Los criterios de selección se apegarán a lo establecido en los Artículos 130 y 131 del Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos.
                        </li>
                        <li class="pl-1">
                            En condiciones similares, tendrán preferencia quienes laboran en el Instituto Tecnológico para fortalecer las necesidades académicas frente a grupo.
                        </li>
                    </ol>
                    <p class="border-t border-slate-300 pt-4 text-justify">
                        Las fechas, horas y lugares de los exámenes de oposición serán establecidos por la Comisión Dictaminadora y se notificarán a las personas aspirantes que hayan cubierto los requisitos aquí establecidos.
                    </p>
                @else
                    <ol class="list-decimal space-y-6 pl-5">
                        <li class="pl-1">La participación está abierta a las personas que acrediten los requisitos y el perfil del puesto descritos en esta convocatoria.</li>
                        <li class="pl-1">La documentación presentada será revisada por la Comisión Dictaminadora conforme a los requisitos institucionales de ingreso.</li>
                        <li class="pl-1">La selección se realizará con base en el cumplimiento del perfil y las competencias requeridas para el puesto, en igualdad de condiciones para las personas participantes.</li>
                        <li class="pl-1">Las fechas, etapas y medios de evaluación aplicables se comunicarán por los medios oficiales.</li>
                    </ol>
                @endif
            </div>
        </x-convocatorias.page>

        <x-convocatorias.page number="4" title="Periodos de convocatoria, trámites e inconformidades">
            <div class="space-y-5 text-xs leading-5 sm:text-sm">
                <div class="overflow-x-auto border border-slate-500">
                    <table class="w-full min-w-[650px] border-collapse">
                        <tbody>
                            <tr>
                                <th class="w-1/2 border border-slate-500 bg-slate-100 px-3 py-2 text-left">Periodo de vigencia de la convocatoria</th>
                                <td class="border border-slate-500 px-3 py-2">
                                    {{ $publicationDate->format('d/m/Y') }} al {{ $publicationDeadline->format('d/m/Y') }}
                                    (60 días naturales a partir de la publicación).
                                </td>
                            </tr>
                            <tr>
                                <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Publicación y recepción de la documentación requerida</th>
                                <td class="border border-slate-500 px-3 py-2">
                                    {{ $convocatoria->fecha_inicio->format('d/m/Y') }} al {{ $convocatoria->fecha_fin->format('d/m/Y') }} (10 días hábiles).
                                </td>
                            </tr>
                            <tr>
                                <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">{{ $isTeaching ? 'Lugar, fecha y hora de presentación de las pruebas (Artículo 129 del RITPDIT)' : 'Fechas y medios de evaluación' }}</th>
                                <td class="border border-slate-500 px-3 py-2">
                                    @if ($isTeaching)
                                        {{ isset($details['fecha_evaluacion']) ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y') : 'Fecha por definir' }},
                                        {{ $details['hora_evaluacion'] ?? 'hora por definir' }},
                                        {{ $details['lugar_evaluacion'] ?? 'lugar por definir' }}.
                                        Se notificará por el medio de comunicación oficial.
                                        @if (filled($details['pruebas_evaluacion'] ?? null))
                                            <p class="mt-2 font-semibold">Pruebas indicadas para esta convocatoria:</p>
                                            <ul class="list-disc pl-5">
                                                @foreach ((array) $details['pruebas_evaluacion'] as $test)
                                                    <li>{{ $test }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    @else
                                        Las fechas, etapas y medios de evaluación aplicables se comunicarán por los medios oficiales a las personas participantes.
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Proceso de dictaminación y entrega de dictámenes preliminares</th>
                                <td class="border border-slate-500 px-3 py-2">Al concluir la recepción de documentos, se considerará un mínimo de 15 y un máximo de 30 días naturales.</td>
                            </tr>
                            <tr>
                                <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Periodo de inconformidad</th>
                                <td class="border border-slate-500 px-3 py-2">10 días naturales posteriores a la entrega del dictamen preliminar.</td>
                            </tr>
                            <tr>
                                <th class="border border-slate-500 bg-slate-100 px-3 py-2 text-left">Fecha límite de entrega del dictamen definitivo</th>
                                <td class="border border-slate-500 px-3 py-2">Sin exceder los 60 días naturales contados a partir del primer día de publicación: {{ $publicationDeadline->format('d/m/Y') }}.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="font-semibold">* Estos recuadros no podrán ser modificados.</p>

                <section class="space-y-2">
                    <h3 class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Trámites</h3>
                    <p class="text-justify">
                        Presentar en el Departamento de Recursos Humanos la solicitud debidamente requisitada y acompañada del Currículum Vitae, adjuntando copia fotostática de los documentos que lo avalen, así como aquella documentación que la persona aspirante crea conveniente integrar para efectos de consolidarlos. Indicar el periodo de recepción de solicitudes.
                    </p>
                    @if ($documents !== [])
                        <h4 class="pt-2 font-semibold">Documentos requeridos en la plataforma</h4>
                        <ul class="list-disc space-y-1 pl-5">
                            @foreach ($documents as $document)
                                <li><strong>{{ $document['label'] }}:</strong> {{ $document['description'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($isTeaching && filled($details['documentacion_obligatoria'] ?? null))
                        <p class="pt-2">
                            <strong>Documentación obligatoria adicional:</strong>
                            {{ $details['documentacion_obligatoria'] }}
                        </p>
                    @endif
                </section>

                <section class="space-y-2">
                    <h3 class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Inconformidades</h3>
                    <p class="text-justify">
                        En caso de inconformidad, después de recibir el Dictamen Preliminar, las personas aspirantes tendrán 10 días naturales para presentar una solicitud de revisión a la Comisión Dictaminadora del Centro de Trabajo, con copia a la Dirección del Instituto Tecnológico o Centro Especializado.
                    </p>
                    <p class="text-justify">
                        La Comisión Dictaminadora del Centro de Trabajo analizará las solicitudes de revisión para ratificar o rectificar su Dictamen Preliminar. Este periodo contempla 10 días naturales posteriores al periodo de recepción de las solicitudes, a efecto de emitir el Dictamen Definitivo.
                    </p>
                </section>
            </div>
        </x-convocatorias.page>

        <x-convocatorias.page number="5" title="Resultados">
            <div class="flex min-h-[600px] flex-col items-center justify-between gap-10 py-5 text-center text-sm leading-7 sm:min-h-[720px]">
                <div class="w-full space-y-6 text-left">
                    <p class="text-justify">
                        La Comisión Dictaminadora entregará por escrito a la Dirección del Instituto Tecnológico o Centro Especializado y a la Organización Sindical, los resultados del concurso dentro de los 30 días naturales siguientes a la celebración de este, para su conocimiento.
                    </p>
                    <p class="text-justify">La participación y evaluación se realizarán en igualdad de condiciones para todas las personas aspirantes, conforme al perfil y los requisitos de esta convocatoria.</p>
                </div>

                <div class="space-y-3">
                    <p class="font-medium tracking-[0.3em]">ATENTAMENTE</p>
                    <p class="font-semibold italic">Excelencia en Educación Tecnológica®</p>
                </div>

                <p class="max-w-lg font-semibold uppercase">
                    Nombre del (la) Director(a), firma y sello de la Dirección del Instituto o Centro
                </p>
            </div>
        </x-convocatorias.page>

        <x-convocatorias.page number="6" title="Anexo 1">
            <div class="overflow-x-auto text-xs leading-5 sm:text-sm">
                @if ($isTeaching)
                <p class="mb-3 font-semibold uppercase">
                    Anexo 1. Consideraciones para el procedimiento en la estructura de la convocatoria referida al área de conocimiento, necesidades académicas y perfil profesional a contratar.
                </p>
                <table class="w-full min-w-[680px] border-collapse">
                    <thead class="bg-slate-100 uppercase">
                        <tr>
                            <th class="w-[30%] border border-slate-500 px-3 py-2">Paso</th>
                            <th class="w-[30%] border border-slate-500 px-3 py-2">Descripción</th>
                            <th class="w-[40%] border border-slate-500 px-3 py-2">Observación</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th class="border border-slate-500 px-3 py-3 text-left">1. Detectar las necesidades académicas a cubrir.</th>
                            <td class="border border-slate-500 px-3 py-3">Se refiere a las asignaturas que se requiere contratar.</td>
                            <td class="border border-slate-500 px-3 py-3">
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>Cálculo diferencial</li>
                                    <li>Estática</li>
                                    <li>Electricidad y magnetismo</li>
                                    <li>Química</li>
                                    <li>Probabilidad y estadística</li>
                                </ul>
                            </td>
                        </tr>
                        <tr>
                            <th class="border border-slate-500 px-3 py-3 text-left">2. Agrupar las asignaturas por disciplina (carrera o plan de estudio o programa educativo).</th>
                            <td class="border border-slate-500 px-3 py-3">Se refiere a determinar en cuál de las Ingenierías, Licenciatura o Posgrado se va a utilizar el recurso a contratar.</td>
                            <td class="border border-slate-500 px-3 py-3">
                                Debe haber una lógica. Si se enlistan en una convocatoria asignaturas de Ingeniería de Materiales con otras de licenciatura en administración o Ingeniería Electrónica, entonces se está orientando la convocatoria y por lo tanto el reclutamiento pierde sentido, porque lo que le interesa a la autoridad directiva es el candidato, no la calidad académica.
                            </td>
                        </tr>
                        <tr>
                            <th class="border border-slate-500 px-3 py-3 text-left">3. Se ubica la disciplina (carrera o plan de estudio o programa educativo) definida en el área de conocimiento.</th>
                            <td class="border border-slate-500 px-3 py-3">Agrupadas las asignaturas en la disciplina, se está en posibilidad de definir el área de conocimiento correspondiente.</td>
                            <td class="border border-slate-500 px-3 py-3">
                                <p>Áreas de conocimiento:</p>
                                <ul class="mt-1 list-disc space-y-1 pl-5">
                                    @foreach ($knowledgeAreas as $area)
                                        <li>{{ $area }}</li>
                                    @endforeach
                                </ul>
                            </td>
                        </tr>
                        <tr>
                            <th class="border border-slate-500 px-3 py-3 text-left">4. Definición de los perfiles profesionales.</th>
                            <td class="border border-slate-500 px-3 py-3">Definidos los tres puntos anteriores, se procede a definir los perfiles profesionales afines que serán admitidos para los concursos de oposición.</td>
                            <td class="border border-slate-500 px-3 py-3">Si los candidatos no satisfacen los perfiles profesionales afines, no deberán considerarse como aspirantes a los concursos.</td>
                        </tr>
                    </tbody>
                </table>
                @else
                    <div class="space-y-4">
                        <p class="text-justify">
                            La evaluación de las personas aspirantes se realizará conforme al perfil y los requisitos de ingreso establecidos para este puesto.
                        </p>
                        <dl class="overflow-hidden border border-slate-300">
                            <div class="grid grid-cols-1 border-b border-slate-300 sm:grid-cols-[minmax(0,1fr)_2fr]">
                                <dt class="bg-slate-100 px-3 py-2 font-semibold">Grupo del puesto</dt>
                                <dd class="px-3 py-2">{{ $details['grupo_puesto'] ?? 'No especificado' }}</dd>
                            </div>
                            <div class="grid grid-cols-1 border-b border-slate-300 sm:grid-cols-[minmax(0,1fr)_2fr]">
                                <dt class="bg-slate-100 px-3 py-2 font-semibold">Escolaridad mínima</dt>
                                <dd class="px-3 py-2">{{ $details['escolaridad_minima'] ?? 'No especificada' }}</dd>
                            </div>
                            <div class="grid grid-cols-1 border-b border-slate-300 sm:grid-cols-[minmax(0,1fr)_2fr]">
                                <dt class="bg-slate-100 px-3 py-2 font-semibold">Competencias requeridas</dt>
                                <dd class="whitespace-pre-line px-3 py-2">{{ $details['competencias'] ?? 'No especificadas' }}</dd>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_2fr]">
                                <dt class="bg-slate-100 px-3 py-2 font-semibold">Requisitos institucionales de ingreso</dt>
                                <dd class="whitespace-pre-line px-3 py-2">{{ $details['requisitos_ingreso'] ?? 'No especificados' }}</dd>
                            </div>
                        </dl>
                        @if (filled($convocatoria->requisitos_especificos))
                            <section class="space-y-2 border-t border-slate-300 pt-3">
                                <h3 class="font-bold uppercase">Información adicional</h3>
                                <p class="whitespace-pre-line text-justify">{{ $convocatoria->requisitos_especificos }}</p>
                            </section>
                        @endif
                    </div>
                @endif
            </div>
        </x-convocatorias.page>

        <x-convocatorias.page number="7" :title="$isTeaching ? 'Anexo 2' : 'Documentación requerida'">
            <div class="space-y-3 text-[10px] leading-4 sm:text-xs">
                @if ($isTeaching)
                <p class="font-semibold uppercase">
                    Anexo 2. Actividades realizadas en los Institutos Tecnológicos consideradas como experiencia profesional (documento del proceso de promoción para el personal docente de los Institutos Tecnológicos, vigente).
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] border-collapse">
                        <thead class="bg-slate-100 uppercase">
                            <tr>
                                <th class="w-8 border border-slate-500 px-1 py-1.5">No.</th>
                                <th class="w-[40%] border border-slate-500 px-2 py-1.5">Actividad</th>
                                <th class="w-[23%] border border-slate-500 px-2 py-1.5">Tiempo acreditable en meses</th>
                                <th class="w-[37%] border border-slate-500 px-2 py-1.5">Documentos comprobatorios</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($annexTwoActivities as $activity)
                                <tr>
                                    <td class="border border-slate-500 px-1 py-1 text-center">{{ $loop->iteration }}</td>
                                    <td class="border border-slate-500 px-2 py-1">{{ $activity[0] }}</td>
                                    <td class="border border-slate-500 px-2 py-1 text-center">{{ $activity[1] }}</td>
                                    <td class="border border-slate-500 px-2 py-1">{{ $activity[2] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-justify">
                    La acreditación de la experiencia profesional se hará por año. Esta acreditación no podrá exceder de un año; sin embargo, cuando se acrediten tiempos menores de un año podrán acumularse los tiempos de acreditación parcial en varios periodos, siempre y cuando no excedan los 12 meses de cada año.
                </p>
                @else
                    <p class="text-sm leading-6">
                        Para participar, adjunta en la plataforma la documentación indicada para esta convocatoria:
                    </p>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[600px] border-collapse text-xs leading-5 sm:text-sm">
                            <thead class="bg-slate-100 text-left">
                                <tr>
                                    <th class="border border-slate-500 px-3 py-2">Documento</th>
                                    <th class="border border-slate-500 px-3 py-2">Descripción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($documents as $document)
                                    <tr>
                                        <td class="border border-slate-500 px-3 py-2 font-semibold">{{ $document['label'] }}</td>
                                        <td class="border border-slate-500 px-3 py-2">{{ $document['description'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="text-justify">
                        La documentación deberá ser legible y corresponder a la información proporcionada en la postulación.
                    </p>
                @endif
            </div>
        </x-convocatorias.page>
    </div>

    <div class="mx-auto flex w-full max-w-[816px] flex-col gap-4 border border-t-0 border-slate-300 bg-white p-4 shadow-lg shadow-slate-900/5 sm:flex-row sm:items-center sm:justify-between sm:px-8">
        <div class="min-w-0">
            @if ($postulacionExistente)
                <p class="text-sm text-emerald-800">
                    Ya enviaste una postulación a esta convocatoria.
                    <a href="{{ route('postulaciones.show', $postulacionExistente) }}" class="font-semibold underline">Ver expediente enviado</a>
                </p>
            @elseif (! $convocatoria->isOpen())
                <p class="text-sm text-slate-600">Esta convocatoria no está recibiendo postulaciones actualmente.</p>
            @elseif (auth()->check() && auth()->user()->role === \App\Models\User::ROLE_USER)
                <a href="{{ route('postulaciones.create', $convocatoria) }}" class="inline-flex w-full justify-center rounded-md bg-rose-900 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2 sm:w-auto">Postularme</a>
            @elseif (! auth()->check())
                <p class="text-sm text-slate-600">
                    <a href="{{ route('login') }}" class="font-semibold text-rose-900 hover:underline">Inicia sesión</a>
                    o <a href="{{ route('register') }}" class="font-semibold text-rose-900 hover:underline">crea una cuenta</a> para postularte.
                </p>
            @else
                <p class="text-sm text-slate-600">Las cuentas de dictaminador y administrador no pueden presentar postulaciones.</p>
            @endif
        </div>

        <a href="{{ route('convocatorias.pdf', $convocatoria) }}"
            class="inline-flex w-full shrink-0 items-center justify-center border border-rose-900 px-4 py-2.5 text-sm font-semibold text-rose-900 transition hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-800 focus:ring-offset-2 sm:w-auto">
            Descargar convocatoria en PDF
        </a>
    </div>
</section>
