<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $convocatoria->titulo }}</title>
    <style>
        @page { margin: 38px 46px; }
        body { color: #242424; font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.45; }
        h1, h2, h3, p { margin: 0; }
        .header { border-bottom: 3px solid #7f1d3f; margin-bottom: 16px; padding-bottom: 12px; text-align: center; }
        .institution { color: #7f1d3f; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .title { font-size: 15px; line-height: 1.4; margin-top: 12px; text-transform: uppercase; }
        .subtitle { color: #444; font-size: 11px; margin-top: 5px; }
        .meta { border-collapse: collapse; margin: 12px 0; width: 100%; }
        .meta td { border: 1px solid #b8b8b8; padding: 6px 8px; vertical-align: top; width: 50%; }
        .section { margin-top: 15px; page-break-inside: avoid; }
        .section-title { background: #7f1d3f; color: #fff; font-size: 10px; font-weight: bold; padding: 6px 8px; text-transform: uppercase; }
        .content { padding: 8px 2px; }
        .grid { border-collapse: collapse; margin-top: 7px; width: 100%; }
        .grid th, .grid td { border: 1px solid #9d9d9d; padding: 5px; text-align: left; vertical-align: top; }
        .grid th { background: #efefef; font-size: 9px; }
        ul { margin: 5px 0 0; padding-left: 18px; }
        li { margin-bottom: 3px; }
        .field { margin-bottom: 6px; }
        .signature { margin-top: 34px; page-break-inside: avoid; text-align: center; }
        .signature-line { border-top: 1px solid #555; display: inline-block; margin-bottom: 5px; padding-top: 5px; width: 240px; }
        .muted { color: #555; }
        .page-footer { border-top: 1px solid #b8b8b8; color: #666; font-size: 8px; margin-top: 22px; padding-top: 5px; text-align: center; }
    </style>
</head>
<body>
    <header class="header">
        <p class="institution">{{ $details['instituto'] ?? 'Instituto Tecnológico o centro' }}</p>
        <h1 class="title">
            @if ($convocatoria->tipo_concurso === 'Abierta')
                Convocatoria abierta para necesidades académicas
            @else
                Convocatoria cerrada para promoción, compactación y regularización
            @endif
        </h1>
        <p class="subtitle">{{ $convocatoria->titulo }}</p>
    </header>

    <table class="meta">
        <tr>
            <td><strong>Número de convocatoria:</strong> {{ $details['numero_convocatoria'] ?? 'Pendiente de asignar' }}</td>
            <td><strong>Lugar y fecha de emisión:</strong> {{ $details['lugar_emision'] ?? 'Pendiente' }}, {{ isset($details['fecha_emision']) ? \Carbon\Carbon::parse($details['fecha_emision'])->format('d/m/Y') : 'Pendiente' }}</td>
        </tr>
        <tr>
            <td><strong>Periodo de recepción:</strong> {{ $convocatoria->fecha_inicio->format('d/m/Y') }} al {{ $convocatoria->fecha_fin->format('d/m/Y') }}</td>
            <td><strong>Tipo de personal:</strong> {{ $convocatoria->tipo_personal }}</td>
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
                            <th>Clave de plaza</th>
                            <th>Descripción</th>
                            <th>Categoría y nivel</th>
                            <th>Jornada y horario</th>
                            <th>Salario mensual</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ((array) ($details['plazas_seleccionadas'] ?? []) as $position)
                            <tr>
                                <td>{{ $position }}</td>
                                <td>{{ \App\Models\Convocatoria::TEACHING_POSITIONS[$position] ?? 'No especificada' }}</td>
                                <td>{{ $details['categoria_nivel'] ?? $convocatoria->categoria_nivel }}</td>
                                <td>{{ $details['jornada_dias'] ?? '' }} · {{ $details['horario_laboral'] ?? '' }}</td>
                                <td>${{ number_format((float) ($details['salario'] ?? $convocatoria->salario ?? 0), 2) }} MXN</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p><strong>Procesos disponibles:</strong>
                    @foreach ($convocatoria->availableClosedProcesses() as $process)
                        {{ \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process] }}@if (! $loop->last), @endif
                    @endforeach
                </p>
                <table class="grid">
                    <thead>
                        <tr>
                            <th>Clave presupuestal</th>
                            <th>Descripción de la plaza</th>
                            <th>Categoría actual</th>
                            <th>Categoría aspirada</th>
                            <th>Horas</th>
                            <th>Salario mensual</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{{ $details['clave_presupuestal'] ?? 'No especificada' }}</td>
                            <td>{{ $details['descripcion_plaza'] ?? 'No especificada' }}</td>
                            <td>{{ $details['categoria_actual'] ?? 'No especificada' }}</td>
                            <td>{{ $details['categoria_aspirada'] ?? $convocatoria->categoria_nivel }}</td>
                            <td>{{ $details['horas'] ?? 'No especificadas' }}</td>
                            <td>${{ number_format((float) ($details['salario'] ?? $convocatoria->salario ?? 0), 2) }} MXN</td>
                        </tr>
                    </tbody>
                </table>
                <p class="field" style="margin-top: 7px"><strong>Plazas disponibles:</strong> {{ $details['plazas_disponibles'] ?? 'No especificadas' }}</p>
            @endif
        </div>
    </div>

    @if ($convocatoria->tipo_concurso === 'Abierta')
        <div class="section">
            <h2 class="section-title">Necesidades académicas y perfil requerido</h2>
            <div class="content">
                <p class="field"><strong>Área de conocimiento:</strong> {{ $details['area_conocimiento'] ?? 'No especificada' }}</p>
                <p class="field"><strong>Disciplina:</strong> {{ $details['area_materia'] ?? 'No especificada' }}</p>
                <p class="field"><strong>Asignaturas:</strong></p>
                <ul>
                    @foreach ((array) ($details['asignaturas'] ?? []) as $subject)
                        <li>{{ $subject }}</li>
                    @endforeach
                </ul>
                <p class="field"><strong>Adscripción:</strong> {{ $details['adscripcion'] ?? 'No especificada' }}</p>
                <p class="field"><strong>Departamento:</strong> {{ $details['departamento_adscripcion'] ?? 'No especificado' }}</p>
                <p class="field"><strong>Perfil académico requerido:</strong> {{ $details['perfil_academico'] ?? 'No especificado' }}</p>
                <p class="field"><strong>Requisitos reglamentarios:</strong> {{ $details['requisitos_reglamentarios'] ?? 'No especificados' }}</p>
                @if (filled($details['documentacion_obligatoria'] ?? null))
                    <p class="field"><strong>Documentación obligatoria adicional:</strong> {{ $details['documentacion_obligatoria'] }}</p>
                @endif
            </div>
        </div>

        <div class="section">
            <h2 class="section-title">Evaluación</h2>
            <div class="content">
                <p><strong>Fecha:</strong> {{ isset($details['fecha_evaluacion']) ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y') : 'Pendiente' }}</p>
                <p><strong>Hora:</strong> {{ $details['hora_evaluacion'] ?? 'Pendiente' }}</p>
                <p><strong>Lugar:</strong> {{ $details['lugar_evaluacion'] ?? 'Pendiente' }}</p>
                <ul>
                    @foreach ((array) ($details['pruebas_evaluacion'] ?? []) as $test)
                        <li>{{ $test }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @else
        <div class="section">
            <h2 class="section-title">Bases del proceso</h2>
            <div class="content">
                <p class="field"><strong>Fecha de evaluación:</strong> {{ isset($details['fecha_evaluacion']) ? \Carbon\Carbon::parse($details['fecha_evaluacion'])->format('d/m/Y') : 'Pendiente' }}</p>
                <p class="field"><strong>Hora:</strong> {{ $details['hora_evaluacion'] ?? 'Pendiente' }}</p>
                <p class="field"><strong>Lugar:</strong> {{ $details['lugar_evaluacion'] ?? 'Pendiente' }}</p>
                <p class="field"><strong>Antigüedad mínima:</strong> {{ $details['antiguedad_minima_meses'] ?? 'No especificada' }} meses.</p>
                <p class="field"><strong>Constancias de mérito:</strong> {{ $details['constancias_merito'] ?? 'No especificadas' }}</p>
                <p class="field"><strong>Comisión dictaminadora:</strong> {{ $details['comision_dictaminadora'] ?? 'No especificada' }}</p>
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
            </ul>
        </div>
    </div>

    <div class="section">
        <h2 class="section-title">Vigencia y comunicación de resultados</h2>
        <div class="content">
            <p>La recepción de documentación se realizará dentro del periodo señalado. La Comisión Dictaminadora comunicará a las personas participantes las fechas, horas y lugares aplicables al proceso de evaluación.</p>
            <ul>
                <li>La publicación y recepción de documentos tendrá un plazo de hasta 10 días hábiles.</li>
                <li>La entrega del dictamen preliminar se programará entre 15 y 30 días naturales después del cierre documental.</li>
                <li>Se podrá solicitar revisión dentro de los 10 días naturales posteriores al dictamen preliminar.</li>
                <li>El proceso y sus resultados deberán concluir dentro de los 60 días naturales desde la publicación.</li>
            </ul>
            @if (filled($convocatoria->requisitos_especificos))
                <p class="field" style="margin-top: 7px"><strong>Información adicional:</strong> {{ $convocatoria->requisitos_especificos }}</p>
            @endif
        </div>
    </div>

    <p class="muted">El proceso se sujetará a la normativa laboral e institucional vigente.</p>

    <div class="signature">
        <span class="signature-line">Nombre, firma y sello de la Dirección</span>
    </div>

    <footer class="page-footer">
        {{ $details['instituto'] ?? 'Instituto Tecnológico o centro' }} · Convocatoria {{ $details['numero_convocatoria'] ?? $convocatoria->id }}
    </footer>
</body>
</html>
