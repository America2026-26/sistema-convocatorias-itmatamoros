@php
    $pdfMode = $pdfMode ?? false;
    $isTeaching = $convocatoria->tipo_personal === 'Docente';
    $processes = $convocatoria->availableClosedProcesses();
    $processNames = array_map(
        static fn (string $process): string => \App\Models\Convocatoria::CLOSED_PROCESS_TYPES[$process],
        $processes,
    );
    $publicationDate = isset($details['fecha_emision'])
        ? \Carbon\Carbon::parse($details['fecha_emision'])
        : $convocatoria->fecha_publicacion?->copy() ?? $convocatoria->fecha_inicio;
    $publicationEndDate = $convocatoria->fecha_fin ?? $publicationDate->copy()->addDays(60);
    $institute = $details['instituto'] ?? '';
    $targetCategory = $details[$isTeaching ? 'categoria_aspirada' : 'categoria_vacante']
        ?? $convocatoria->categoria_nivel
        ?? 'No especificada';
    $positionDescription = $details['descripcion_plaza'] ?? 'No especificada';
    $budgetKey = $details['clave_presupuestal'] ?? 'No especificada';
    $hours = $details['horas'] ?? 'No especificadas';
    $monthlySalary = filled($convocatoria->salario)
        ? '$'.number_format((float) $convocatoria->salario, 2)
        : 'No especificado';
    $evaluationFactors = array_filter([
        'Factor de aptitud' => $details['factor_aptitud'] ?? null,
        'Factor de conocimientos' => $details['factor_conocimientos'] ?? null,
        'Factor de disciplina' => $details['factor_disciplina'] ?? null,
        'Factor de puntualidad' => $details['factor_puntualidad'] ?? null,
    ], static fn (mixed $value): bool => filled($value));
    $documentRequirements = $documentRequirements ?? $convocatoria->applicantDocumentRequirements();
    $formatDate = static fn (mixed $date): string => filled($date)
        ? \Carbon\Carbon::parse($date)->format('d/m/Y')
        : 'Por definir';
    $imagePath = static fn (string $path): string => $pdfMode ? public_path($path) : asset($path);
@endphp

<style>

    @page {
      size: letter portrait;
      margin: 0;
    }

    .official-document-preview * {
      box-sizing: border-box;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
    }

    .official-document-preview {
      margin: 0;
      padding: 0;
      background-color: transparent;
      font-family: "Montserrat", "Arial", "Helvetica Neue", sans-serif;
      color: #000000;
      font-size: 9.8pt;
      line-height: 1.32;
    }

    .official-document-preview .page {
      width: 215.9mm;
      max-width: 100%;
      height: 279.4mm;
      background-color: #ffffff;
      margin: 0 auto 20px auto;
      padding: 10mm 16mm 9mm 16mm;
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.1);
      position: relative;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      overflow: hidden;
      page-break-after: always;
    }

    .official-document-preview .page:last-child {
      page-break-after: auto;
    }

    /* ==================== ENCABEZADO ==================== */
    .header-wrapper {
      width: 100%;
      margin-bottom: 6px;
    }

    .header-top {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      width: 100%;
    }

    .header-top img.logo-sep-tecnm {
      height: 46px;
      width: auto;
      display: block;
    }

    .header-right-stack {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      text-align: right;
    }

    .header-right-stack .subsecretaria {
      font-size: 7.5pt;
      font-weight: 700;
      color: #1b396a;
      letter-spacing: 0.2px;
      margin-bottom: 1px;
    }

    .header-right-stack .tecnm-texto {
      font-size: 8.5pt;
      font-weight: 800;
      color: #1b396a;
      margin-bottom: 2px;
    }

    .header-right-stack .dir-general {
      font-size: 8.5pt;
      font-weight: 700;
      color: #555555;
    }

    /* ==================== MARCA DE AGUA LATERAL / FONDO ==================== */
    .watermark-heroina {
      position: absolute;
      right: 12mm;
      top: 52mm;
      width: 115px;
      opacity: 0.14;
      pointer-events: none;
      z-index: 0;
    }

    .content-body {
      position: relative;
      z-index: 1;
      flex: 1;
    }

    /* ==================== TÍTULOS Y METADATOS PÁGINA 1 ==================== */
    .titulo-convocatoria {
      text-align: center;
      margin: 4px 0 8px 0;
    }

    .titulo-convocatoria h1 {
      margin: 0;
      font-size: 12.5pt;
      font-weight: 800;
      color: #691c32;
      letter-spacing: 0.3px;
    }

    .titulo-convocatoria h2 {
      margin: 1px 0 0 0;
      font-size: 11pt;
      font-weight: 800;
      color: #1b396a;
    }

    .datos-oficio {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      margin-bottom: 8px;
      font-size: 9.2pt;
      font-weight: 700;
    }

    .datos-oficio .linea-dato {
      margin-bottom: 3px;
      display: flex;
      align-items: baseline;
      gap: 4px;
    }

    .datos-oficio .campo {
      display: inline-block;
      min-width: 195px;
      border-bottom: 1px solid #000000;
      height: 13px;
    }

    /* ==================== TEXTOS Y LISTAS ==================== */
    .official-document-preview p {
      margin: 0 0 6px 0;
      text-align: justify;
    }

    .texto-centrado-bold {
      text-align: center;
      font-weight: 700;
      margin: 6px 0;
    }

    .linea-instituto {
      display: inline-block;
      width: 260px;
      border-bottom: 1px solid #000000;
    }

    .linea-instituto-corta {
      display: inline-block;
      width: 210px;
      border-bottom: 1px solid #000000;
    }

    .seccion-romana {
      font-size: 10.5pt;
      font-weight: 800;
      color: #691c32;
      margin: 8px 0 4px 0;
    }

    .subseccion-letra {
      font-size: 9.8pt;
      font-weight: 700;
      margin: 6px 0 4px 12px;
    }

    ol.lista-oficial {
      margin: 2px 0 7px 0;
      padding-left: 20px;
    }

    ol.lista-oficial li {
      margin-bottom: 3.5px;
      text-align: justify;
    }

    /* ==================== TABLA PLAZA PÁGINA 1 ==================== */
    table.tabla-plaza {
      width: 100%;
      border-collapse: collapse;
      margin: 6px 0 7px 0;
      font-size: 8.3pt;
    }

    table.tabla-plaza th {
      background-color: #691c32;
      color: #ffffff;
      font-weight: 700;
      text-align: center;
      border: 1px solid #000000;
      padding: 4px 4px;
      line-height: 1.2;
    }

    table.tabla-plaza td {
      border: 1px solid #000000;
      text-align: center;
      padding: 6px 4px;
      font-weight: 600;
    }

    .recuadro-requisitos {
      border: 1px solid #000000;
      padding: 5px 8px;
      margin-bottom: 7px;
      font-size: 8.8pt;
      background-color: #ffffff;
    }

    .recuadro-requisitos .titulo-req {
      font-weight: 700;
      margin-bottom: 2px;
    }

    .recuadro-nota {
      border: 1px solid #000000;
      background-color: #f9f9f9;
      padding: 6px 9px;
      margin: 8px 0;
      font-size: 8.8pt;
      text-align: justify;
    }

    /* ==================== TABLA PERIODOS PÁGINA 4 ==================== */
    table.tabla-periodos {
      width: 100%;
      border-collapse: collapse;
      margin: 6px 0 4px 0;
      font-size: 8.6pt;
    }

    table.tabla-periodos td {
      border: 1px solid #000000;
      padding: 6px 8px;
      vertical-align: middle;
    }

    table.tabla-periodos td:first-child {
      width: 42%;
      font-weight: 700;
      background-color: #f2f2f2;
      text-align: left;
    }

    table.tabla-periodos td:last-child {
      width: 58%;
      text-align: justify;
    }

    .asterisco-nota {
      font-size: 8pt;
      font-weight: 700;
      margin-bottom: 8px;
    }

    /* ==================== EQUIDAD Y FIRMA PÁGINA 5 ==================== */
    .recuadro-equidad {
      border: 1px dashed #691c32;
      padding: 10px 12px;
      margin: 14px 0 24px 0;
      font-size: 9pt;
      text-align: center;
      color: #333333;
      background-color: #fdfafb;
    }

    .bloque-firma {
      text-align: center;
      margin-top: 26px;
      font-size: 9.5pt;
      font-weight: 700;
    }

    .bloque-firma .lema {
      color: #1b396a;
      font-style: italic;
      margin-top: 3px;
    }

    .bloque-firma .linea-firma {
      width: 340px;
      border-top: 1px solid #000000;
      margin: 44px auto 5px auto;
    }

    /* ==================== TABLAS ANEXOS 1 Y 2 ==================== */
    .anexo-encabezado {
      text-align: center;
      margin-bottom: 5px;
    }

    .anexo-encabezado .anexo-desc {
      font-size: 8.5pt;
      font-weight: 700;
      text-align: left;
      margin-bottom: 3px;
      color: #691c32;
    }

    .anexo-encabezado .anexo-inst {
      font-size: 9.5pt;
      font-weight: 800;
      color: #1b396a;
    }

    .anexo-encabezado .anexo-tabla-nombre {
      font-size: 8.8pt;
      font-weight: 800;
      color: #000000;
    }

    table.tabla-anexo {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 6px;
      font-size: 6.7pt;
      line-height: 1.15;
    }

    table.tabla-anexo th {
      background-color: #1b396a;
      color: #ffffff;
      font-weight: 700;
      border: 1px solid #000000;
      padding: 2.5px 4px;
      text-align: center;
    }

    table.tabla-anexo td {
      border: 1px solid #000000;
      padding: 1.6px 4px;
      vertical-align: middle;
    }

    table.tabla-anexo tr.sub-header td {
      background-color: #d9e1f2;
      font-weight: 800;
      text-align: center;
      color: #000000;
      padding: 2px 4px;
    }

    .col-clave {
      width: 11%;
      text-align: center;
      font-weight: 700;
    }

    .col-cat {
      width: 36.5%;
    }

    .col-flecha {
      width: 5%;
      text-align: center;
      font-weight: 700;
      color: #691c32;
    }

    .celda-vertical {
      writing-mode: vertical-rl;
      transform: rotate(180deg);
      text-align: center;
      font-weight: 800;
      background-color: #eef2f8;
      color: #1b396a;
      width: 22px;
      padding: 2px;
      font-size: 6.5pt;
    }

    .notas-anexo2 {
      font-size: 7.4pt;
      line-height: 1.25;
      margin-top: 3px;
    }

    /* ==================== PIE DE PÁGINA ==================== */
    .footer-wrapper {
      width: 100%;
      margin-top: auto;
      padding-top: 4px;
      position: relative;
      z-index: 1;
    }

    .footer-grid {
      display: flex;
      align-items: center;
      justify-content: space-between;
      border-top: 1.5px solid #691c32;
      padding-top: 4px;
      gap: 8px;
    }

    .footer-grid img.logo-margarita {
      height: 40px;
      width: auto;
      display: block;
    }

    .footer-direccion {
      flex: 1;
      text-align: center;
      font-size: 6.8pt;
      line-height: 1.25;
      color: #222222;
    }

    .footer-distintivos {
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .footer-distintivos img {
      height: 36px;
      width: auto;
      display: block;
    }

    .numero-pagina {
      text-align: right;
      font-size: 7.5pt;
      font-weight: 700;
      color: #444444;
      margin-top: 2px;
    }

    @media print {
      .official-document-preview {
        background: none;
        padding: 0;
      }
      .official-document-preview .page {
        margin: 0;
        box-shadow: none;
        width: 215.9mm;
      max-width: 100%;
        height: 279.4mm;
      }
    }
  
    .official-document-preview { background: transparent; padding: 0; }
    .official-document-preview .page-nav {
      align-items: center;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
      color: #64748b;
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      justify-content: center;
      margin: 0 auto 20px;
      max-width: 816px;
      padding: 12px;
    }
    .official-document-preview .page-nav span {
      font-size: 0.75rem;
      font-weight: 600;
      text-transform: uppercase;
    }
    .official-document-preview .page-nav a {
      align-items: center;
      background: #ffffff;
      border: 1px solid #cbd5e1;
      color: #691c32;
      display: inline-flex;
      font-weight: 700;
      height: 30px;
      justify-content: center;
      text-decoration: none;
      width: 30px;
    }
    @media print { .official-document-preview { background: none; padding: 0; } }
    @if ($pdfMode)
      html, body { margin: 0; padding: 0; }
      .official-document-preview { background: #fff; padding: 0; }
      .official-document-preview .page { display: block; height: 260mm; margin: 0; max-width: none; page-break-after: always; position: relative; width: 183.9mm; }
      .official-document-preview .page:last-child { page-break-after: auto; }
      .official-document-preview .header-top, .official-document-preview .footer-grid { display: table; width: 100%; }
      .official-document-preview .header-top > img, .official-document-preview .header-top > .header-right-stack, .official-document-preview .footer-grid > img, .official-document-preview .footer-grid > div { display: table-cell; vertical-align: middle; }
      .official-document-preview .header-right-stack { display: block; text-align: right; }
      .official-document-preview .footer-grid > .footer-direccion { width: auto; }
      .official-document-preview .footer-distintivos { text-align: right; }
      .official-document-preview .content-body { display: block; flex: none; }
      .official-document-preview .footer-wrapper { bottom: 9mm; left: 16mm; margin: 0; position: absolute; right: 16mm; }
    @endif

    .official-document-preview .watermark-heroina {
      opacity: 1;
      right: 12mm;
      top: 9mm;
      width: 84px;
    }

    .official-document-preview .header-right-stack .dir-general {
      color: #000000;
      margin-top: 84px !important;
    }

    .official-document-preview .header-subtitles {
      margin-top: 3px;
      text-align: center;
      font-size: 8.5pt;
      line-height: 1.25;
      text-transform: uppercase;
    }

    .official-document-preview .titulo-convocatoria {
      border: 1px solid #555555;
      margin: 8px 0 7px;
      padding: 2px 6px;
    }

    .official-document-preview .titulo-convocatoria h1,
    .official-document-preview .titulo-convocatoria h2,
    .official-document-preview .seccion-romana,
    .official-document-preview .anexo-desc,
    .official-document-preview .anexo-inst {
      color: #000000;
    }

    .official-document-preview .datos-oficio {
      margin-bottom: 8px;
    }

    .official-document-preview .numero-convocatoria {
      background: #45484b;
      color: #ffffff;
      font-weight: 700;
      justify-content: center;
      margin: 4px 0 8px;
      padding: 5px 8px;
      text-align: center;
      width: 100%;
    }

    .official-document-preview .seccion-banner {
      background: #45484b;
      color: #ffffff;
      font-weight: 700;
      margin: 8px 0 6px;
      padding: 5px 8px;
      text-align: center;
    }

    .official-document-preview table.tabla-plaza th,
    .official-document-preview table.tabla-anexo th {
      background-color: #ffffff;
      color: #000000;
    }

    .official-document-preview table.tabla-periodos td:first-child,
    .official-document-preview table.tabla-anexo tr.sub-header td,
    .official-document-preview .celda-vertical {
      background-color: #ffffff;
      color: #000000;
    }

    .official-document-preview .col-flecha {
      color: #000000;
    }

    .official-document-preview .recuadro-equidad {
      background: transparent;
      border: 0;
      color: #000000;
      padding: 0;
      text-align: left;
    }

    .official-document-preview .footer-grid {
      border-top-color: #000000;
    }

    .official-document-preview .footer-distintivos img {
      height: 40px;
    }

    .official-document-preview .footer-grid img.logo-margarita {
      height: 58px;
    }

    .official-document-preview .bloque-firma .linea-firma {
      display: none;
    }

    .official-document-preview .numero-pagina {
      bottom: 4px;
      margin: 0;
      position: absolute;
      right: -9mm;
      transform: rotate(180deg);
      writing-mode: vertical-rl;
    }

    @if ($pdfMode)
      .official-document-preview {
        font-family: "Helvetica", sans-serif;
        font-size: 8pt;
        line-height: 1.22;
      }

      .official-document-preview .titulo-convocatoria h1 {
        font-size: 11pt;
        font-weight: 700;
      }

      .official-document-preview .titulo-convocatoria h2 {
        font-size: 10pt;
        font-weight: 700;
      }

      .official-document-preview .datos-oficio {
        display: block;
        font-size: 8pt;
        font-style: italic;
        font-weight: 400;
        text-align: right;
      }

      .official-document-preview .linea-dato {
        display: block;
        text-align: right;
      }

      .official-document-preview .numero-convocatoria {
        display: block;
        font-size: 8.5pt;
        font-style: normal;
        font-weight: 700;
        width: 100%;
      }

      .official-document-preview .seccion-romana,
      .official-document-preview .seccion-banner {
        font-size: 8.5pt;
        font-weight: 700;
      }

      .official-document-preview .subseccion-letra {
        font-size: 8pt;
        font-weight: 700;
      }

      .official-document-preview table.tabla-plaza td {
        font-weight: 400;
      }
    @endif
</style>

<div class="official-document-preview">
@unless ($pdfMode)
  <nav aria-label="Navegación por páginas de la convocatoria cerrada" class="page-nav">
    <span>Páginas</span>
    @foreach (range(1, 7) as $pageNumber)
      <a href="#pagina-{{ $pageNumber }}" aria-label="Ir a la página {{ $pageNumber }}">{{ $pageNumber }}</a>
    @endforeach
  </nav>
@endunless

<!-- ==================== PÁGINA 1 ==================== -->
  <div id="pagina-1" class="page">
    <img src="{{ $imagePath('images/convocatorias/direccion-general.png') }}" alt="" class="watermark-heroina" />

    <div class="header-wrapper">
      <div class="header-top">
        <img src="{{ $imagePath('images/convocatorias/encabezado-educacion-tecnm.png') }}" alt="Educación - Secretaría de Educación Pública - TecNM" class="logo-sep-tecnm" />
        <div class="header-right-stack">
          <div class="dir-general">Dirección General</div>
        </div>
      </div>
      <div class="header-subtitles">
        <div>Subsecretaría de Educación Superior</div>
        <div>Tecnológico Nacional de México</div>
      </div>
    </div>

    <div class="content-body">
      <div class="titulo-convocatoria">
        <h1>CONVOCATORIA CERRADA</h1>
        <h2>PROMOCIÓN, COMPACTACIÓN Y REGULARIZACIÓN</h2>
      </div>

      <div class="datos-oficio">
        <div class="linea-dato">
          <span>Lugar y Fecha</span>
          <span class="campo">{{ filled($details['lugar_emision'] ?? null) ? $details['lugar_emision'].', ' : '' }}{{ $publicationDate->format('d/m/Y') }}</span>
        </div>
        <div class="numero-convocatoria">
          Convocatoria {{ $convocatoria->tipo_personal }} N° {{ $details['numero_convocatoria'] ?? $convocatoria->id }}
        </div>
      </div>

      <p>
        Con fundamento en la Ley Federal de los Trabajadores al Servicio del Estado, reglamentaria del apartado B) del artículo 123 de la Constitución Política de Estados Unidos Mexicanos, Ley de Presupuesto, Contabilidad y Gasto Público Federal, Reglamento de las Condiciones Generales de Trabajo del Personal de la Secretaría de Educación Pública (1946), lo previsto en los artículos 5, 9, 105, 113, 114, 122, 123, 124 inciso b), 125, 133, 134 incisos a), b), c), d), e) y f), 162, 163, 164 y 165 del Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, así como el numeral 22 de la Minuta de Revisión Salarial SEP-SNTE 2024.
      </p>

      <div class="texto-centrado-bold">
        El Instituto Tecnológico de <span class="linea-instituto">{{ $institute }}</span>
      </div>
      <div class="seccion-banner">
        Convoca a concurso cerrado para promoción, compactación y regularización
      </div>

      <p>
        @if ($isTeaching)
          Al personal docente interesado en participar, que cumpla con los requisitos de la plaza que a continuación se señala, para promociones, compactaciones y regularizaciones.
        @else
          Al personal no docente interesado en participar que cumpla con los requisitos del puesto y los procesos institucionales señalados en esta convocatoria.
        @endif
      </p>

      <table class="tabla-plaza">
        <thead>
          <tr>
            @if ($isTeaching)
              <th style="width: 24%;">CLAVE PRESUPUESTAL DE<br />LA PLAZA</th>
              <th style="width: 28%;">DESCRIPCIÓN DE LA PLAZA</th>
              <th style="width: 18%;">SALARIO MENSUAL<br />(CONCEPTO 07)</th>
              <th style="width: 16%;">CATEGORÍA Y<br />NIVEL</th>
              <th style="width: 14%;">HORAS</th>
            @else
              <th style="width: 20%;">GRUPO DEL PUESTO</th>
              <th style="width: 27%;">DESCRIPCIÓN DE LA PLAZA</th>
              <th style="width: 18%;">SALARIO MENSUAL</th>
              <th style="width: 20%;">CATEGORÍA Y NIVEL</th>
              <th style="width: 15%;">PLAZAS</th>
            @endif
          </tr>
        </thead>
        <tbody>
          <tr>
            @if ($isTeaching)
              <td>{{ $budgetKey }}</td>
              <td>{{ $positionDescription }}</td>
              <td>{{ $monthlySalary }}</td>
              <td>{{ $targetCategory }}</td>
              <td>{{ $hours }}</td>
            @else
              <td>{{ $details['grupo_puesto'] ?? 'No especificado' }}</td>
              <td>{{ $positionDescription }}</td>
              <td>{{ $monthlySalary }}</td>
              <td>{{ $targetCategory }}</td>
              <td>{{ $details['plazas_disponibles'] ?? $convocatoria->plaza_disponible ?? 'No especificadas' }}</td>
            @endif
          </tr>
        </tbody>
      </table>

      <div class="seccion-banner">Requisitos</div>
      <div class="seccion-romana">I. Reglamentarios:</div>
      <p>
        {{ $details['requisitos_reglamentarios'] ?? $convocatoria->requisitos_especificos ?? 'Citar el artículo que describe los requisitos reglamentarios correspondientes al nivel y categoría a concursar (Alternativas I y II).' }}
      </p>
    </div>

    <div class="footer-wrapper">
      <div class="footer-grid">
        <img src="{{ $imagePath('images/convocatorias/margarita-maza-2026.png') }}" alt="2026 Año de Margarita Maza" class="logo-margarita" />
        <div class="footer-direccion">
          Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br />
          Tel. (55) 3600-2511, ext. 64851 &nbsp;&nbsp; e-mail: dirección@tecnm.mx &nbsp;&nbsp; www.tecnm.mx
        </div>
        <div class="footer-distintivos">
          <img src="{{ $imagePath('images/convocatorias/igualdad-laboral.png') }}" alt="Norma Mexicana en Igualdad Laboral y No Discriminación" />
          <img src="{{ $imagePath('images/convocatorias/espacio-libre-plastico.png') }}" alt="Espacio 100% Libre de Plástico" />
        </div>
      </div>
      <div class="numero-pagina">Página 1</div>
    </div>
  </div>

  <!-- ==================== PÁGINA 2 ==================== -->
  <div id="pagina-2" class="page">
    <img src="{{ $imagePath('images/convocatorias/direccion-general.png') }}" alt="" class="watermark-heroina" />

    <div class="header-wrapper">
      <div class="header-top">
        <img src="{{ $imagePath('images/convocatorias/encabezado-educacion-tecnm.png') }}" alt="Educación - Secretaría de Educación Pública - TecNM" class="logo-sep-tecnm" />
        <div class="header-right-stack">
          <div class="dir-general" style="margin-top: 14px;">Dirección General</div>
        </div>
      </div>
    </div>

    <div class="content-body">
      @if ($isTeaching)
        <div class="seccion-romana">II. Generales:</div>
        <ol class="lista-oficial">
          <li>Para todos los procesos, invariablemente se deberá satisfacer los requisitos que establece el Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, así como, los criterios de compactación de plazas y regularización que se presentan en los anexos de la presente Convocatoria.</li>
          <li>Poseer una plaza-categoría que corresponda al Instituto Tecnológico de {{ $institute }}</li>
          <li>Solo en caso de Promoción se deberá aplicar el Manual del Proyecto Promocional Docente que esté vigente a la fecha de la emisión de la Convocatoria.</li>
          <li>El orden de prelación será: promoción, compactación y regularización.</li>
          <li>Para garantizar la transparencia y el seguimiento puntual de cada solicitud, los participantes podrán optar hasta por dos de los tres procesos (promoción, compactación y regularización) al momento de su registro; en el entendido, de que únicamente se podrá ejercer uno de los tres.</li>
          <li>En el caso del proceso de promoción se deberá aplicar la Tabla de Equivalencias de Experiencia Profesional contenida en el documento citado en el numeral 3 (se consideran solo las actividades realizadas en los Institutos Tecnológicos Federales, Centros Especializados Federales y Dirección General del TecNM).</li>
          <li>Una vez concluidos los procesos de promoción, compactación y regularización, la dirección del centro de trabajo definirá las necesidades académicas y se procederá con la aplicación del Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos en sus artículos 124 inciso a), 127, 128, 129, 130 y 131 mediante una Convocatoria para un Concurso Abierto con el fin de cubrir las necesidades frente a grupo del Instituto Tecnológico de {{ $institute }}</li>
        </ol>

        <div class="seccion-romana">III. Promoción:</div>
        <ol class="lista-oficial">
          <li>A la fecha de emisión de la Convocatoria tener un nombramiento definitivo al que le corresponde el código 10 en la(s) plaza(s) que tenga asignada(s).</li>
          <li>Que su(s) plaza(s) tengan servicios ininterrumpidos de un año.</li>
          <li>El trabajador podrá participar en cualquier de las dos alternativas que establece el Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos.</li>
        </ol>

        <div class="seccion-romana" style="margin-top: 14px;">IV. Compactación:</div>
        <ol class="lista-oficial">
          <li>A la fecha de emisión de la Convocatoria ostentar nombramiento en 10 o 95 ilimitado en la(s) plaza(s) que tenga asignada(s).</li>
          <li>Se deberá estar frente a grupo a la fecha de la emisión de la Convocatoria.</li>
          <li>Se apegará a lo señalado en el Anexo 2.</li>
          <li>En la solicitud se deberá indicar la categoría y nivel posible a compactar.</li>
          <li>Para los casos de compactación de medio tiempo y horas de asignatura a tres cuartos y de tres cuartos y horas de asignatura a tiempo completo, no es necesario presentar la documentación que avale los requisitos reglamentarios de la plaza a compactar.</li>
          <li>Para los casos de compactación de horas de asignatura a medio tiempo, es necesario cumplir con los requisitos reglamentarios de la plaza a compactar (alternativa 2). El solicitante indicará en su solicitud las posibles categoría-nivel a las que cubra e interese compactarse.</li>
          <li>No es necesario presentar la Liberación de Actividades.</li>
        </ol>
      @else
        <div class="seccion-romana">II. Requisitos del personal no docente:</div>
        <ol class="lista-oficial">
          <li>Contar con nombramiento de base y acreditar la antigüedad mínima indicada para el proceso.</li>
          <li>La plaza y categoría de origen deberán corresponder a los procesos disponibles de esta convocatoria.</li>
          <li>Presentar la solicitud y los documentos que acrediten la trayectoria laboral.</li>
          <li>La Comisión Dictaminadora verificará el cumplimiento de los requisitos antes de evaluar los factores establecidos.</li>
        </ol>
        <div class="seccion-romana" style="margin-top: 14px;">III. Factores de evaluación:</div>
        <ol class="lista-oficial">
          @foreach ($evaluationFactors as $factor => $description)
            <li><strong>{{ $factor }}:</strong> {{ $description }}</li>
          @endforeach
        </ol>
      @endif
    </div>

    <div class="footer-wrapper">
      <div class="footer-grid">
        <img src="{{ $imagePath('images/convocatorias/margarita-maza-2026.png') }}" alt="2026 Año de Margarita Maza" class="logo-margarita" />
        <div class="footer-direccion">
          Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br />
          Tel. (55) 3600-2511, ext. 64851 &nbsp;&nbsp; e-mail: dirección@tecnm.mx &nbsp;&nbsp; www.tecnm.mx
        </div>
        <div class="footer-distintivos">
          <img src="{{ $imagePath('images/convocatorias/igualdad-laboral.png') }}" alt="Norma Mexicana en Igualdad Laboral y No Discriminación" />
          <img src="{{ $imagePath('images/convocatorias/espacio-libre-plastico.png') }}" alt="Espacio 100% Libre de Plástico" />
        </div>
      </div>
      <div class="numero-pagina">Página 2</div>
    </div>
  </div>

  <!-- ==================== PÁGINA 3 ==================== -->
  <div id="pagina-3" class="page">
    <img src="{{ $imagePath('images/convocatorias/direccion-general.png') }}" alt="" class="watermark-heroina" />

    <div class="header-wrapper">
      <div class="header-top">
        <img src="{{ $imagePath('images/convocatorias/encabezado-educacion-tecnm.png') }}" alt="Educación - Secretaría de Educación Pública - TecNM" class="logo-sep-tecnm" />
        <div class="header-right-stack">
          <div class="dir-general" style="margin-top: 14px;">Dirección General</div>
        </div>
      </div>
    </div>

    <div class="content-body">
      @if ($isTeaching)
        <div class="seccion-romana">V. Regularización:</div>
        <div class="subseccion-letra">a. El personal Técnico Docente de Carrera a Profesor de Carrera</div>
        <ol class="lista-oficial" style="margin-left: 12px;">
          <li>A la fecha de emisión de la Convocatoria ostentar nombramiento en 10 o 95 ilimitado en la(s) plaza(s) que tenga asignada(s).</li>
          <li>Se deberá estar frente a grupo a la fecha de la emisión de la Convocatoria.</li>
          <li>La o las plazas que se le asignen deberán cubrir un salario igual o mayor al que tenga al actual y/o que no rebase más/menos el 10%.</li>
          <li>Cumplir con los requisitos reglamentarios de la o las plazas que se le asignen.</li>
          <li>Presentar su solicitud por escrito.</li>
          <li>No es necesario presentar la Liberación de Actividades.</li>
        </ol>
        <div class="subseccion-letra">b. El personal No-Docente Candidato a Regularizarse a Plaza Docente</div>
        <ol class="lista-oficial" style="margin-left: 12px;">
          <li>Que ostente nombramiento docente de asignatura y que se encuentre frente a grupo.</li>
          <li>La o las plazas que se le asignen, deberán cubrir un salario igual o mayor al que tenga al actual y/o que no rebase más/menos el 10%.</li>
          <li>Cumplir con los requisitos reglamentarios de la o las plazas a asignarse.</li>
          <li>Presentar su solicitud por escrito.</li>
          <li>No es necesario presentar la Liberación de Actividades.</li>
        </ol>
        <div class="recuadro-nota">
          <strong>NOTA: -</strong> En caso de que la regularización implique una disminución en el sueldo, la o el trabajador(a) deberá firmar una carta en la que acepta la disminución y se abstendrá de reclamación alguna; además, deberá ratificar la firma con su huella digital, dicho documento deberá entregarlo una vez dictaminado a favor.
        </div>
      @else
        <div class="seccion-romana">IV. Criterios para el dictamen:</div>
        <ol class="lista-oficial">
          <li>La evaluación se realizará con base en los factores descritos en la convocatoria y los documentos del expediente laboral.</li>
          <li>La Comisión Dictaminadora asentará las razones de su resolución en el dictamen correspondiente.</li>
          <li>Los datos de puesto, categoría y antigüedad se cotejarán con los registros institucionales.</li>
        </ol>
      @endif

      <div class="seccion-banner">{{ $isTeaching ? 'Trámites' : 'Recepción de solicitudes' }}</div>
      <p>
        @if ($isTeaching)
          Las y los participantes deberán presentarse en el Departamento de Recursos Humanos para solicitar el formato de solicitud de participación en el proceso, el cual deberá llenar debidamente y entregar con la información solicitada para participar en el proceso que sea de su interés.
        @else
          Las personas participantes deberán presentar la solicitud y la documentación comprobatoria ante {{ $details['area_recepcion'] ?? 'el Departamento de Recursos Humanos' }}.
        @endif
      </p>
      <p>
        @if ($isTeaching)
          Entregará el formato y la solicitud debidamente requisitada, adjuntando copia fotostática de los documentos que lo avalen en el Departamento de Recursos Humanos. La recepción de documentos será del {{ $convocatoria->fecha_inicio->format('d/m/Y') }} al {{ $convocatoria->fecha_fin->format('d/m/Y') }}, dentro del horario establecido por el centro de trabajo.
        @else
          El periodo para recibir documentación comprende del {{ $convocatoria->fecha_inicio->format('d/m/Y') }} al {{ $convocatoria->fecha_fin->format('d/m/Y') }}.
        @endif
      </p>
      <p>
        @if ($isTeaching)
          La Dirección del centro de trabajo será la responsable de verificar, cotejar y validar que los documentos probatorios que fueron presentados por el personal docente solicitante se piden copias fieles de sus originales, para lo cual se realizará una compulsa de éstos en el momento de su recepción.
        @else
          La Dirección del centro de trabajo verificará y cotejará los documentos probatorios presentados por las personas participantes.
        @endif
      </p>
    </div>

    <div class="footer-wrapper">
      <div class="footer-grid">
        <img src="{{ $imagePath('images/convocatorias/margarita-maza-2026.png') }}" alt="2026 Año de Margarita Maza" class="logo-margarita" />
        <div class="footer-direccion">
          Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br />
          Tel. (55) 3600-2511, ext. 64851 &nbsp;&nbsp; e-mail: dirección@tecnm.mx &nbsp;&nbsp; www.tecnm.mx
        </div>
        <div class="footer-distintivos">
          <img src="{{ $imagePath('images/convocatorias/igualdad-laboral.png') }}" alt="Norma Mexicana en Igualdad Laboral y No Discriminación" />
          <img src="{{ $imagePath('images/convocatorias/espacio-libre-plastico.png') }}" alt="Espacio 100% Libre de Plástico" />
        </div>
      </div>
      <div class="numero-pagina">Página 3</div>
    </div>
  </div>

  <!-- ==================== PÁGINA 4 ==================== -->
  <div id="pagina-4" class="page">
    <img src="{{ $imagePath('images/convocatorias/direccion-general.png') }}" alt="" class="watermark-heroina" />

    <div class="header-wrapper">
      <div class="header-top">
        <img src="{{ $imagePath('images/convocatorias/encabezado-educacion-tecnm.png') }}" alt="Educación - Secretaría de Educación Pública - TecNM" class="logo-sep-tecnm" />
        <div class="header-right-stack">
          <div class="dir-general" style="margin-top: 14px;">Dirección General</div>
        </div>
      </div>
    </div>

    <div class="content-body">
      <div class="seccion-banner">De la Comisión Dictaminadora</div>
      <p>
        @if ($isTeaching)
          De acuerdo con el Reglamento Interior de Trabajo del Personal Docente de los Institutos Tecnológicos, la Comisión Dictaminadora de cada centro de trabajo estará integrada por:
        @else
          De acuerdo con la normativa institucional aplicable, la Comisión Dictaminadora de cada centro de trabajo estará integrada por:
        @endif
      </p>
      <ol type="I" class="lista-oficial">
        <li>Un representante nombrado por el Tecnológico Nacional de México.</li>
        <li>Dos representantes nombrados por la Dirección del centro de trabajo.</li>
        <li>{{ $isTeaching ? 'Dos docentes activos elegidos por el personal docente del plantel' : 'Dos representantes elegidos por el personal del plantel' }}, en reunión convocada por la representación sindical.</li>
      </ol>
      <p>
        La Comisión Dictaminadora, en base a la evaluación que realice, emitirá un Dictamen Preliminar al personal participante.
      </p>

      <div class="seccion-banner">Periodos de Convocatoria</div>
      <table class="tabla-periodos">
        <tbody>
          <tr>
            <td>PERIODO DE VIGENCIA DE LA CONVOCATORIA</td>
            <td>{{ $formatDate($publicationDate) }} al {{ $formatDate($publicationEndDate) }} (60 días naturales a partir de la publicación).</td>
          </tr>
          <tr>
            <td>PUBLICACIÓN DE LA CONVOCATORIA Y HORARIO DE RECEPCIÓN DE LA DOCUMENTACIÓN REQUERIDA</td>
            <td>{{ $formatDate($convocatoria->fecha_inicio) }} al {{ $formatDate($convocatoria->fecha_fin) }} (10 días hábiles).</td>
          </tr>
          <tr>
            <td>PROCESO DE DICTAMINACIÓN Y ENTREGA DE DICTAMEN(ES) PRELIMINAR(ES)</td>
            <td>{{ $formatDate($details['fecha_dictamen_preliminar'] ?? null) }}. Al concluir la recepción de documentos, se considerará un mínimo de 15 días y un máximo de 30 días naturales.</td>
          </tr>
          <tr>
            <td>PERIODO DE INCONFORMIDAD</td>
            <td>*10 días naturales posteriores a la entrega de dictamen(es) preliminar(es).</td>
          </tr>
          <tr>
            <td>FECHA LÍMITE DE ENTREGA DE DICTAMEN(ES) DEFINITIVO(S) (Sin exceder los 60 días naturales contados a partir del primer día de la publicación de la convocatoria)</td>
            <td>{{ $formatDate($details['fecha_dictamen_definitivo'] ?? null) }}</td>
          </tr>
        </tbody>
      </table>
      <div class="asterisco-nota">* Estos recuadros no podrán ser modificados.</div>

      <div class="seccion-banner">Inconformidades</div>
      <p>
        En caso de inconformidad, después de recibir el dictamen preliminar los aspirantes podrán presentar una solicitud de revisión a la Comisión Dictaminadora del Centro de Trabajo con copia a la Dirección del Instituto Tecnológico o Centro Especializado.
      </p>
    </div>

    <div class="footer-wrapper">
      <div class="footer-grid">
        <img src="{{ $imagePath('images/convocatorias/margarita-maza-2026.png') }}" alt="2026 Año de Margarita Maza" class="logo-margarita" />
        <div class="footer-direccion">
          Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br />
          Tel. (55) 3600-2511, ext. 64851 &nbsp;&nbsp; e-mail: dirección@tecnm.mx &nbsp;&nbsp; www.tecnm.mx
        </div>
        <div class="footer-distintivos">
          <img src="{{ $imagePath('images/convocatorias/igualdad-laboral.png') }}" alt="Norma Mexicana en Igualdad Laboral y No Discriminación" />
          <img src="{{ $imagePath('images/convocatorias/espacio-libre-plastico.png') }}" alt="Espacio 100% Libre de Plástico" />
        </div>
      </div>
      <div class="numero-pagina">Página 4</div>
    </div>
  </div>

  <!-- ==================== PÁGINA 5 ==================== -->
  <div id="pagina-5" class="page">
    <img src="{{ $imagePath('images/convocatorias/direccion-general.png') }}" alt="" class="watermark-heroina" />

    <div class="header-wrapper">
      <div class="header-top">
        <img src="{{ $imagePath('images/convocatorias/encabezado-educacion-tecnm.png') }}" alt="Educación - Secretaría de Educación Pública - TecNM" class="logo-sep-tecnm" />
        <div class="header-right-stack">
          <div class="dir-general" style="margin-top: 14px;">Dirección General</div>
        </div>
      </div>
    </div>

    <div class="content-body">
      <p>
        La Comisión Dictaminadora del Centro de Trabajo analizará las solicitudes de revisión, para ratificar o rectificar su Dictamen Preliminar, este periodo contempla 10 días naturales para solicitar revisión y 10 días naturales para ratificar o rectificar y emitirá el dictamen definitivo.
      </p>

      <div class="seccion-banner">Resultados</div>
      <p>
        La Comisión Dictaminadora entregará por escrito a la Dirección del Instituto Tecnológico o Centro Especializado y a la Organización Sindical, los resultados del concurso dentro de los 30 días naturales siguientes a la celebración de éste, para su conocimiento.
      </p>

      <div class="recuadro-equidad">
        {{ $details['texto_equidad'] ?? ($isTeaching ? 'Aquí incluir el texto de equidad de género sobre no pedir exámenes etc.' : 'La convocatoria garantiza igualdad de oportunidades para todas las personas participantes.') }}
      </div>

      <div class="bloque-firma">
        <div>ATENTAMENTE</div>
        <div class="lema">Excelencia en Educación Tecnológica®</div>
        <div class="linea-firma"></div>
        <div>{{ $details['nombre_director'] ?? 'NOMBRE DEL (LA) DIRECTOR(A), FIRMA Y SELLO DE LA DIRECCIÓN DEL INSTITUTO O CENTRO' }}</div>
      </div>
    </div>

    <div class="footer-wrapper">
      <div class="footer-grid">
        <img src="{{ $imagePath('images/convocatorias/margarita-maza-2026.png') }}" alt="2026 Año de Margarita Maza" class="logo-margarita" />
        <div class="footer-direccion">
          Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br />
          Tel. (55) 3600-2511, ext. 64851 &nbsp;&nbsp; e-mail: dirección@tecnm.mx &nbsp;&nbsp; www.tecnm.mx
        </div>
        <div class="footer-distintivos">
          <img src="{{ $imagePath('images/convocatorias/igualdad-laboral.png') }}" alt="Norma Mexicana en Igualdad Laboral y No Discriminación" />
          <img src="{{ $imagePath('images/convocatorias/espacio-libre-plastico.png') }}" alt="Espacio 100% Libre de Plástico" />
        </div>
      </div>
      <div class="numero-pagina">Página 5</div>
    </div>
  </div>

  <!-- ==================== PÁGINA 6 (ANEXO 1) ==================== -->
  <div id="pagina-6" class="page">
    <img src="{{ $imagePath('images/convocatorias/direccion-general.png') }}" alt="" class="watermark-heroina" />

    <div class="header-wrapper">
      <div class="header-top">
        <img src="{{ $imagePath('images/convocatorias/encabezado-educacion-tecnm.png') }}" alt="Educación - Secretaría de Educación Pública - TecNM" class="logo-sep-tecnm" />
        <div class="header-right-stack">
          <div class="dir-general" style="margin-top: 14px;">Dirección General</div>
        </div>
      </div>
    </div>

    <div class="content-body">
      @if ($isTeaching)
      <div class="anexo-encabezado">
        <div class="anexo-desc">Anexo 1.- Documento Auxiliar de la Convocatoria Cerrada para el Proceso de Promoción del Personal Docente.</div>
        <div class="anexo-inst">TECNOLÓGICO NACIONAL DE MÉXICO</div>
        <div class="anexo-tabla-nombre">TABLA DE PROMOCIONES EN CONVOCATORIA CERRADA PARA PERSONAL DOCENTE</div>
      </div>

      <table class="tabla-anexo">
        <thead>
          <tr>
            <th colspan="2">PROMUEVE DE LA CATEGORÍA:</th>
            <th class="col-flecha">A</th>
            <th colspan="2">A LA CATEGORÍA:</th>
          </tr>
        </thead>
        <tbody>
          <tr class="sub-header"><td colspan="5">TÉCNICOS DOCENTES DE ASIGNATURA</td></tr>
          <tr>
            <td class="col-clave">E3505</td>
            <td class="col-cat">TÉCNICO DOCENTE DE ASIGNATURA "A" (E.S.)</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3507</td>
            <td class="col-cat">TÉCNICO DOCENTE DE ASIGNATURA "B" (E.S.)</td>
          </tr>
          <tr>
            <td class="col-clave">E3507</td>
            <td class="col-cat">TÉCNICO DOCENTE DE ASIGNATURA "B" (E.S.)</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3509</td>
            <td class="col-cat">TÉCNICO DOCENTE DE ASIGNATURA "C" (E.S.)</td>
          </tr>

          <tr class="sub-header"><td colspan="5">PROFESORES DE ASIGNATURA</td></tr>
          <tr>
            <td class="col-clave">E3519</td>
            <td class="col-cat">PROFESOR DE ASIGNATURA "A" (E.S.)</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3521</td>
            <td class="col-cat">PROFESOR DE ASIGNATURA "B" (E.S.)</td>
          </tr>
          <tr>
            <td class="col-clave">E3521</td>
            <td class="col-cat">PROFESOR DE ASIGNATURA "B" (E.S.)</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3525</td>
            <td class="col-cat">PROFESOR DE ASIGNATURA "C" (E.S.)</td>
          </tr>

          <tr class="sub-header"><td colspan="5">PROFESORES DE CARRERA DE MEDIO TIEMPO</td></tr>
          <tr>
            <td class="col-clave">E3607</td>
            <td class="col-cat">PROFESOR ASOCIADO "A" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3609</td>
            <td class="col-cat">PROFESOR ASOCIADO "B" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3609</td>
            <td class="col-cat">PROFESOR ASOCIADO "B" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3611</td>
            <td class="col-cat">PROFESOR ASOCIADO "C" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3611</td>
            <td class="col-cat">PROFESOR ASOCIADO "C" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3613</td>
            <td class="col-cat">PROFESOR TITULAR "A" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3613</td>
            <td class="col-cat">PROFESOR TITULAR "A" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3615</td>
            <td class="col-cat">PROFESOR TITULAR "B" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3615</td>
            <td class="col-cat">PROFESOR TITULAR "B" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3617</td>
            <td class="col-cat">PROFESOR TITULAR "C" (E.S.) 1/2 TIEMPO</td>
          </tr>

          <tr class="sub-header"><td colspan="5">TÉCNICOS DOCENTES DE CARRERA DE MEDIO TIEMPO</td></tr>
          <tr>
            <td class="col-clave">E3637</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "A" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3639</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "B" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3639</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "B" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3641</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "C" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3641</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "C" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3643</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "A" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3643</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "A" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3645</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "B" (E.S.) 1/2 TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3645</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "B" (E.S.) 1/2 TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3675</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "C" (E.S.) 1/2 TIEMPO</td>
          </tr>

          <tr class="sub-header"><td colspan="5">PROFESORES DE CARRERA DE TRES CUARTOS DE TIEMPO</td></tr>
          <tr>
            <td class="col-clave">E3707</td>
            <td class="col-cat">PROFESOR ASOCIADO "A" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3709</td>
            <td class="col-cat">PROFESOR ASOCIADO "B" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3709</td>
            <td class="col-cat">PROFESOR ASOCIADO "B" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3711</td>
            <td class="col-cat">PROFESOR ASOCIADO "C" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3711</td>
            <td class="col-cat">PROFESOR ASOCIADO "C" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3713</td>
            <td class="col-cat">PROFESOR TITULAR "A" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3713</td>
            <td class="col-cat">PROFESOR TITULAR "A" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3715</td>
            <td class="col-cat">PROFESOR TITULAR "B" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3715</td>
            <td class="col-cat">PROFESOR TITULAR "B" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3717</td>
            <td class="col-cat">PROFESOR TITULAR "C" (E.S.) 3/4 DE TIEMPO</td>
          </tr>

          <tr class="sub-header"><td colspan="5">TÉCNICOS DOCENTES DE CARRERA DE TRES CUARTOS DE TIEMPO</td></tr>
          <tr>
            <td class="col-clave">E3737</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "A" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3739</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "B" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3739</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "B" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3741</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "C" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3741</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "C" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3743</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "A" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3743</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "A" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3745</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "B" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3745</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "B" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3775</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "C" (E.S.) 3/4 DE TIEMPO</td>
          </tr>

          <tr class="sub-header"><td colspan="5">PROFESORES INVESTIGADORES DE CARRERA DE TRES CUARTOS DE TIEMPO</td></tr>
          <tr>
            <td class="col-clave">E3761</td>
            <td class="col-cat">PROFESOR INVESTIGADOR TITULAR "B" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3763</td>
            <td class="col-cat">PROFESOR INVESTIGADOR TITULAR "C" (E.S.) 3/4 DE TIEMPO</td>
          </tr>

          <tr class="sub-header"><td colspan="5">PROFESORES DE CARRERA DE TIEMPO COMPLETO</td></tr>
          <tr>
            <td class="col-clave">E3807</td>
            <td class="col-cat">PROFESOR ASOCIADO "A" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3809</td>
            <td class="col-cat">PROFESOR ASOCIADO "B" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3809</td>
            <td class="col-cat">PROFESOR ASOCIADO "B" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3811</td>
            <td class="col-cat">PROFESOR ASOCIADO "C" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3811</td>
            <td class="col-cat">PROFESOR ASOCIADO "C" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3813</td>
            <td class="col-cat">PROFESOR TITULAR "A" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3813</td>
            <td class="col-cat">PROFESOR TITULAR "A" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3815</td>
            <td class="col-cat">PROFESOR TITULAR "B" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3815</td>
            <td class="col-cat">PROFESOR TITULAR "B" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3817</td>
            <td class="col-cat">PROFESOR TITULAR "C" (E.S.) TIEMPO COMPLETO</td>
          </tr>

          <tr class="sub-header"><td colspan="5">TÉCNICOS DOCENTES DE CARRERA DE TIEMPO COMPLETO</td></tr>
          <tr>
            <td class="col-clave">E3837</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "A" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3839</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "B" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3839</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "B" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3841</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "C" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3841</td>
            <td class="col-cat">TÉCNICO DOCENTE ASOCIADO "C" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3843</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "A" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3843</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "A" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3845</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "B" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3845</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "B" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3875</td>
            <td class="col-cat">TÉCNICO DOCENTE TITULAR "C" (E.S.) TIEMPO COMPLETO</td>
          </tr>

          <tr class="sub-header"><td colspan="5">PROFESORES INVESTIGADORES DE CARRERA DE TIEMPO COMPLETO</td></tr>
          <tr>
            <td class="col-clave">E3859</td>
            <td class="col-cat">PROFESOR INVESTIGADOR TITULAR "A" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3861</td>
            <td class="col-cat">PROFESOR INVESTIGADOR TITULAR "B" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3861</td>
            <td class="col-cat">PROFESOR INVESTIGADOR TITULAR "B" (E.S.) TIEMPO COMPLETO</td>
            <td class="col-flecha">►</td>
            <td class="col-clave">E3863</td>
            <td class="col-cat">PROFESOR INVESTIGADOR TITULAR "C" (E.S.) TIEMPO COMPLETO</td>
          </tr>
        </tbody>
      </table>
      @else
        <div class="anexo-encabezado">
          <div class="anexo-desc">Anexo 1.- Criterios de evaluación para la convocatoria cerrada de personal no docente.</div>
          <div class="anexo-inst">TECNOLÓGICO NACIONAL DE MÉXICO</div>
          <div class="anexo-tabla-nombre">FACTORES APLICABLES A ESTA CONVOCATORIA</div>
        </div>
        <table class="tabla-anexo">
          <thead>
            <tr>
              <th>FACTOR</th>
              <th>CRITERIO REGISTRADO</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($evaluationFactors as $factor => $description)
              <tr>
                <td>{{ $factor }}</td>
                <td>{{ $description }}</td>
              </tr>
            @empty
              <tr><td colspan="2">Los criterios se encuentran descritos en las bases de la convocatoria.</td></tr>
            @endforelse
          </tbody>
        </table>
      @endif
    </div>

    <div class="footer-wrapper">
      <div class="footer-grid">
        <img src="{{ $imagePath('images/convocatorias/margarita-maza-2026.png') }}" alt="2026 Año de Margarita Maza" class="logo-margarita" />
        <div class="footer-direccion">
          Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br />
          Tel. (55) 3600-2511, ext. 64851 &nbsp;&nbsp; e-mail: dirección@tecnm.mx &nbsp;&nbsp; www.tecnm.mx
        </div>
        <div class="footer-distintivos">
          <img src="{{ $imagePath('images/convocatorias/igualdad-laboral.png') }}" alt="Norma Mexicana en Igualdad Laboral y No Discriminación" />
          <img src="{{ $imagePath('images/convocatorias/espacio-libre-plastico.png') }}" alt="Espacio 100% Libre de Plástico" />
        </div>
      </div>
      <div class="numero-pagina">Página 6</div>
    </div>
  </div>

  <!-- ==================== PÁGINA 7 (ANEXO 2) ==================== -->
  <div id="pagina-7" class="page">
    <img src="{{ $imagePath('images/convocatorias/direccion-general.png') }}" alt="" class="watermark-heroina" />

    <div class="header-wrapper">
      <div class="header-top">
        <img src="{{ $imagePath('images/convocatorias/encabezado-educacion-tecnm.png') }}" alt="Educación - Secretaría de Educación Pública - TecNM" class="logo-sep-tecnm" />
        <div class="header-right-stack">
          <div class="dir-general" style="margin-top: 14px;">Dirección General</div>
        </div>
      </div>
    </div>

    <div class="content-body">
      @if ($isTeaching)
      <div class="anexo-encabezado">
        <div class="anexo-desc">Anexo 2.- Documento Auxiliar de la Convocatoria Cerrada para el Proceso de Compactación del Personal Docente.</div>
        <div class="anexo-inst">TECNOLÓGICO NACIONAL DE MÉXICO</div>
        <div class="anexo-tabla-nombre">TABLA DE COMPACTACIONES EN CONVOCATORIA CERRADA PARA PERSONAL DOCENTE</div>
      </div>

      <!-- Tabla 1 Anexo 2: Horas de Asignatura a Medio Tiempo -->
      <table class="tabla-anexo">
        <thead>
          <tr>
            <th colspan="3">CUENTA CON LA(S) CATEGORÍA(S):</th>
            <th class="col-flecha">A</th>
            <th colspan="2">COMPACTA A LA CATEGORÍA:</th>
          </tr>
        </thead>
        <tbody>
          <tr class="sub-header">
            <td colspan="3">HORAS DE PROFESORES DE ASIGNATURA</td>
            <td></td>
            <td colspan="2">PROFESORES DE CARRERA DE MEDIO TIEMPO</td>
          </tr>
          <tr>
            <td rowspan="6" class="celda-vertical">16 a 19 HORAS</td>
            <td class="col-clave">E3519</td>
            <td style="width: 34%;">16 a 19 HORAS — PROFESOR DE ASIGNATURA "A" (E.S.)*</td>
            <td rowspan="6" class="col-flecha">►</td>
            <td class="col-clave">E3607</td>
            <td style="width: 36%;">PROFESOR ASOCIADO "A" (E.S.) 1/2 TIEMPO**</td>
          </tr>
          <tr>
            <td class="col-clave">E3521</td>
            <td>16 a 19 HORAS — PROFESOR DE ASIGNATURA "B" (E.S.)*</td>
            <td class="col-clave">E3609</td>
            <td>PROFESOR ASOCIADO "B" (E.S.) 1/2 TIEMPO**</td>
          </tr>
          <tr>
            <td class="col-clave">E3525</td>
            <td>16 a 19 HORAS — PROFESOR DE ASIGNATURA "C" (E.S.)*</td>
            <td class="col-clave">E3611</td>
            <td>PROFESOR ASOCIADO "C" (E.S.) 1/2 TIEMPO**</td>
          </tr>
          <tr>
            <td class="col-clave">E3519</td>
            <td>16 a 19 HORAS — PROFESOR DE ASIGNATURA "A" (E.S.)*</td>
            <td class="col-clave">E3613</td>
            <td>PROFESOR TITULAR "A" (E.S.) 1/2 TIEMPO**</td>
          </tr>
          <tr>
            <td class="col-clave">E3521</td>
            <td>16 a 19 HORAS — PROFESOR DE ASIGNATURA "B" (E.S.)*</td>
            <td class="col-clave">E3615</td>
            <td>PROFESOR TITULAR "B" (E.S.) 1/2 TIEMPO**</td>
          </tr>
          <tr>
            <td class="col-clave">E3525</td>
            <td>16 a 19 HORAS — PROFESOR DE ASIGNATURA "C" (E.S.)*</td>
            <td class="col-clave">E3617</td>
            <td>PROFESOR TITULAR "C" (E.S.) 1/2 TIEMPO**</td>
          </tr>
        </tbody>
      </table>

      <!-- Tabla 2 Anexo 2: Medio Tiempo + 6 a 9 horas a Tres Cuartos -->
      <table class="tabla-anexo">
        <thead>
          <tr>
            <th colspan="3">PROFESORES DE CARRERA DE MEDIO TIEMPO CON 6 a 9 HORAS DE ASIGNATURA</th>
            <th class="col-flecha">A</th>
            <th colspan="2">PROFESORES DE CARRERA DE TRES CUARTOS DE TIEMPO</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td rowspan="6" class="celda-vertical">MEDIO TIEMPO</td>
            <td class="col-clave">E3607</td>
            <td style="width: 34%;">E3607 + 6 a 9 HORAS — PROFESOR ASOCIADO "A" (E.S.) 1/2 TIEMPO</td>
            <td rowspan="6" class="col-flecha">►</td>
            <td class="col-clave">E3707</td>
            <td style="width: 36%;">PROFESOR ASOCIADO "A" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3609</td>
            <td>E3609 + 6 a 9 HORAS — PROFESOR ASOCIADO "B" (E.S.) 1/2 TIEMPO</td>
            <td class="col-clave">E3709</td>
            <td>PROFESOR ASOCIADO "B" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3611</td>
            <td>E3611 + 6 a 9 HORAS — PROFESOR ASOCIADO "C" (E.S.) 1/2 TIEMPO</td>
            <td class="col-clave">E3711</td>
            <td>PROFESOR ASOCIADO "C" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3613</td>
            <td>E3613 + 6 a 9 HORAS — PROFESOR TITULAR "A" (E.S.) 1/2 TIEMPO</td>
            <td class="col-clave">E3713</td>
            <td>PROFESOR TITULAR "A" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3615</td>
            <td>E3615 + 6 a 9 HORAS — PROFESOR TITULAR "B" (E.S.) 1/2 TIEMPO</td>
            <td class="col-clave">E3715</td>
            <td>PROFESOR TITULAR "B" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
          <tr>
            <td class="col-clave">E3617</td>
            <td>E3617 + 6 a 9 HORAS — PROFESOR TITULAR "C" (E.S.) 1/2 TIEMPO</td>
            <td class="col-clave">E3717</td>
            <td>PROFESOR TITULAR "C" (E.S.) 3/4 DE TIEMPO</td>
          </tr>
        </tbody>
      </table>

      <!-- Tabla 3 Anexo 2: Tres Cuartos + 6 a 9 horas a Tiempo Completo -->
      <table class="tabla-anexo">
        <thead>
          <tr>
            <th colspan="3">PROFESORES DE CARRERA DE TRES CUARTOS DE TIEMPO CON 6 a 9 HORAS DE ASIGNATURA</th>
            <th class="col-flecha">A</th>
            <th colspan="2">PROFESORES DE CARRERA DE TIEMPO COMPLETO</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td rowspan="6" class="celda-vertical">TRES CUARTOS DE TIEMPO</td>
            <td class="col-clave">E3707</td>
            <td style="width: 34%;">E3707 + 6 a 9 HORAS — PROFESOR ASOCIADO "A" (E.S.) 3/4 DE TIEMPO</td>
            <td rowspan="6" class="col-flecha">►</td>
            <td class="col-clave">E3807</td>
            <td style="width: 36%;">PROFESOR ASOCIADO "A" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3709</td>
            <td>E3709 + 6 a 9 HORAS — PROFESOR ASOCIADO "B" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-clave">E3809</td>
            <td>PROFESOR ASOCIADO "B" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3711</td>
            <td>E3711 + 6 a 9 HORAS — PROFESOR ASOCIADO "C" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-clave">E3811</td>
            <td>PROFESOR ASOCIADO "C" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3713</td>
            <td>E3713 + 6 a 9 HORAS — PROFESOR TITULAR "A" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-clave">E3813</td>
            <td>PROFESOR TITULAR "A" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3715</td>
            <td>E3715 + 6 a 9 HORAS — PROFESOR TITULAR "B" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-clave">E3815</td>
            <td>PROFESOR TITULAR "B" (E.S.) TIEMPO COMPLETO</td>
          </tr>
          <tr>
            <td class="col-clave">E3717</td>
            <td>E3717 + 6 a 9 HORAS — PROFESOR TITULAR "C" (E.S.) 3/4 DE TIEMPO</td>
            <td class="col-clave">E3817</td>
            <td>PROFESOR TITULAR "C" (E.S.) TIEMPO COMPLETO</td>
          </tr>
        </tbody>
      </table>

      <div class="notas-anexo2">
        <div>* Sin importar la categoría que ostente la o el trabajador(a) (E3519, E3521 o E3525).</div>
        <div>** Sin importar la categoría a la que aspire la o el trabajador(a) (E3607, E3609, E3611, E3613, E3615 o E3617).</div>
      </div>
      @else
        <div class="anexo-encabezado">
          <div class="anexo-desc">Anexo 2.- Documentación requerida para el personal no docente.</div>
          <div class="anexo-inst">TECNOLÓGICO NACIONAL DE MÉXICO</div>
          <div class="anexo-tabla-nombre">DOCUMENTOS PARA INTEGRAR EL EXPEDIENTE</div>
        </div>
        <table class="tabla-anexo">
          <thead>
            <tr>
              <th>DOCUMENTO</th>
              <th>DESCRIPCIÓN</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($documentRequirements as $requirement)
              <tr>
                <td>{{ $requirement['label'] }}</td>
                <td>{{ $requirement['description'] }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>

    <div class="footer-wrapper">
      <div class="footer-grid">
        <img src="{{ $imagePath('images/convocatorias/margarita-maza-2026.png') }}" alt="2026 Año de Margarita Maza" class="logo-margarita" />
        <div class="footer-direccion">
          Av. Universidad 1200, col. Xoco, Alcaldía Benito Juárez, C.P. 03330, Ciudad de México.<br />
          Tel. (55) 3600-2511, ext. 64851 &nbsp;&nbsp; e-mail: dirección@tecnm.mx &nbsp;&nbsp; www.tecnm.mx
        </div>
        <div class="footer-distintivos">
          <img src="{{ $imagePath('images/convocatorias/igualdad-laboral.png') }}" alt="Norma Mexicana en Igualdad Laboral y No Discriminación" />
          <img src="{{ $imagePath('images/convocatorias/espacio-libre-plastico.png') }}" alt="Espacio 100% Libre de Plástico" />
        </div>
      </div>
      <div class="numero-pagina">Página 7</div>
    </div>
  </div>
</div>
