<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $convocatoria->titulo }}</title>
    <style>
        @page { margin: 34px 42px; }
        body { color: #202124; font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.45; }
        h1, h2, h3, p { margin: 0; }
        .header { border-bottom: 3px solid #7f1d3f; margin-bottom: 18px; padding-bottom: 12px; text-align: center; }
        .institution { color: #7f1d3f; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .draft { color: #8a4b08; font-size: 9px; font-weight: bold; margin-top: 5px; }
        .title { font-size: 15px; margin-top: 12px; text-transform: uppercase; }
        .subtitle { color: #555; font-size: 11px; margin-top: 4px; }
        .meta { margin: 12px 0; width: 100%; }
        .meta td { padding: 3px 8px 3px 0; vertical-align: top; width: 50%; }
        .section { margin-top: 16px; }
        .section-title { background: #7f1d3f; color: #fff; font-size: 10px; font-weight: bold; padding: 6px 8px; }
        .content { padding: 8px 2px; }
        .grid { width: 100%; border-collapse: collapse; }
        .grid th, .grid td { border: 1px solid #b8b8b8; padding: 5px; text-align: left; vertical-align: top; }
        .grid th { background: #f3f4f6; font-size: 9px; }
        ul { margin: 4px 0 0; padding-left: 18px; }
        li { margin-bottom: 3px; }
        .muted { color: #5b5b5b; }
        .signature { margin-top: 36px; text-align: center; }
        .signature-line { border-top: 1px solid #555; display: inline-block; margin-bottom: 5px; padding-top: 5px; width: 240px; }
        .notice { border: 1px solid #d6a64f; color: #694b0c; margin-top: 20px; padding: 8px; }
    </style>
</head>
<body>
    <header class="header">
        <p class="institution">Sistema de Convocatorias · {{ $details['instituto'] ?? 'Instituto Tecnológico' }}</p>
        <p class="draft">BORRADOR DIGITAL PARA REVISIÓN Y VALIDACIÓN INSTITUCIONAL</p>
        <h1 class="title">
            Convocatoria {{ strtolower($convocatoria->tipo_concurso) }}
            {{ $convocatoria->tipo_concurso === 'Abierta' ? '· Necesidades académicas' : '· Promoción, compactación y regularización' }}
        </h1>
        <p class="subtitle">{{ $convocatoria->titulo }}</p>
    </header>

    <table class="meta">
        <tr>
            <td><strong>Número:</strong> {{ $details['numero_convocatoria'] ?? 'Pendiente de asignar' }}</td>
            <td><strong>Lugar y fecha:</strong> {{ $details['lugar_emision'] ?? 'Pendiente' }}, {{ isset($details['fecha_emision']) ? \Carbon\Carbon::parse($details['fecha_emision'])->format('d/m/Y') : 'Pendiente' }}</td>
        </tr>
        <tr>
            <td><strong>Instituto o centro:</strong> {{ $details['instituto'] ?? 'Pendiente' }}</td>
            <td><strong>Periodo de recepción:</strong> {{ $convocatoria->fecha_inicio->format('d/m/Y') }} al {{ $convocatoria->fecha_fin->format('d/m/Y') }}</td>
        </tr>
    </table>

    <div class="section">
        <h2 class="section-title">Plaza convocada</h2>
        <div class="content">
            @if ($convocatoria->tipo_concurso === 'Abierta')
                <p><strong>Plazas disponibles:</strong> {{ $details['plazas_disponibles'] ?? 'No especificadas' }}</p>
                <table class="grid">
                    <thead>
                        <tr>
                            <th>Código de plaza</th>
                            <th>Descripción</th>
                            <th>Salario mensual</th>
                            <th>Categoría y nivel</th>
                            <th>Jornada</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ((array) ($details['plazas_seleccionadas'] ?? []) as $position)
                            <tr>
                                <td>{{ $position }}</td>
                                <td>{{ $details['area_materia'] ?? \App\Models\Convocatoria::TEACHING_POSITIONS[$position] ?? 'No especificada' }}</td>
                                <td>{{ is_numeric($details['salario'] ?? $convocatoria->salario) ? '$'.number_format((float) ($details['salario'] ?? $convocatoria->salario), 2).' MXN' : 'No especificado' }}</td>
                                <td>{{ $details['categoria_nivel'] ?? 'No especificada' }}</td>
                                <td>{{ $details['jornada_dias'] ?? '' }} · {{ $details['horario_laboral'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p><strong>Plazas disponibles:</strong> {{ $details['plazas_disponibles'] ?? 'No especificadas' }}</p>
                <table class="grid">
                    <thead>
                        <tr>
                            <th>Clave presupuestal</th>
                            <th>Descripción de la plaza</th>
                            <th>Salario mensual</th>
                            <th>Categoría y nivel</th>
                            <th>Horas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{{ $details['clave_presupuestal'] ?? 'No especificada' }}</td>
                            <td>{{ $details['descripcion_plaza'] ?? 'No especificada' }}</td>
                            <td>{{ is_numeric($details['salario'] ?? $convocatoria->salario) ? '$'.number_format((float) ($details['salario'] ?? $convocatoria->salario), 2).' MXN' : 'No especificado' }}</td>
                            <td>{{ $details['categoria_aspirada'] ?? $convocatoria->categoria_nivel }}</td>
                            <td>{{ $details['horas'] ?? 'No especificadas' }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="content"><strong>Procesos disponibles:</strong>
                    @foreach ($convocatoria->availableClosedProcesses() as $process)
                        {{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] }}@if (! $loop->last), @endif
                    @endforeach
                </p>
            @endif
        </div>
    </div>

    @if ($convocatoria->tipo_concurso === 'Abierta')
        <div class="section">
            <h2 class="section-title">Área, perfil y evaluación</h2>
            <div class="content">
                <p><strong>Área de conocimiento:</strong> {{ $details['area_conocimiento'] ?? 'No especificada' }}</p>
                <p><strong>Disciplina:</strong> {{ $details['area_materia'] ?? 'No especificada' }}</p>
                <p><strong>Asignaturas:</strong></p>
                <ul>
                    @foreach ((array) ($details['asignaturas'] ?? []) as $subject)
                        <li>{{ $subject }}</li>
                    @endforeach
                </ul>
                <p><strong>Adscripción:</strong> {{ $details['adscripcion'] ?? 'No especificada' }} · <strong>Departamento:</strong> {{ $details['departamento_adscripcion'] ?? 'No especificado' }}</p>
                <p><strong>Perfil profesional:</strong> {{ $details['perfil_academico'] ?? 'No especificado' }}</p>
                <p><strong>Requisitos reglamentarios:</strong> {{ $details['requisitos_reglamentarios'] ?? 'No especificados' }}</p>
                <p><strong>Evaluación:</strong> {{ isset($details['fecha_evaluacion']) ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y') : 'Pendiente' }} a las {{ $details['hora_evaluacion'] ?? 'Pendiente' }} en {{ $details['lugar_evaluacion'] ?? 'lugar por confirmar' }}.</p>
                <ul>
                    @foreach ((array) ($details['pruebas_evaluacion'] ?? []) as $test)
                        <li>{{ $test }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @else
        <div class="section">
            <h2 class="section-title">Bases del proceso cerrado</h2>
            <div class="content">
                <p><strong>Categoría actual:</strong> {{ $details['categoria_actual'] ?? 'No especificada' }} · <strong>Categoría aspirada:</strong> {{ $details['categoria_aspirada'] ?? 'No especificada' }}</p>
                <p><strong>Fecha y lugar de evaluación:</strong> {{ isset($details['fecha_evaluacion']) ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y') : 'Pendiente' }}, {{ $details['hora_evaluacion'] ?? 'Pendiente' }}, {{ $details['lugar_evaluacion'] ?? 'Pendiente' }}</p>
                <p><strong>Antigüedad mínima:</strong> {{ $details['antiguedad_minima_meses'] ?? 'No especificada' }} meses.</p>
                <p><strong>Constancias de mérito:</strong> {{ $details['constancias_merito'] ?? 'No especificadas' }}</p>
                <p><strong>Comisión dictaminadora:</strong> {{ $details['comision_dictaminadora'] ?? 'No especificada' }}</p>
            </div>
        </div>
    @endif

    <div class="section">
        <h2 class="section-title">Documentación para postular</h2>
        <div class="content">
            <ul>
                @foreach ($documentRequirements as $document)
                    <li><strong>{{ $document['label'] }}:</strong> {{ $document['description'] }}</li>
                @endforeach
                @if ($convocatoria->tipo_concurso === 'Abierta' && filled($details['documentacion_obligatoria'] ?? null))
                    <li><strong>Requisitos adicionales:</strong> {{ $details['documentacion_obligatoria'] }}</li>
                @endif
            </ul>
            @if (filled($convocatoria->requisitos_especificos))
                <p class="content"><strong>Información adicional:</strong> {{ $convocatoria->requisitos_especificos }}</p>
            @endif
        </div>
    </div>

    <div class="section">
        <h2 class="section-title">Periodos y resultados</h2>
        <div class="content">
            <p>La recepción de documentación se realizará dentro del periodo señalado. La Comisión Dictaminadora comunicará a las personas participantes las fechas, horas y lugares aplicables al proceso de evaluación.</p>
            <ul>
                <li>La publicación y recepción de documentos tendrá un plazo de hasta 10 días hábiles.</li>
                <li>La entrega del dictamen preliminar se programará entre 15 y 30 días naturales después del cierre documental.</li>
                <li>Se podrá solicitar revisión dentro de los 10 días naturales posteriores al dictamen preliminar.</li>
                <li>El proceso y sus resultados deberán concluir dentro de los 60 días naturales desde la publicación.</li>
            </ul>
        </div>
    </div>

    <p class="muted">El proceso se sujetará a la normativa laboral e institucional vigente. El área responsable debe verificar las referencias normativas y los términos aplicables antes de publicar.</p>

    <div class="signature">
        <span class="signature-line">Nombre, firma y sello de la Dirección</span>
        <!-- <p>{{ $details['instituto'] ?? 'Instituto Tecnológico o centro' }}</p> -->
    </div>

    <p class="notice">PDF FICTISIO</p>
</body>
</html>
