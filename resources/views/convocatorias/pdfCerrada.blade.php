<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Convocatoria cerrada - {{ $convocatoria->titulo }}</title>
    <style>
        html, body { margin: 0; padding: 0; }
    </style>
</head>
<body>
    @include('convocatorias.templates.cerrada-documento', [
        'convocatoria' => $convocatoria,
        'details' => $details,
        'documentRequirements' => $documentRequirements,
        'pdfMode' => true,
    ])
</body>
</html>
