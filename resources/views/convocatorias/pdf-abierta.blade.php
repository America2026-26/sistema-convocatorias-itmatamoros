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
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Convocatoria abierta - {{ $convocatoria->titulo }}</title>
    <style>
        @page { margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { color: #202020; font-family: DejaVu Sans, sans-serif; font-size: 8pt; line-height: 1.22; }
        p, h1, h2, h3, h4 { margin: 0; }
        .page { height: 730pt; margin: 24pt auto 20pt; page-break-after: always; position: relative; width: 490pt; }
        .page:last-child { page-break-after: auto; }
        .masthead { border-bottom: 1px solid #aaa; padding-bottom: 7pt; position: relative; }
        .masthead-table, .footer-table { border-collapse: collapse; width: 100%; }
        .masthead-table td, .footer-table td { border: 0; padding: 0; vertical-align: middle; }
        .masthead-table .logo-cell { width: 100%; }
        .masthead-table .direction-cell { display: none; }
        .institution-logo { height: auto; width: 490pt; }
        .direction-logo { display: none; }
        .cover-institution { font-size: 8pt; line-height: 1.4; margin-top: 5pt; text-align: center; text-transform: uppercase; }
        .page-title { background: #333; color: #fff; font-size: 10pt; font-weight: bold; margin-top: 7pt; padding: 5pt 7pt; text-align: center; }
        .cover-title { background: #fff; border: 1px solid #555; color: #222; font-size: 10pt; letter-spacing: .3pt; }
        .page-body { padding-top: 10pt; padding-bottom: 92pt; }
        .page-footer { bottom: -20pt; left: 0; position: absolute; right: 0; }
        .footer-band { display: block; height: 5pt; margin-bottom: 6pt; width: 100%; }
        .footer-table .year-cell { width: 74pt; }
        .footer-table .marks-cell { text-align: right; width: 105pt; }
        .year-logo { height: auto; width: 65pt; }
        .contact { color: #555; font-size: 6pt; line-height: 1.4; text-align: center; }
        .mark-logo { height: 26pt; margin-left: 4pt; vertical-align: middle; }
        .issue-date { font-style: italic; margin-bottom: 8pt; text-align: right; }
        .section-heading { background: #555; color: #fff; font-size: 8.5pt; margin: 8pt 0 5pt; padding: 4pt 6pt; text-align: center; }
        .copy { margin: 5pt 0; text-align: justify; }
        .compact { font-size: 8pt; line-height: 1.17; }
        .details-table, .annex-table { border-collapse: collapse; width: 100%; }
        .details-table { margin: 5pt 0; }
        .details-table th, .details-table td, .annex-table th, .annex-table td { border: 1px solid #555; padding: 4pt; vertical-align: top; }
        .details-table th { background: #eee; font-weight: bold; text-align: left; }
        .plaza-table th, .plaza-table td { font-size: 7pt; padding: 3pt; text-align: center; }
        .plaza-list { margin-top: 5pt; }
        .plaza-list ul, .plain-list { margin: 3pt 0 0; padding-left: 15pt; }
        .plaza-list li, .plain-list li { margin-bottom: 2pt; }
        .knowledge-list { margin: 3pt 0 0; padding-left: 13pt; }
        .requirements { margin-top: 6pt; }
        .requirements p { margin: 4pt 0; text-align: justify; }
        .conditions { margin: 0; padding-left: 16pt; }
        .conditions > li { margin: 0 0 8pt; padding-left: 2pt; text-align: justify; }
        .quote { font-style: italic; margin: 5pt 0 0 5pt; }
        .quote ol { margin: 4pt 0; padding-left: 15pt; }
        .timeline-table th { width: 43%; }
        .timeline-table td, .timeline-table th { padding: 4pt; }
        .signoff { margin-top: 30pt; text-align: center; }
        .signoff p { margin: 8pt 0; }
        .annex-title { font-size: 7pt; font-weight: bold; margin-bottom: 6pt; text-transform: uppercase; }
        .annex-table { font-size: 6.4pt; line-height: 1.12; }
        .annex-table th { background: #eee; text-align: center; text-transform: uppercase; }
        .annex-table td { padding: 2.5pt; }
        .annex-two { font-size: 5.9pt; }
        .annex-two th, .annex-two td { padding: 2pt; }
        .center { text-align: center; }
        .right { text-align: right; }
        .signature-space { height: 85pt; }
        .signature-line { border-top: 1px solid #333; display: inline-block; margin-top: 25pt; padding-top: 5pt; width: 250pt; }
        .small-note { font-size: 7pt; font-weight: bold; margin: 5pt 0; }
    </style>
</head>
<body>
    <section class="page">
        <header class="masthead">
            <table class="masthead-table">
                <tr>
                    <td class="logo-cell"><img class="institution-logo" src="{{ public_path('images/convocatorias/encabezado-completo-pdf.png') }}" alt="Secretaría de Educación Pública y Tecnológico Nacional de México"></td>
                    <td class="direction-cell"><img class="direction-logo" src="{{ public_path('images/convocatorias/direccion-general.png') }}" alt="Dirección General"></td>
                </tr>
            </table>
            <div class="cover-institution">Subsecretaría de Educación Superior<br>Tecnológico Nacional de México</div>
            <h1 class="page-title cover-title">Convocatoria abierta</h1>
        </header>
        <main class="page-body compact">
            <p class="issue-date">
                {{ $details['lugar_emision'] ?? 'Lugar' }}
                @if (isset($details['fecha_emision']))
                    , {{ \Carbon\Carbon::parse($details['fecha_emision'])->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y') }}
                @else
                    y fecha
                @endif
            </p>
            <h2 class="section-heading">Convocatoria {{ $isTeaching ? 'Docente' : 'No Docente' }} N° {{ $details['numero_convocatoria'] ?? 'Pendiente de asignar' }}</h2>
            <p class="copy">
                @if ($isTeaching)
                    Con fundamento en la Ley Federal de los Trabajadores al Servicio del Estado, reglamentaria del apartado B) del artículo 123 de la Constitución Política de los Estados Unidos Mexicanos, Ley de Presupuesto, Contabilidad y Gasto Público Federal, Reglamento de las Condiciones Generales de Trabajo del Personal de la Secretaría de Educación Pública, Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, Artículos: 5, 8, 23, 24, 25, 26, 27, 104, 106, 107, inciso a), 108, 120, 121, 123, 124 inciso a), 126, 127, 128, 129, 130 y 131, que establecen los criterios para el ingreso del personal docente, así como el numeral 22 de la Minuta de Revisión Salarial SEP-SNTE 2024 (“así como nuevas contrataciones con base al dictamen de las comisiones dictaminadoras de los planteles. El recurso de la última categoría y nivel disponible será utilizado de acuerdo con las necesidades académicas para la atención de la matrícula de los planteles.”); la Dirección del {{ $details['instituto'] ?? 'Instituto Tecnológico' }}:
                @else
                    Con fundamento en la normatividad laboral e institucional vigente aplicable al personal no docente y de acuerdo con las necesidades de servicio del {{ $details['instituto'] ?? 'Instituto Tecnológico' }}, se convoca a las personas interesadas que cumplan con el perfil y los requisitos de ingreso del puesto que se describe:
                @endif
            </p>
            <h2 class="section-heading">Convoca a concurso abierto</h2>
            @if ($isTeaching)
                <p class="copy">A todas las personas interesadas en participar en la Convocatoria, para cubrir las necesidades académicas y que cumplan con los requisitos reglamentarios de la plaza que a continuación se señala:</p>
                <table class="details-table plaza-table">
                    <thead>
                        <tr>
                            <th>Clave presupuestal de la plaza</th>
                            <th>Descripción de la plaza</th>
                            <th>Salario mensual (concepto 07)</th>
                            <th>Categoría y nivel</th>
                            <th>Horas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($selectedPositions as $position)
                            <tr>
                                <td>{{ $details['clave_presupuestal'] ?? 'Pendiente de asignar' }}</td>
                                <td>{{ $details['descripcion_plaza'] ?? 'No especificada' }}</td>
                                <td>${{ number_format((float) ($details['salario'] ?? $convocatoria->salario ?? 0), 2) }}</td>
                                <td>{{ $details['categoria_nivel'] ?? $convocatoria->categoria_nivel ?? 'No especificada' }}</td>
                                <td>{{ $details['horas'] ?? 'No especificadas' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">Sin plazas capturadas</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <p class="copy">A todas las personas interesadas en participar en esta convocatoria para cubrir la vacante no docente que se describe:</p>
                <table class="details-table plaza-table">
                    <thead>
                        <tr>
                            <th>Grupo del puesto</th>
                            <th>Categoría o nivel</th>
                            <th>Plazas disponibles</th>
                            <th>Jornada y horario</th>
                            <th>Salario mensual</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{{ $details['grupo_puesto'] ?? 'No especificado' }}</td>
                            <td>{{ $details['categoria_nivel'] ?? $convocatoria->categoria_nivel ?? 'No especificada' }}</td>
                            <td>{{ $details['plazas_disponibles'] ?? $convocatoria->plaza_disponible ?? 'No especificadas' }}</td>
                            <td>{{ $details['jornada_horario'] ?? $convocatoria->jornada_horario ?? 'No especificada' }}</td>
                            <td>${{ number_format((float) ($details['salario'] ?? $convocatoria->salario ?? 0), 2) }} MXN</td>
                        </tr>
                    </tbody>
                </table>
            @endif
        </main>
        <footer class="page-footer">
            <img class="footer-band" src="{{ public_path('images/convocatorias/franja-vino-pdf.png') }}" alt="">
            <table class="footer-table"><tr>
                <td class="year-cell"><img class="year-logo" src="{{ public_path('images/convocatorias/margarita-maza-2026-pdf.png') }}" alt="2026, año de Margarita Maza"></td>
                <td class="contact">Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</td>
                <td class="marks-cell"><img class="mark-logo" src="{{ public_path('images/convocatorias/igualdad-laboral-pdf.png') }}" alt=""><img class="mark-logo" src="{{ public_path('images/convocatorias/espacio-libre-plastico-pdf.png') }}" alt=""></td>
            </tr></table>
        </footer>
    </section>

    <section class="page">
        <header class="masthead">
            <table class="masthead-table"><tr><td class="logo-cell"><img class="institution-logo" src="{{ public_path('images/convocatorias/encabezado-completo-pdf.png') }}" alt="Secretaría de Educación Pública y Tecnológico Nacional de México"></td><td class="direction-cell"><img class="direction-logo" src="{{ public_path('images/convocatorias/direccion-general.png') }}" alt="Dirección General"></td></tr></table>
            <h2 class="page-title">{{ $isTeaching ? 'Área de conocimiento, requisitos y perfil' : 'Perfil y requisitos del puesto' }}</h2>
        </header>
        <main class="page-body compact">
            @if ($isTeaching)
                <table class="details-table">
                    <tbody>
                        <tr><th style="width: 38%">Área de conocimiento</th><td><strong>{{ $details['area_conocimiento'] ?? 'No especificada' }}</strong><br><strong>Como referencia, Anexo 1. Seleccionar solo una:</strong><ul class="knowledge-list">@foreach ($knowledgeAreas as $area)<li>{{ $area }} @if (($details['area_conocimiento'] ?? null) === $area)<strong>(seleccionada)</strong>@endif</li>@endforeach</ul></td></tr>
                        <tr><th>Disciplina del área de conocimiento</th><td>{{ $details['area_materia'] ?? 'No especificada' }}</td></tr>
                        <tr><th>Asignaturas (máximo 3 diferentes y pertenecientes al área)</th><td>{{ implode(', ', (array) ($details['asignaturas'] ?? [])) ?: 'No especificadas' }}</td></tr>
                        <tr><th>Jornada de trabajo</th><td>{{ $details['jornada_dias'] ?? 'No especificada' }}</td></tr>
                        <tr><th>Horario de labores</th><td>{{ $details['horario_laboral'] ?? 'No especificado' }}</td></tr>
                        <tr><th>Periodo de contratación</th><td>6 meses, sujeto al cumplimiento satisfactorio de sus obligaciones docentes con fines de permanencia.</td></tr>
                        <tr><th>Adscripción</th><td>{{ $details['adscripcion'] ?? 'No especificada' }}</td></tr>
                        <tr><th>Departamento de adscripción</th><td>{{ $details['departamento_adscripcion'] ?? 'No especificado' }}</td></tr>
                    </tbody>
                </table>
                <section class="requirements">
                    <h3 class="section-heading">Requisitos</h3>
                    <p><strong>Requisitos reglamentarios:</strong> {{ $details['requisitos_reglamentarios'] ?? 'Requisitos reglamentarios por definir.' }}</p>
                    <p>Para el personal adscrito al TecNM federal, en caso de ser aplicable, se considerará como experiencia profesional la Tabla de Equivalencia (Anexo 2).</p>
                </section>
                <section class="requirements">
                    <h3 class="section-heading">Perfil</h3>
                    <p>{{ $details['perfil_academico'] ?? 'Perfil profesional por definir.' }}</p>
                    <p>Contar con carreras afines al área de conocimiento.</p>
                    <p><strong>Nota:</strong> El perfil profesional debe ser acorde a la disciplina del área del conocimiento, es decir, no se requerirán conocimientos específicos ajenos al área de conocimiento.</p>
                </section>
            @else
                <table class="details-table">
                    <tbody>
                        <tr><th style="width: 38%">Grupo del puesto</th><td>{{ $details['grupo_puesto'] ?? 'No especificado' }}</td></tr>
                        <tr><th>Categoría o nivel</th><td>{{ $details['categoria_nivel'] ?? $convocatoria->categoria_nivel ?? 'No especificada' }}</td></tr>
                        <tr><th>Jornada y horario</th><td>{{ $details['jornada_horario'] ?? $convocatoria->jornada_horario ?? 'No especificada' }}</td></tr>
                        <tr><th>Adscripción</th><td>{{ $details['adscripcion'] ?? 'No especificada' }}</td></tr>
                        <tr><th>Escolaridad mínima</th><td>{{ $details['escolaridad_minima'] ?? 'No especificada' }}</td></tr>
                        <tr><th>Competencias requeridas</th><td>{{ $details['competencias'] ?? 'No especificadas' }}</td></tr>
                        <tr><th>Requisitos institucionales de ingreso</th><td>{{ $details['requisitos_ingreso'] ?? 'No especificados' }}</td></tr>
                    </tbody>
                </table>
            @endif
            @if (filled($convocatoria->requisitos_especificos))
                <section class="requirements"><h3><strong>Información adicional</strong></h3><p>{{ $convocatoria->requisitos_especificos }}</p></section>
            @endif
        </main>
        <footer class="page-footer">
            <img class="footer-band" src="{{ public_path('images/convocatorias/franja-vino-pdf.png') }}" alt="">
            <table class="footer-table"><tr><td class="year-cell"><img class="year-logo" src="{{ public_path('images/convocatorias/margarita-maza-2026-pdf.png') }}" alt="2026, año de Margarita Maza"></td><td class="contact">Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</td><td class="marks-cell"><img class="mark-logo" src="{{ public_path('images/convocatorias/igualdad-laboral-pdf.png') }}" alt=""><img class="mark-logo" src="{{ public_path('images/convocatorias/espacio-libre-plastico-pdf.png') }}" alt=""></td></tr></table>
        </footer>
    </section>

    <section class="page">
        <header class="masthead">
            <table class="masthead-table"><tr><td class="logo-cell"><img class="institution-logo" src="{{ public_path('images/convocatorias/encabezado-completo-pdf.png') }}" alt="Secretaría de Educación Pública y Tecnológico Nacional de México"></td><td class="direction-cell"><img class="direction-logo" src="{{ public_path('images/convocatorias/direccion-general.png') }}" alt="Dirección General"></td></tr></table>
            <h2 class="page-title">Condiciones generales para el proceso</h2>
        </header>
        <main class="page-body compact">
            @if ($isTeaching)
                <ol class="conditions">
                    <li>
                        Los aspirantes se someterán a los procedimientos y pruebas para evaluar su capacidad profesional y docente, de acuerdo con el Artículo 129 del Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, que a la letra dice:
                        <div class="quote">
                            <p>“Artículo 129. La Comisión Dictaminadora, determinará a cuáles de las siguientes pruebas específicas deberán someterse los aspirantes:</p>
                            <ol type="a">
                                <li>Crítica escrita del programa de estudios o de investigación correspondiente.</li>
                                <li>Exposición escrita de un tema del programa de un máximo de 20 cuartillas.</li>
                                <li>Exposición oral de los puntos anteriores.</li>
                                <li>Interrogatorio sobre la materia.</li>
                                <li>Prueba didáctica, consistente en una exposición cuyo tema se fijará cuando menos con 48 horas de anticipación.</li>
                                <li>Formulación de un proyecto de investigación sobre un problema determinado.</li>
                                <li>El desarrollo de las prácticas correspondientes.</li>
                            </ol>
                            <p>Los exámenes y pruebas de los concursos serán siempre en igualdad de circunstancias y abiertos al público. Para las pruebas escritas se concederá a los concursantes un plazo no mayor de 15 días hábiles para su presentación.”</p>
                        </div>
                    </li>
                    <li>Los criterios de selección se apegarán a lo establecido en los Artículos 130 y 131 del Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos.</li>
                    <li>En condiciones similares, tendrán preferencia quienes laboran en el Instituto Tecnológico para fortalecer las necesidades académicas frente a grupo.</li>
                </ol>
                <p class="copy" style="border-top: 1px solid #aaa; padding-top: 9pt;">Las fechas, horas y lugares de los exámenes de oposición serán establecidos por la Comisión Dictaminadora y se notificarán a las personas aspirantes que hayan cubierto los requisitos aquí establecidos.</p>
            @else
                <ol class="conditions">
                    <li>La participación está abierta a las personas que acrediten los requisitos y el perfil del puesto descritos en esta convocatoria.</li>
                    <li>La documentación presentada será revisada por la Comisión Dictaminadora conforme a los requisitos institucionales de ingreso.</li>
                    <li>La selección se realizará con base en el cumplimiento del perfil y las competencias requeridas para el puesto, en igualdad de condiciones para las personas participantes.</li>
                    <li>La Comisión Dictaminadora comunicará por los medios oficiales las fechas, horas, lugares y etapas de evaluación aplicables.</li>
                </ol>
            @endif
        </main>
        <footer class="page-footer">
            <img class="footer-band" src="{{ public_path('images/convocatorias/franja-vino-pdf.png') }}" alt="">
            <table class="footer-table"><tr><td class="year-cell"><img class="year-logo" src="{{ public_path('images/convocatorias/margarita-maza-2026-pdf.png') }}" alt="2026, año de Margarita Maza"></td><td class="contact">Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</td><td class="marks-cell"><img class="mark-logo" src="{{ public_path('images/convocatorias/igualdad-laboral-pdf.png') }}" alt=""><img class="mark-logo" src="{{ public_path('images/convocatorias/espacio-libre-plastico-pdf.png') }}" alt=""></td></tr></table>
        </footer>
    </section>

    <section class="page">
        <header class="masthead">
            <table class="masthead-table"><tr><td class="logo-cell"><img class="institution-logo" src="{{ public_path('images/convocatorias/encabezado-completo-pdf.png') }}" alt="Secretaría de Educación Pública y Tecnológico Nacional de México"></td><td class="direction-cell"><img class="direction-logo" src="{{ public_path('images/convocatorias/direccion-general.png') }}" alt="Dirección General"></td></tr></table>
            <h2 class="page-title">Periodos de convocatoria, trámites e inconformidades</h2>
        </header>
        <main class="page-body compact">
            <table class="details-table timeline-table">
                <tbody>
                    <tr><th>Periodo de vigencia de la convocatoria</th><td>{{ $publicationDate->format('d/m/Y') }} al {{ $publicationDeadline->format('d/m/Y') }} (60 días naturales a partir de la publicación).</td></tr>
                    <tr><th>Publicación y recepción de la documentación requerida</th><td>{{ $convocatoria->fecha_inicio->format('d/m/Y') }} al {{ $convocatoria->fecha_fin->format('d/m/Y') }} (10 días hábiles).</td></tr>
                    <tr>
                        <th>{{ $isTeaching ? 'Lugar, fecha y hora de presentación de las pruebas (Artículo 129 del RITPDIT)' : 'Fechas y medios de evaluación' }}</th>
                        <td>
                            @if ($isTeaching)
                                {{ isset($details['fecha_evaluacion']) ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y') : 'Fecha por definir' }},
                                {{ $details['hora_evaluacion'] ?? 'hora por definir' }},
                                {{ $details['lugar_evaluacion'] ?? 'lugar por definir' }}. Se notificará por el medio de comunicación oficial.
                                @if (filled($details['pruebas_evaluacion'] ?? null))
                                    <br><strong>Pruebas indicadas para esta convocatoria:</strong>
                                    <ul class="plain-list">@foreach ((array) $details['pruebas_evaluacion'] as $test)<li>{{ $test }}</li>@endforeach</ul>
                                @endif
                            @else
                                Las fechas, etapas y medios de evaluación aplicables se comunicarán por los medios oficiales a las personas participantes.
                            @endif
                        </td>
                    </tr>
                    <tr><th>Proceso de dictaminación y entrega de dictámenes preliminares</th><td>Al concluir la recepción de documentos, se considerará un mínimo de 15 y un máximo de 30 días naturales.</td></tr>
                    <tr><th>Periodo de inconformidad</th><td>10 días naturales posteriores a la entrega del dictamen preliminar.</td></tr>
                    <tr><th>Fecha límite de entrega del dictamen definitivo</th><td>Sin exceder los 60 días naturales contados a partir del primer día de publicación: {{ $publicationDeadline->format('d/m/Y') }}.</td></tr>
                </tbody>
            </table>
            <p class="small-note">* Estos recuadros no podrán ser modificados.</p>
            <section class="requirements">
                <h3 class="section-heading">Trámites</h3>
                <p>Presentar en el Departamento de Recursos Humanos la solicitud debidamente requisitada y acompañada del Currículum Vitae, adjuntando copia fotostática de los documentos que lo avalen, así como aquella documentación que la persona aspirante crea conveniente integrar para efectos de consolidarlos. Indicar el periodo de recepción de solicitudes.</p>
                @if ($documents !== [])
                    <p><strong>Documentos requeridos en la plataforma</strong></p>
                    <ul class="plain-list">@foreach ($documents as $document)<li><strong>{{ $document['label'] }}:</strong> {{ $document['description'] }}</li>@endforeach</ul>
                @endif
                @if ($isTeaching && filled($details['documentacion_obligatoria'] ?? null))
                    <p><strong>Documentación obligatoria adicional:</strong> {{ $details['documentacion_obligatoria'] }}</p>
                @endif
            </section>
            <section class="requirements">
                <h3 class="section-heading">Inconformidades</h3>
                <p>En caso de inconformidad, después de recibir el Dictamen Preliminar, las personas aspirantes tendrán 10 días naturales para presentar una solicitud de revisión a la Comisión Dictaminadora del Centro de Trabajo, con copia a la Dirección del Instituto Tecnológico o Centro Especializado.</p>
                <p>La Comisión Dictaminadora del Centro de Trabajo analizará las solicitudes de revisión para ratificar o rectificar su Dictamen Preliminar. Este periodo contempla 10 días naturales posteriores al periodo de recepción de las solicitudes, a efecto de emitir el Dictamen Definitivo.</p>
            </section>
        </main>
        <footer class="page-footer">
            <img class="footer-band" src="{{ public_path('images/convocatorias/franja-vino-pdf.png') }}" alt="">
            <table class="footer-table"><tr><td class="year-cell"><img class="year-logo" src="{{ public_path('images/convocatorias/margarita-maza-2026-pdf.png') }}" alt="2026, año de Margarita Maza"></td><td class="contact">Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</td><td class="marks-cell"><img class="mark-logo" src="{{ public_path('images/convocatorias/igualdad-laboral-pdf.png') }}" alt=""><img class="mark-logo" src="{{ public_path('images/convocatorias/espacio-libre-plastico-pdf.png') }}" alt=""></td></tr></table>
        </footer>
    </section>

    <section class="page">
        <header class="masthead">
            <table class="masthead-table"><tr><td class="logo-cell"><img class="institution-logo" src="{{ public_path('images/convocatorias/encabezado-completo-pdf.png') }}" alt="Secretaría de Educación Pública y Tecnológico Nacional de México"></td><td class="direction-cell"><img class="direction-logo" src="{{ public_path('images/convocatorias/direccion-general.png') }}" alt="Dirección General"></td></tr></table>
            <h2 class="page-title">Resultados</h2>
        </header>
        <main class="page-body">
            <p class="copy">La Comisión Dictaminadora entregará por escrito a la Dirección del Instituto Tecnológico o Centro Especializado y a la Organización Sindical, los resultados del concurso dentro de los 30 días naturales siguientes a la celebración de este, para su conocimiento.</p>
            <p class="copy">Aquí incluir el texto de equidad de género sobre no pedir exámenes etc.</p>
            <div class="signoff">
                <p><strong>ATENTAMENTE</strong></p>
                <p><strong><em>Excelencia en Educación Tecnológica®</em></strong></p>
                <div class="signature-space"></div>
                <p><strong>Nombre del (la) Director(a), firma y sello de la Dirección del Instituto o Centro</strong></p>
            </div>
        </main>
        <footer class="page-footer">
            <img class="footer-band" src="{{ public_path('images/convocatorias/franja-vino-pdf.png') }}" alt="">
            <table class="footer-table"><tr><td class="year-cell"><img class="year-logo" src="{{ public_path('images/convocatorias/margarita-maza-2026-pdf.png') }}" alt="2026, año de Margarita Maza"></td><td class="contact">Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</td><td class="marks-cell"><img class="mark-logo" src="{{ public_path('images/convocatorias/igualdad-laboral-pdf.png') }}" alt=""><img class="mark-logo" src="{{ public_path('images/convocatorias/espacio-libre-plastico-pdf.png') }}" alt=""></td></tr></table>
        </footer>
    </section>

    <section class="page">
        <header class="masthead">
            <table class="masthead-table"><tr><td class="logo-cell"><img class="institution-logo" src="{{ public_path('images/convocatorias/encabezado-completo-pdf.png') }}" alt="Secretaría de Educación Pública y Tecnológico Nacional de México"></td><td class="direction-cell"><img class="direction-logo" src="{{ public_path('images/convocatorias/direccion-general.png') }}" alt="Dirección General"></td></tr></table>
            <h2 class="page-title">{{ $isTeaching ? 'Anexo 1' : 'Criterios del puesto' }}</h2>
        </header>
        <main class="page-body compact">
            @if ($isTeaching)
                <p class="annex-title">Anexo 1. Consideraciones para el procedimiento en la estructura de la convocatoria referida al área de conocimiento, necesidades académicas y perfil profesional a contratar.</p>
                <table class="annex-table">
                    <thead><tr><th style="width: 30%">Paso</th><th style="width: 30%">Descripción</th><th style="width: 40%">Observación</th></tr></thead>
                    <tbody>
                        <tr><th>1. Detectar las necesidades académicas a cubrir.</th><td>Se refiere a las asignaturas que se requiere contratar.</td><td><ul class="plain-list"><li>Cálculo diferencial</li><li>Estática</li><li>Electricidad y magnetismo</li><li>Química</li><li>Probabilidad y estadística</li></ul></td></tr>
                        <tr><th>2. Agrupar las asignaturas por disciplina (carrera o plan de estudio o programa educativo).</th><td>Se refiere a determinar en cuál de las Ingenierías, Licenciatura o Posgrado se va a utilizar el recurso a contratar.</td><td>Debe haber una lógica. Si se enlistan en una convocatoria asignaturas de Ingeniería de Materiales con otras de licenciatura en administración o Ingeniería Electrónica, entonces se está orientando la convocatoria y por lo tanto el reclutamiento pierde sentido, porque lo que le interesa a la autoridad directiva es el candidato, no la calidad académica.</td></tr>
                        <tr><th>3. Se ubica la disciplina (carrera o plan de estudio o programa educativo) definida en el área de conocimiento.</th><td>Agrupadas las asignaturas en la disciplina, se está en posibilidad de definir el área de conocimiento correspondiente.</td><td>Áreas de conocimiento:<ul class="plain-list">@foreach ($knowledgeAreas as $area)<li>{{ $area }}</li>@endforeach</ul></td></tr>
                        <tr><th>4. Definición de los perfiles profesionales.</th><td>Definidos los tres puntos anteriores, se procede a definir los perfiles profesionales afines que serán admitidos para los concursos de oposición.</td><td>Si los candidatos no satisfacen los perfiles profesionales afines, no deberán considerarse como aspirantes a los concursos.</td></tr>
                    </tbody>
                </table>
            @else
                <p class="copy">La evaluación de las personas aspirantes se realizará conforme al perfil y los requisitos de ingreso establecidos para este puesto:</p>
                <table class="details-table">
                    <tbody>
                        <tr><th style="width: 38%">Grupo del puesto</th><td>{{ $details['grupo_puesto'] ?? 'No especificado' }}</td></tr>
                        <tr><th>Escolaridad mínima</th><td>{{ $details['escolaridad_minima'] ?? 'No especificada' }}</td></tr>
                        <tr><th>Competencias requeridas</th><td>{{ $details['competencias'] ?? 'No especificadas' }}</td></tr>
                        <tr><th>Requisitos institucionales de ingreso</th><td>{{ $details['requisitos_ingreso'] ?? 'No especificados' }}</td></tr>
                        <tr><th>Información adicional</th><td>{{ $convocatoria->requisitos_especificos ?: 'No se registraron requisitos adicionales.' }}</td></tr>
                    </tbody>
                </table>
            @endif
        </main>
        <footer class="page-footer">
            <img class="footer-band" src="{{ public_path('images/convocatorias/franja-vino-pdf.png') }}" alt="">
            <table class="footer-table"><tr><td class="year-cell"><img class="year-logo" src="{{ public_path('images/convocatorias/margarita-maza-2026-pdf.png') }}" alt="2026, año de Margarita Maza"></td><td class="contact">Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</td><td class="marks-cell"><img class="mark-logo" src="{{ public_path('images/convocatorias/igualdad-laboral-pdf.png') }}" alt=""><img class="mark-logo" src="{{ public_path('images/convocatorias/espacio-libre-plastico-pdf.png') }}" alt=""></td></tr></table>
        </footer>
    </section>

    <section class="page">
        <header class="masthead">
            <table class="masthead-table"><tr><td class="logo-cell"><img class="institution-logo" src="{{ public_path('images/convocatorias/encabezado-completo-pdf.png') }}" alt="Secretaría de Educación Pública y Tecnológico Nacional de México"></td><td class="direction-cell"><img class="direction-logo" src="{{ public_path('images/convocatorias/direccion-general.png') }}" alt="Dirección General"></td></tr></table>
            <h2 class="page-title">{{ $isTeaching ? 'Anexo 2' : 'Documentación requerida' }}</h2>
        </header>
        <main class="page-body compact">
            @if ($isTeaching)
                <p class="annex-title">Anexo 2. Actividades realizadas en los Institutos Tecnológicos consideradas como experiencia profesional (documento del proceso de promoción para el personal docente de los Institutos Tecnológicos, vigente).</p>
                <table class="annex-table annex-two">
                    <thead><tr><th style="width: 5%">No.</th><th style="width: 40%">Actividad</th><th style="width: 23%">Tiempo acreditable en meses</th><th style="width: 32%">Documentos comprobatorios</th></tr></thead>
                    <tbody>
                        @foreach ($annexTwoActivities as $activity)
                            <tr><td class="center">{{ $loop->iteration }}</td><td>{{ $activity[0] }}</td><td class="center">{{ $activity[1] }}</td><td>{{ $activity[2] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="copy">La acreditación de la experiencia profesional se hará por año. Esta acreditación no podrá exceder de un año; sin embargo, cuando se acrediten tiempos menores de un año podrán acumularse los tiempos de acreditación parcial en varios periodos, siempre y cuando no excedan los 12 meses de cada año.</p>
            @else
                <p class="copy">Para participar, adjunta en la plataforma la documentación indicada para esta convocatoria:</p>
                <table class="details-table">
                    <thead><tr><th>Documento</th><th>Descripción</th></tr></thead>
                    <tbody>
                        @foreach ($documents as $document)
                            <tr><td><strong>{{ $document['label'] }}</strong></td><td>{{ $document['description'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="copy">La documentación deberá ser legible y corresponder a la información proporcionada en la postulación.</p>
            @endif
        </main>
        <footer class="page-footer">
            <img class="footer-band" src="{{ public_path('images/convocatorias/franja-vino-pdf.png') }}" alt="">
            <table class="footer-table"><tr><td class="year-cell"><img class="year-logo" src="{{ public_path('images/convocatorias/margarita-maza-2026-pdf.png') }}" alt="2026, año de Margarita Maza"></td><td class="contact">Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br>Tel. (55) 3600-2511, ext. 64851 · direccion@tecnm.mx · www.tecnm.mx</td><td class="marks-cell"><img class="mark-logo" src="{{ public_path('images/convocatorias/igualdad-laboral-pdf.png') }}" alt=""><img class="mark-logo" src="{{ public_path('images/convocatorias/espacio-libre-plastico-pdf.png') }}" alt=""></td></tr></table>
        </footer>
    </section>
</body>
</html>
