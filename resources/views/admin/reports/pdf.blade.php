<div>
    <!-- I have not failed. I've just found 10,000 ways that won't work. - Thomas Edison -->
</div>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte {{ $periodType }} de actividad</title>
    <style>
        @page {
            size: letter landscape;
            margin: 14mm;
        }

        body {
            color: #1f2937;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9pt;
            line-height: 1.35;
        }

        h1,
        h2,
        p {
            margin: 0;
        }

        header {
            border-bottom: 2px solid #701d36;
            margin-bottom: 18px;
            padding-bottom: 12px;
        }

        h1 {
            color: #701d36;
            font-size: 18pt;
        }

        header p {
            color: #4b5563;
            margin-top: 5px;
        }

        h2 {
            color: #701d36;
            font-size: 12pt;
            margin: 18px 0 8px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        .summary {
            margin-bottom: 18px;
        }

        .summary td {
            background: #f9fafb;
            border: 1px solid #d1d5db;
            padding: 10px;
            text-align: center;
            width: 25%;
        }

        .summary strong {
            color: #701d36;
            display: block;
            font-size: 16pt;
            margin-bottom: 4px;
        }

        .report-table {
            font-size: 8pt;
        }

        .report-table thead {
            display: table-header-group;
        }

        .report-table th,
        .report-table td {
            border: 1px solid #d1d5db;
            padding: 6px;
            text-align: left;
            vertical-align: top;
        }

        .report-table th {
            background: #f3f4f6;
            color: #111827;
            font-weight: bold;
        }

        .report-table .number {
            text-align: center;
            white-space: nowrap;
        }

        .report-table tr {
            page-break-inside: avoid;
        }

        .empty {
            color: #6b7280;
            text-align: center !important;
        }
    </style>
</head>
<body>
    <header>
        <h1>Reporte {{ $periodType }} de actividad</h1>
        <p>Periodo: {{ $periodLabel }}</p>
        <p>Del {{ $periodStart->format('d/m/Y') }} al {{ $periodEnd->format('d/m/Y') }}</p>
    </header>

    <table class="summary">
        <tbody>
            <tr>
                <td>
                    <strong>{{ number_format($usersRegisteredCount) }}</strong>
                    Usuarios registrados
                </td>
                <td>
                    <strong>{{ number_format($openConvocatoriasCount) }}</strong>
                    Convocatorias abiertas creadas
                </td>
                <td>
                    <strong>{{ number_format($closedConvocatoriasCount) }}</strong>
                    Convocatorias cerradas creadas
                </td>
                <td>
                    <strong>{{ number_format($applicationsCount) }}</strong>
                    Postulaciones recibidas
                </td>
            </tr>
        </tbody>
    </table>

    <h2>Postulaciones por usuario</h2>
    <table class="report-table">
        <thead>
            <tr>
                <th>Nombre del usuario</th>
                <th class="number">Convocatorias postuladas</th>
                <th>Convocatorias</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($applicationsByUser as $applicant)
                <tr>
                    <td>{{ $applicant['userName'] }}</td>
                    <td class="number">{{ $applicant['totalConvocatorias'] }}</td>
                    <td>
                        {{ $applicant['convocatorias'] === []
                            ? 'Sin postulaciones en el periodo'
                            : implode('; ', $applicant['convocatorias']) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="3">No hay usuarios registrados ni postulaciones en este periodo.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <h2>Postulaciones por convocatoria</h2>
    <table class="report-table">
        <thead>
            <tr>
                <th>Convocatoria</th>
                <th>Tipo</th>
                <th>Clave presupuestal</th>
                <th>Plaza</th>
                <th class="number">Salario mensual</th>
                <th class="number">Total de postulantes</th>
                <th class="number">Hombres</th>
                <th class="number">Mujeres</th>
                <th class="number">Sin dato</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($applicationsByConvocatoria as $convocatoria)
                <tr>
                    <td>{{ $convocatoria['titulo'] }}</td>
                    <td>{{ $convocatoria['tipoConcurso'] }}</td>
                    <td>{{ $convocatoria['clavePresupuestal'] ?? '—' }}</td>
                    <td>{{ $convocatoria['descripcionPlaza'] ?? '—' }}</td>
                    <td class="number">
                        {{ $convocatoria['salario'] === null ? '—' : '$'.number_format((float) $convocatoria['salario'], 2) }}
                    </td>
                    <td class="number">{{ $convocatoria['totalPostulantes'] }}</td>
                    <td class="number">{{ $convocatoria['hombres'] }}</td>
                    <td class="number">{{ $convocatoria['mujeres'] }}</td>
                    <td class="number">{{ $convocatoria['sinDato'] }}</td>
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="9">No hay convocatorias con actividad en este periodo.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
