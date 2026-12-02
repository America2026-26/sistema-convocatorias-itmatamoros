<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Catálogo {{ $catalog->tipo }}</title>
    <style>
        @page {
            margin: 24px;
        }

        body {
            color: #1f2937;
            font-family: DejaVu Sans, sans-serif;
            font-size: 8px;
        }

        h1 {
            color: #881337;
            font-size: 16px;
            margin: 0 0 5px;
        }

        p {
            color: #4b5563;
            font-size: 9px;
            margin: 0 0 12px;
        }

        table {
            border-collapse: collapse;
            table-layout: auto;
            width: 100%;
        }

        thead {
            display: table-header-group;
        }

        th,
        td {
            border: 1px solid #d1d5db;
            padding: 4px;
            text-align: left;
            vertical-align: top;
            word-wrap: break-word;
        }

        th {
            background: #f3f4f6;
            color: #111827;
            font-size: 7px;
        }

        tr {
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    <h1>{{ $catalog->tipo === 'plazas' ? 'Información de plazas' : 'Información salarial' }}</h1>
    <p>
        Archivo: {{ $catalog->nombre_archivo }}
        · Importado: {{ $catalog->created_at->locale('es')->translatedFormat('F Y') }}
        · Registros: {{ number_format($catalog->registros_importados) }}
    </p>

    @if ($headings !== [])
        <table>
            <thead>
                <tr>
                    @foreach ($headings as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $value)
                            <td>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p>El archivo no contiene filas para mostrar.</p>
    @endif
</body>
</html>
