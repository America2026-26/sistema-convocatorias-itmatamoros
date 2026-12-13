<?php

namespace App\Services;

use App\Models\Convocatoria;
use App\Models\ConvocatoriaPlantilla;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\Settings as WordSettings;
use PhpOffice\PhpWord\TemplateProcessor as WordTemplateProcessor;
use RuntimeException;
use ZipArchive;

class ConvocatoriaDocxPdfGenerator
{
    private const WORD_NAMESPACE = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const PDF_CACHE_VERSION = 2;

    private const PDF_CACHE_TTL_DAYS = 30;

    public function __construct(
        private LibreOfficeDocxPdfConverter $pdfConverter,
        private BusinessDayCalendar $businessDays,
        private OneDriveStoragePaths $storagePaths,
    ) {}

    public function createFilledDocx(Convocatoria $convocatoria): string
    {
        $templateType = $this->templateTypeFor($convocatoria);
        $templatePath = $this->activeTemplatePath($templateType);
        $temporaryDocxPath = tempnam(storage_path('app'), 'convocatoria-docx-');

        if ($temporaryDocxPath === false) {
            throw new RuntimeException('No fue posible preparar el DOCX de la convocatoria.');
        }

        try {
            if (! copy($templatePath, $temporaryDocxPath)) {
                throw new RuntimeException('No fue posible preparar una copia de la plantilla DOCX.');
            }

            $zip = new ZipArchive;
            if ($zip->open($temporaryDocxPath) !== true) {
                throw new RuntimeException('No fue posible abrir la plantilla DOCX de convocatoria.');
            }

            $zipIsOpen = true;

            try {
                $documentXml = $zip->getFromName('word/document.xml');
                if ($documentXml === false) {
                    throw new RuntimeException('La plantilla DOCX no contiene el documento principal esperado.');
                }

                if ($this->containsTaggedVariables($documentXml)) {
                    if (! $zip->close()) {
                        throw new RuntimeException('No fue posible cerrar la plantilla DOCX de convocatoria.');
                    }

                    $zipIsOpen = false;
                    $this->fillTaggedTemplate($temporaryDocxPath, $convocatoria);
                } elseif ($templateType !== ConvocatoriaPlantilla::TYPE_OPEN) {
                    throw new RuntimeException(
                        'La plantilla DOCX '.$templateType.' debe incluir marcadores como ${clave_presupuestal} y ${fecha_inicio}.',
                    );
                } else {
                    $document = new DOMDocument;
                    $document->preserveWhiteSpace = true;
                    if (! $document->loadXML($documentXml, LIBXML_NONET)) {
                        throw new RuntimeException('No fue posible leer el contenido de la plantilla DOCX.');
                    }

                    $xpath = new DOMXPath($document);
                    $xpath->registerNamespace('w', self::WORD_NAMESPACE);
                    $this->fillDocument($xpath, $convocatoria);

                    $updatedXml = $document->saveXML();
                    if ($updatedXml === false || ! $zip->addFromString('word/document.xml', $updatedXml)) {
                        throw new RuntimeException('No fue posible guardar los datos en la plantilla DOCX.');
                    }

                    if (! $zip->close()) {
                        throw new RuntimeException('No fue posible cerrar el DOCX de convocatoria generado.');
                    }

                    $zipIsOpen = false;
                }
            } finally {
                if ($zipIsOpen && ! $zip->close()) {
                    Log::warning('No se pudo cerrar el archivo DOCX temporal de una convocatoria.');
                }
            }

            $contents = file_get_contents($temporaryDocxPath);
            if ($contents === false) {
                throw new RuntimeException('No fue posible leer el DOCX de convocatoria generado.');
            }

            return $contents;
        } finally {
            $this->deleteTemporaryFile($temporaryDocxPath);
        }
    }

    public function generatePdf(Convocatoria $convocatoria): string
    {
        $cache = Cache::store('file');
        $cacheKey = $this->pdfCacheKey($convocatoria);
        $cachedPdf = $cache->get($cacheKey);

        if (is_string($cachedPdf) && str_starts_with($cachedPdf, '%PDF-')) {
            return $this->temporaryPdf($cachedPdf);
        }

        if ($cachedPdf !== null) {
            $cache->forget($cacheKey);
            Log::warning('Se descartó un PDF inválido de la caché de convocatorias.', [
                'convocatoria_id' => $convocatoria->id,
            ]);
        }

        $generatedPdfPath = $this->pdfConverter->convert($this->createFilledDocx($convocatoria));
        $pdfContents = file_get_contents($generatedPdfPath);

        if (! is_string($pdfContents) || ! str_starts_with($pdfContents, '%PDF-')) {
            $this->deleteTemporaryFile($generatedPdfPath);

            throw new RuntimeException('No fue posible leer el PDF generado para almacenarlo en caché.');
        }

        if (! $cache->put($cacheKey, $pdfContents, now()->addDays(self::PDF_CACHE_TTL_DAYS))) {
            Log::warning('No se pudo guardar el PDF de una convocatoria en la caché.', [
                'convocatoria_id' => $convocatoria->id,
            ]);
        }

        return $generatedPdfPath;
    }

    public function persistPdf(Convocatoria $convocatoria): string
    {
        $temporaryPdfPath = $this->generatePdf($convocatoria);
        $pdfContents = file_get_contents($temporaryPdfPath);

        try {
            if (! is_string($pdfContents) || ! str_starts_with($pdfContents, '%PDF-')) {
                throw new RuntimeException('No fue posible leer el PDF de la convocatoria para almacenarlo.');
            }

            $path = $this->pdfStoragePath($convocatoria);
            if (! Storage::disk(OneDriveDocumentStorage::SYNC_DISK)->put($path, $pdfContents)) {
                throw new RuntimeException('No fue posible guardar el PDF de la convocatoria en el almacenamiento sincronizado.');
            }

            return $path;
        } finally {
            $this->deleteTemporaryFile($temporaryPdfPath);
        }
    }

    public function pdfStoragePath(Convocatoria $convocatoria): string
    {
        return $this->storagePaths->convocatoriaPdf($convocatoria);
    }

    public function hasTemplateAvailable(Convocatoria $convocatoria): bool
    {
        $templateType = $this->templateTypeFor($convocatoria);

        if ($templateType === ConvocatoriaPlantilla::TYPE_OPEN) {
            return true;
        }

        return ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', $templateType)
            ->where('es_actual', true)
            ->first()
            ?->isUploadedDocx() ?? false;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function fillDocument(DOMXPath $xpath, Convocatoria $convocatoria): void
    {
        $details = $convocatoria->detalles_especificos ?? [];
        $issueDate = Carbon::parse(
            $details['fecha_emision'] ?? $convocatoria->fecha_inicio,
        );
        $institute = $this->detail($details, 'instituto', 'Instituto Tecnológico');
        $number = $this->detail($details, 'numero_convocatoria', 'Pendiente de asignar');

        $this->replaceParagraphContaining(
            $xpath,
            'Lugar y Fecha',
            $this->detail($details, 'lugar_emision', 'Lugar')
                .', '.$this->formatSpanishDate($issueDate),
        );
        $this->replaceParagraphContaining(
            $xpath,
            'Convocatoria Docente N°___',
            'Convocatoria '.($convocatoria->tipo_personal === 'Docente' ? 'Docente' : 'No Docente').' N° '.$number,
        );
        if ($convocatoria->tipo_personal === 'Docente') {
            $this->replaceParagraphContaining(
                $xpath,
                'la Dirección de este Instituto:',
                'la Dirección del '.$institute.':',
            );
        } else {
            $this->replaceParagraphTextContaining(
                $xpath,
                'Con fundamento en la Ley Federal',
                'Con fundamento en la normatividad laboral e institucional vigente aplicable al personal no docente y de acuerdo con las necesidades de servicio del '.$institute.', se convoca a las personas interesadas que cumplan con el perfil y los requisitos de ingreso del puesto que se describe:',
            );
            $this->replaceParagraphTextContaining(
                $xpath,
                'A todas las personas interesadas en participar en la Convocatoria',
                'A todas las personas interesadas en participar en esta convocatoria para cubrir la vacante no docente que se describe:',
            );
        }

        $salary = number_format(
            (float) ($details['salario'] ?? $convocatoria->salario ?? 0),
            2,
            '.',
            ',',
        );
        $hours = $this->detail($details, 'horas', 'No especificadas');
        if ($hours !== 'No especificadas' && preg_match('/\\bhora(?:s)?\\b/iu', $hours) !== 1) {
            $hours .= ' HORAS';
        }

        foreach ([
            'CLAVE PRESUPUESTAL DE LA PLAZA' => $this->detail($details, 'clave_presupuestal', 'No especificada'),
            'DESCRIPCIÓN DE LA PLAZA' => $this->detail($details, 'descripcion_plaza', 'No especificada'),
            'SALARIO MENSUAL (CONCEPTO 07)' => '$'.$salary,
            'CATEGORÍA Y NIVEL' => $this->detail($details, 'categoria_nivel', $convocatoria->categoria_nivel ?? 'No especificada'),
            'HORAS' => $hours,
        ] as $label => $value) {
            $this->replaceNextRowValue($xpath, $label, $value);
        }

        if ($convocatoria->tipo_personal === 'Docente') {
            $this->replaceParagraphContaining(
                $xpath,
                'Solo seleccionar 1',
                'Área seleccionada: '.$this->detail($details, 'area_conocimiento', 'No especificada'),
            );
            foreach ([
                'DISCIPLINA DEL ÁREA DE CONOCIMIENTO' => $this->detail($details, 'area_materia', 'No especificada'),
                'ASIGNATURA(S) (MÁX 3 DIFERENTES Y PERTENEZCAN AL ÁREA DE CONOCIMIENTO)' => implode(
                    ', ',
                    array_filter((array) ($details['asignaturas'] ?? []), 'is_string'),
                ) ?: 'No especificadas',
                'JORNADA DE TRABAJO' => $this->detail($details, 'jornada_dias', 'No especificada'),
                'HORARIO DE LABORES' => $this->detail($details, 'horario_laboral', 'No especificado'),
                'PERIODO DE CONTRATACIÓN' => $this->detail(
                    $details,
                    'periodo_contratacion',
                    'Por definir',
                ),
                'ADSCRIPCIÓN' => $this->detail($details, 'adscripcion', 'No especificada'),
                'DEPARTAMENTO DE ADSCRIPCIÓN' => $this->detail($details, 'departamento_adscripcion', 'No especificado'),
            ] as $label => $value) {
                $this->replaceValueInLabeledRow(
                    $xpath,
                    $label,
                    $value,
                    $label !== 'PERIODO DE CONTRATACIÓN',
                );
            }

            $this->replaceParagraphContaining(
                $xpath,
                'Requisitos Reglamentarios;',
                'Requisitos reglamentarios: '.$this->detail(
                    $details,
                    'requisitos_reglamentarios',
                    'Por definir.',
                ),
            );
            $this->replaceParagraphContaining(
                $xpath,
                'Describir el perfil profesional general requerido',
                $this->detail($details, 'perfil_academico', 'Perfil profesional por definir.'),
            );
        } else {
            foreach ([
                'DEPARTAMENTO DE ADSCRIPCIÓN' => [
                    'REQUISITOS DE INGRESO',
                    $this->detail($details, 'requisitos_ingreso', 'No especificados'),
                ],
                'ADSCRIPCIÓN' => [
                    'DEPARTAMENTO DE ADSCRIPCIÓN',
                    $this->detail($details, 'departamento_adscripcion', 'No especificado'),
                ],
                'ÁREA DE CONOCIMIENTO' => [
                    'GRUPO DEL PUESTO',
                    $this->detail($details, 'grupo_puesto', 'No especificado'),
                ],
                'DISCIPLINA DEL ÁREA DE CONOCIMIENTO' => [
                    'JORNADA Y HORARIO',
                    $this->detail($details, 'jornada_horario', 'No especificado'),
                ],
                'ASIGNATURA(S) (MÁX 3 DIFERENTES Y PERTENEZCAN AL ÁREA DE CONOCIMIENTO)' => [
                    'ADSCRIPCIÓN',
                    $this->detail($details, 'adscripcion', 'No especificada'),
                ],
                'JORNADA DE TRABAJO' => [
                    'ESCOLARIDAD MÍNIMA',
                    $this->detail($details, 'escolaridad_minima', 'No especificada'),
                ],
                'HORARIO DE LABORES' => [
                    'COMPETENCIAS',
                    $this->detail($details, 'competencias', 'No especificadas'),
                ],
                'PERIODO DE CONTRATACIÓN' => [
                    'PERIODO DE CONTRATACIÓN',
                    $this->detail($details, 'periodo_contratacion', 'No especificado'),
                ],
            ] as $label => [$newLabel, $value]) {
                $this->replaceLabeledRow($xpath, $label, $newLabel, $value);
            }

            foreach ([
                'Requisitos Reglamentarios;' => 'Requisitos de ingreso: '.$this->detail($details, 'requisitos_ingreso', 'No especificados.'),
                'Para el personal adscrito al TecNM federales' => 'La escolaridad y las competencias requeridas deberán acreditarse con la documentación correspondiente.',
                '(Describir el perfil profesional general requerido)' => 'Escolaridad mínima: '.$this->detail($details, 'escolaridad_minima', 'No especificada.'),
                'Contar con carreras afines a el área de conocimiento.' => 'Competencias requeridas: '.$this->detail($details, 'competencias', 'No especificadas.'),
                'Nota: El perfil profesional debe ser acorde' => 'Requisitos de ingreso: '.$this->detail($details, 'requisitos_ingreso', 'No especificados.'),
                '1. Los aspirantes se someterán a los procedimientos y pruebas' => '1. Las personas aspirantes serán valoradas conforme a la escolaridad mínima, competencias y requisitos de ingreso establecidos para el puesto.',
                '“Artículo 129. La Comisión Dictaminadora' => 'La evaluación se realizará considerando los requisitos y competencias establecidos para el puesto.',
                'Los exámenes y pruebas de los concursos serán siempre' => 'La información relativa a las etapas de evaluación se comunicará por los medios oficiales del Instituto.',
                '2. Los criterios de selección se apegarán' => '2. Los criterios de selección corresponderán al perfil y los requisitos de ingreso establecidos para la vacante.',
                '3. En condiciones similares, tendrán preferencia' => '3. El proceso se desarrollará en condiciones de igualdad para las personas participantes.',
                'La(s) fecha(s), hora(s) y lugar(es) del(los) examen(es)' => 'Las fechas, horarios y lugares de evaluación se comunicarán oportunamente a las personas participantes.',
            ] as $search => $replacement) {
                $this->replaceParagraphTextContaining($xpath, $search, $replacement, false);
            }

            foreach ([
                'a) Crítica escrita del programa de estudios',
                'b) Exposición escrita de un tema',
                'c) Exposición oral de los puntos anteriores.',
                'd) Interrogatorio sobre la materia.',
                'e) Prueba didáctica, consistente en una exposición',
                'f) Formulación de un proyecto de investigación',
                'g) El desarrollo de las prácticas correspondientes.',
            ] as $search) {
                $this->removeParagraphContaining($xpath, $search);
            }

            $this->removeParagraphContaining($xpath, 'ANEXO 1. CONSIDERACIONES PARA EL PROCEDIMIENTO');
            $this->removeTableContaining($xpath, 'PASO');
            $this->replaceLabeledRow(
                $xpath,
                'LUGAR, FECHA Y HORA DE PRESENTACIÓN DE LAS PRUEBAS (De acuerdo con el Artículo 129 del RITPDIT)',
                'ETAPAS DE EVALUACIÓN',
                'La evaluación considerará el perfil y los requisitos establecidos para el puesto.',
            );
            $this->replaceLabeledRow(
                $xpath,
                'PROCESO DE DICTAMINACIÓN Y ENTREGA DE DICTAMEN(ES) PRELIMINAR(ES)',
                'COMUNICACIÓN DE RESULTADOS',
                'Los resultados se comunicarán por los medios oficiales del Instituto.',
            );
        }

        $closingDate = Carbon::parse($convocatoria->fecha_fin);
        $receptionStart = Carbon::parse($details['fecha_recepcion_inicio'] ?? $convocatoria->fecha_inicio);
        $receptionEnd = Carbon::parse($details['fecha_recepcion_fin'] ?? $closingDate);
        $validityStart = $convocatoria->tipo_concurso === ConvocatoriaPlantilla::TYPE_CLOSED
            ? Carbon::parse($convocatoria->fecha_inicio)
            : $issueDate;
        $validityEnd = Carbon::parse(
            $details['fecha_fin_vigencia']
                ?? ($convocatoria->tipo_concurso === ConvocatoriaPlantilla::TYPE_CLOSED
                    ? $closingDate
                    : ($details['fecha_limite_dictamenes']
                        ?? $this->businessDays
                            ->naturalDeadline($issueDate, Convocatoria::PUBLICATION_VALIDITY_DAYS)
                            ->toDateString())),
        );
        $receptionText = isset($details['lugar_recepcion']) || isset($details['horario_recepcion'])
            ? $this->detail(
                $details,
                'lugar_recepcion',
                $this->detail($details, 'lugar_emision', 'Lugar por definir'),
            ).', del '.$this->formatSpanishDate($receptionStart)
                .' al '.$this->formatSpanishDate($receptionEnd)
                .', horario: '.$this->detail($details, 'horario_recepcion', 'Por definir')
            : 'Del '.$this->formatSpanishDate(Carbon::parse($convocatoria->fecha_inicio))
                .' al '.$this->formatSpanishDate($closingDate);
        $this->replaceValueInLabeledRow(
            $xpath,
            'PERIODO DE VIGENCIA DE LA CONVOCATORIA',
            'Del '.$this->formatSpanishDate($validityStart).' al '.$this->formatSpanishDate($validityEnd),
        );
        $this->replaceValueInLabeledRow(
            $xpath,
            'PUBLICACIÓN DE LA CONVOCATORIA, LUGAR, FECHA Y HORA DE RECEPCIÓN DE LA DOCUMENTACIÓN REQUERIDA',
            $receptionText,
        );
    }

    private function containsTaggedVariables(string $documentXml): bool
    {
        return preg_match('/\$\{[A-Za-z0-9_]+\}/', strip_tags($documentXml)) === 1;
    }

    private function fillTaggedTemplate(string $templatePath, Convocatoria $convocatoria): void
    {
        $originalTempDir = WordSettings::getTempDir();
        $originalOutputEscaping = WordSettings::isOutputEscapingEnabled();
        WordSettings::setTempDir(storage_path('app'));
        WordSettings::setOutputEscapingEnabled(true);

        try {
            $processor = new WordTemplateProcessor($templatePath);
            $variables = $processor->getVariables();
            $values = $this->templateValues($convocatoria);
            $unmappedVariables = array_values(array_diff($variables, array_keys($values)));

            if ($unmappedVariables !== []) {
                throw new RuntimeException(
                    'La plantilla DOCX contiene campos sin correspondencia: '.implode(', ', $unmappedVariables).'.',
                );
            }

            $processor->setValues($values);
            $processor->saveAs($templatePath);
        } finally {
            WordSettings::setOutputEscapingEnabled($originalOutputEscaping);
            WordSettings::setTempDir($originalTempDir);
        }
    }

    /**
     * @return array<string, string>
     */
    private function templateValues(Convocatoria $convocatoria): array
    {
        $details = $convocatoria->detalles_especificos ?? [];
        $isTeaching = $convocatoria->tipo_personal === 'Docente';
        $isClosed = $convocatoria->tipo_concurso === ConvocatoriaPlantilla::TYPE_CLOSED;
        $issueDate = Carbon::parse(
            $details['fecha_emision'] ?? $convocatoria->fecha_publicacion ?? $convocatoria->fecha_inicio,
        );
        $deadline = $details['fecha_limite_dictamenes']
            ?? $details['fecha_fin_vigencia']
            ?? $this->businessDays
                ->naturalDeadline($issueDate, Convocatoria::PUBLICATION_VALIDITY_DAYS)
                ->toDateString();
        $validityEnd = $details['fecha_fin_vigencia']
            ?? ($isClosed ? $convocatoria->fecha_fin : $deadline);
        $validityStart = $isClosed
            ? Carbon::parse($convocatoria->fecha_inicio)
            : $issueDate;
        $validityEnd = Carbon::parse(
            $details['fecha_fin_vigencia']
                ?? ($isClosed
                    ? $convocatoria->fecha_fin
                    : ($details['fecha_limite_dictamenes']
                        ?? $this->businessDays
                            ->naturalDeadline($issueDate, Convocatoria::PUBLICATION_VALIDITY_DAYS)
                            ->toDateString())),
        );
        $validityPeriod = 'Del '.$this->formatSpanishDate($validityStart)
            .' al '.$this->formatSpanishDate($validityEnd);
        $contractPeriod = $isTeaching
            ? $this->detail(
                $details,
                'periodo_contratacion',
                $this->detail($details, 'requisitos_ingreso', 'Por definir'),
            )
            : $this->detail($details, 'periodo_contratacion', 'No especificado');
        $entryRequirements = $isTeaching
            ? $contractPeriod
            : $this->detail($details, 'requisitos_ingreso', 'No especificados');
        $receptionStart = Carbon::parse($details['fecha_recepcion_inicio'] ?? $convocatoria->fecha_inicio);
        $receptionEnd = Carbon::parse($details['fecha_recepcion_fin'] ?? $convocatoria->fecha_fin);
        $applicantDocumentRequirements = $convocatoria->applicantDocumentRequirements();
        $salary = number_format(
            (float) ($details['salario'] ?? $convocatoria->salario ?? 0),
            2,
            '.',
            ',',
        );
        $hours = $this->detail($details, 'horas', '');
        $hoursValue = preg_match('/^\s*(\d+(?:[.,]\d+)?)/u', $hours, $hoursMatches) === 1
            ? $hoursMatches[1]
            : $hours;
        $formattedTeachingHours = $this->formatJornada($hours);
        $monthlyAllowance = $details['despensa_mensual'] ?? null;
        $formatOptionalDate = fn (string $field): string => ! empty($details[$field])
            ? $this->formatSpanishDate($details[$field])
            : '';

        return [
            'lugar_emision' => $this->detail($details, 'lugar_emision', 'Lugar por definir'),
            'localidad_instituto' => $this->detail(
                $details,
                'localidad_instituto',
                $this->detail($details, 'lugar_emision', 'Matamoros, Tamaulipas'),
            ),
            'fecha_emision' => $this->formatSpanishDate($issueDate),
            'tipo_personal' => $convocatoria->tipo_personal,
            'tipo_concurso' => $convocatoria->tipo_concurso,
            'titulo' => $convocatoria->titulo,
            'numero_convocatoria' => $this->detail($details, 'numero_convocatoria', 'Pendiente de asignar'),
            'instituto' => $this->detail($details, 'instituto', 'Instituto Tecnológico'),
            'fundamento_normativo' => $this->detail(
                $details,
                'fundamento_normativo',
                $isTeaching
                    ? 'Normatividad laboral vigente aplicable al personal docente.'
                    : 'Normatividad laboral e institucional vigente aplicable al personal no docente.',
            ),
            'clave_o_grupo' => $this->detail(
                $details,
                'clave_presupuestal',
                $this->detail($details, 'grupo_puesto', 'No especificado'),
            ),
            'clave_presupuestal' => $this->detail($details, 'clave_presupuestal', 'No especificada'),
            'ur' => $this->detail($details, 'ur', 'No especificada'),
            'diagonal' => $this->detail($details, 'diagonal', 'No especificada'),
            'descripcion_plaza' => $this->detail($details, 'descripcion_plaza', 'No especificada'),
            'grupo_puesto' => $this->detail($details, 'grupo_puesto', ''),
            'categoria_nivel' => $this->detail(
                $details,
                'categoria_nivel',
                $this->detail(
                    $details,
                    $isTeaching ? 'categoria_aspirada' : 'categoria_vacante',
                    $convocatoria->categoria_nivel ?? 'No especificada',
                ),
            ),
            'categoria_y_nivel' => $this->detail(
                $details,
                'categoria_nivel',
                $this->detail(
                    $details,
                    $isTeaching ? 'categoria_aspirada' : 'categoria_vacante',
                    $convocatoria->categoria_nivel ?? 'No especificada',
                ),
            ),
            'plazas_disponibles' => (string) $convocatoria->availablePositionsCount(),
            'jornada_horario' => $this->detail(
                $details,
                'jornada_horario',
                $convocatoria->jornada_horario ?? 'No especificado',
            ),
            'salario' => '$'.$salary,
            'salario_mensual' => '$'.$salary,
            'despensa_mensual' => $monthlyAllowance === null || $monthlyAllowance === ''
                ? ''
                : '$'.number_format((float) $monthlyAllowance, 2, '.', ','),
            'horas' => $hoursValue,
            'jornada' => $this->detail($details, 'jornada', $formattedTeachingHours),
            'hora_inicio_m' => $this->detail($details, 'hora_inicio_m', '12:00'),
            'hora_fin_m' => $this->detail($details, 'hora_fin_m', $isTeaching ? '14:00' : '13:00'),
            'hora_inicio_v' => $this->detail($details, 'hora_inicio_v', $isTeaching ? '16:00' : '17:00'),
            'hora_fin_v' => $this->detail($details, 'hora_fin_v', '19:00'),
            'dia_desierto' => $formatOptionalDate('dia_desierto'),
            'fecha_inicio_dit' => $formatOptionalDate('fecha_inicio_dit'),
            'fecha_fin_dit' => $formatOptionalDate('fecha_fin_dit'),
            'fecha_resultados_pre' => $formatOptionalDate('fecha_resultados_pre'),
            'fecha_inconformidad' => $formatOptionalDate('fecha_inconformidad'),
            'hora_inicio_in' => $this->detail($details, 'hora_inicio_in', '12:00'),
            'hora_fin_in' => $this->detail($details, 'hora_fin_in', '13:00'),
            'fecha_dictamen_def' => $formatOptionalDate('fecha_dictamen_def'),
            'area_conocimiento' => $this->detail($details, 'area_conocimiento', ''),
            'area_materia' => $this->detail($details, 'area_materia', ''),
            'asignaturas' => implode(', ', array_filter((array) ($details['asignaturas'] ?? []), 'is_string')),
            'jornada_dias' => $this->detail($details, 'jornada_dias', ''),
            'horario_laboral' => $this->detail($details, 'horario_laboral', ''),
            'adscripcion' => $this->detail($details, 'adscripcion', ''),
            'departamento_adscripcion' => $this->detail($details, 'departamento_adscripcion', ''),
            'escolaridad_minima' => $this->detail($details, 'escolaridad_minima', ''),
            'competencias' => $this->detail($details, 'competencias', ''),
            'perfil_academico' => $this->detail($details, 'perfil_academico', ''),
            'requisitos_reglamentarios' => $this->detail($details, 'requisitos_reglamentarios', ''),
            'generales' => $this->detail($details, 'generales', ''),
            'alternativa1' => $this->alternativeValue($details, '1', ! $isTeaching),
            'alternativa2' => $this->alternativeValue($details, '2', ! $isTeaching),
            'periodo_contratacion' => $contractPeriod,
            'requisitos_ingreso' => $entryRequirements,
            'lugar_recepcion' => $this->detail(
                $details,
                'lugar_recepcion',
                $this->detail($details, 'lugar_emision', 'Lugar por definir'),
            ),
            'periodo_recepcion' => $this->formatSpanishDate($receptionStart)
                .' al '.$this->formatSpanishDate($receptionEnd),
            'horario_recepcion' => $this->detail($details, 'horario_recepcion', 'Por definir'),
            'periodo_vigencia' => $validityPeriod,
            'pruebas_evaluacion' => $isTeaching
                ? implode('; ', Convocatoria::EVALUATION_TESTS)
                : 'Evaluación conforme al perfil, la escolaridad, las competencias y los requisitos de ingreso del puesto.',
            'requisitos_especificos' => (string) ($convocatoria->requisitos_especificos ?? ''),
            'fecha_inicio' => $this->formatSpanishDate(Carbon::parse($convocatoria->fecha_inicio)),
            'fecha_fin' => $this->formatSpanishDate(Carbon::parse($convocatoria->fecha_fin)),
            'fecha_limite_dictamenes' => $this->formatSpanishDate(Carbon::parse($deadline)),
            'fecha_evaluacion' => 'Se notificará oportunamente',
            'hora_evaluacion' => 'Se notificará oportunamente',
            'lugar_evaluacion' => 'Se informará por medios oficiales',
            'fecha_fin_vigencia' => $this->formatSpanishDate($validityEnd),
            'documentacion_obligatoria' => $this->detail($details, 'documentacion_obligatoria', ''),
            'fecha_resultados' => 'Se notificará por medios oficiales',
            'nombre_director' => $this->detail($details, 'nombre_director', ''),
            'observaciones_area' => $this->detail($details, 'observaciones_area', ''),
            'documento_cv' => $applicantDocumentRequirements['cv_documentado']['label'] ?? '',
            'documento_titulos' => $applicantDocumentRequirements['titulos_grados']['label'] ?? '',
            'documento_identificacion' => $applicantDocumentRequirements['identificacion_oficial']['label'] ?? '',
            'documentos_adicionales' => $this->detail(
                $details,
                'documentos_adicionales',
                $this->detail($details, 'documentacion_obligatoria', ''),
            ),
        ];
    }

    private function formatSpanishDate(\DateTimeInterface|string $date): string
    {
        return Carbon::parse($date)
            ->locale('es')
            ->translatedFormat('j \\d\\e F \\d\\e Y');
    }

    private function formatJornada(string $hours): string
    {
        if (preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*(?:horas?|hrs?)?\s*$/iu', $hours, $matches) !== 1) {
            return $hours;
        }

        $numericHours = (float) str_replace(',', '.', $matches[1]);
        if ($numericHours >= 20) {
            return '00.0';
        }

        $formattedHours = number_format($numericHours, 1, '.', '');

        return $numericHours < 10 ? '0'.$formattedHours : $formattedHours;
    }

    private function replaceNextRowValue(DOMXPath $xpath, string $label, string $value): void
    {
        foreach ($this->tables($xpath) as $table) {
            $rows = $this->rows($xpath, $table);

            foreach ($rows as $rowIndex => $row) {
                $cells = $this->cells($xpath, $row);

                foreach ($cells as $columnIndex => $cell) {
                    if ($this->normalizeText($cell->textContent) !== $this->normalizeText($label)) {
                        continue;
                    }

                    $valueRow = $rows[$rowIndex + 1] ?? null;
                    $valueCell = $valueRow === null
                        ? null
                        : ($this->cells($xpath, $valueRow)[$columnIndex] ?? null);

                    if (! $valueCell instanceof DOMElement) {
                        break;
                    }

                    $this->setElementText($xpath, $valueCell, $value);

                    return;
                }
            }
        }

        throw new RuntimeException("La plantilla DOCX no contiene el campo de tabla {$label}.");
    }

    private function replaceValueInLabeledRow(
        DOMXPath $xpath,
        string $label,
        string $value,
        bool $required = true,
    ): void {
        foreach ($this->tables($xpath) as $table) {
            foreach ($this->rows($xpath, $table) as $row) {
                $cells = $this->cells($xpath, $row);
                $labelCell = $cells[0] ?? null;
                $valueCell = $cells[1] ?? null;

                if (
                    ! $labelCell instanceof DOMElement
                    || ! $valueCell instanceof DOMElement
                    || $this->normalizeText($labelCell->textContent) !== $this->normalizeText($label)
                ) {
                    continue;
                }

                $this->setElementText($xpath, $valueCell, $value);

                return;
            }
        }

        if ($required) {
            throw new RuntimeException("La plantilla DOCX no contiene la fila {$label}.");
        }
    }

    private function replaceParagraphContaining(DOMXPath $xpath, string $search, string $replacement): void
    {
        $paragraphs = $xpath->query('//w:p');
        if ($paragraphs === false) {
            throw new RuntimeException('No fue posible inspeccionar los párrafos de la plantilla DOCX.');
        }

        foreach ($paragraphs as $paragraph) {
            if (! $paragraph instanceof DOMElement || ! str_contains($paragraph->textContent, $search)) {
                continue;
            }

            $updatedText = str_replace($search, $replacement, $paragraph->textContent);
            $this->setElementText($xpath, $paragraph, $updatedText);

            return;
        }

        throw new RuntimeException("La plantilla DOCX no contiene el texto esperado: {$search}.");
    }

    private function replaceParagraphTextContaining(
        DOMXPath $xpath,
        string $search,
        string $replacement,
        bool $required = true,
    ): void {
        $paragraphs = $xpath->query('//w:p');
        if ($paragraphs === false) {
            throw new RuntimeException('No fue posible inspeccionar los párrafos de la plantilla DOCX.');
        }

        foreach ($paragraphs as $paragraph) {
            if (! $paragraph instanceof DOMElement || ! str_contains($paragraph->textContent, $search)) {
                continue;
            }

            $this->setElementText($xpath, $paragraph, $replacement);

            return;
        }

        if ($required) {
            throw new RuntimeException("La plantilla DOCX no contiene el texto esperado: {$search}.");
        }
    }

    private function removeParagraphContaining(DOMXPath $xpath, string $search): void
    {
        $paragraphs = $xpath->query('//w:p');
        if ($paragraphs === false) {
            throw new RuntimeException('No fue posible inspeccionar los párrafos de la plantilla DOCX.');
        }

        foreach ($paragraphs as $paragraph) {
            if (
                $paragraph instanceof DOMElement
                && str_contains($paragraph->textContent, $search)
                && $paragraph->parentNode !== null
            ) {
                $paragraph->parentNode->removeChild($paragraph);

                return;
            }
        }
    }

    private function removeTableContaining(DOMXPath $xpath, string $search): void
    {
        foreach ($this->tables($xpath) as $table) {
            if (str_contains($table->textContent, $search) && $table->parentNode !== null) {
                $table->parentNode->removeChild($table);

                return;
            }
        }
    }

    private function replaceLabeledRow(
        DOMXPath $xpath,
        string $oldLabel,
        string $newLabel,
        string $value,
    ): void {
        foreach ($this->tables($xpath) as $table) {
            foreach ($this->rows($xpath, $table) as $row) {
                $cells = $this->cells($xpath, $row);
                $labelCell = $cells[0] ?? null;
                $valueCell = $cells[1] ?? null;

                if (
                    ! $labelCell instanceof DOMElement
                    || ! $valueCell instanceof DOMElement
                    || $this->normalizeText($labelCell->textContent) !== $this->normalizeText($oldLabel)
                ) {
                    continue;
                }

                $this->setElementText($xpath, $labelCell, $newLabel);
                $this->setElementText($xpath, $valueCell, $value);

                return;
            }
        }

        throw new RuntimeException("La plantilla DOCX no contiene la fila {$oldLabel}.");
    }

    private function setElementText(DOMXPath $xpath, DOMElement $element, string $value): void
    {
        $textNodes = $xpath->query('.//w:t', $element);
        if ($textNodes === false || $textNodes->length === 0) {
            throw new RuntimeException('La plantilla DOCX contiene un campo sin espacio de texto editable.');
        }

        foreach ($textNodes as $index => $textNode) {
            $textNode->textContent = $index === 0 ? $value : '';
        }

        $firstTextNode = $textNodes->item(0);
        if ($firstTextNode instanceof DOMElement) {
            if ($value !== trim($value)) {
                $firstTextNode->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            }
        }
    }

    /**
     * @return list<DOMElement>
     */
    private function tables(DOMXPath $xpath): array
    {
        $tables = $xpath->query('//w:tbl');
        if ($tables === false) {
            throw new RuntimeException('No fue posible inspeccionar las tablas de la plantilla DOCX.');
        }

        return array_values(array_filter(
            iterator_to_array($tables),
            static fn ($table): bool => $table instanceof DOMElement,
        ));
    }

    /**
     * @return list<DOMElement>
     */
    private function rows(DOMXPath $xpath, DOMElement $table): array
    {
        $rows = $xpath->query('./w:tr', $table);
        if ($rows === false) {
            throw new RuntimeException('No fue posible inspeccionar las filas de la plantilla DOCX.');
        }

        return array_values(array_filter(
            iterator_to_array($rows),
            static fn ($row): bool => $row instanceof DOMElement,
        ));
    }

    /**
     * @return list<DOMElement>
     */
    private function cells(DOMXPath $xpath, DOMElement $row): array
    {
        $cells = $xpath->query('./w:tc', $row);
        if ($cells === false) {
            throw new RuntimeException('No fue posible inspeccionar las celdas de la plantilla DOCX.');
        }

        return array_values(array_filter(
            iterator_to_array($cells),
            static fn ($cell): bool => $cell instanceof DOMElement,
        ));
    }

    private function normalizeText(string $text): string
    {
        return preg_replace('/\\s+/u', ' ', trim($text)) ?? trim($text);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function detail(array $details, string $key, string $fallback): string
    {
        $value = $details[$key] ?? null;

        return is_scalar($value) && trim((string) $value) !== ''
            ? trim((string) $value)
            : $fallback;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function alternativeValue(
        array $details,
        string $number,
        bool $allowBlankWhenNotSelected = false,
    ): string {
        $field = 'alternativa'.$number;

        if (array_key_exists('alternativas_seleccionadas', $details)) {
            $selectedAlternatives = array_map(
                'strval',
                is_array($details['alternativas_seleccionadas'])
                    ? $details['alternativas_seleccionadas']
                    : [],
            );

            return in_array($number, $selectedAlternatives, true)
                ? $this->detail($details, $field, $allowBlankWhenNotSelected ? '' : 'Por definir')
                : ($allowBlankWhenNotSelected ? '' : 'No aplica.');
        }

        return (string) ($details['tipo_alternativa'] ?? '') === $number
            ? $this->detail($details, 'alternativa', $allowBlankWhenNotSelected ? '' : 'Por definir')
            : ($allowBlankWhenNotSelected ? '' : 'No aplica.');
    }

    private function templateTypeFor(Convocatoria $convocatoria): string
    {
        return $convocatoria->tipo_personal === 'No docente'
            ? ConvocatoriaPlantilla::TYPE_NON_TEACHING
            : $convocatoria->tipo_concurso;
    }

    private function activeTemplatePath(string $templateType): string
    {
        $template = ConvocatoriaPlantilla::query()
            ->where('tipo_concurso', $templateType)
            ->where('es_actual', true)
            ->first();

        if ($template?->isUploadedDocx()) {
            $path = $template->archivo_path;
            $disk = Storage::disk($template->storage_disk ?: 'local');

            if ($path === null || ! $disk->exists($path)) {
                throw new RuntimeException(
                    "La plantilla DOCX {$templateType} activa no está disponible en el almacenamiento.",
                );
            }

            return $disk->path($path);
        }

        if ($templateType === ConvocatoriaPlantilla::TYPE_CLOSED) {
            throw new RuntimeException('No hay una plantilla DOCX cerrada activa.');
        }

        if ($templateType === ConvocatoriaPlantilla::TYPE_NON_TEACHING) {
            throw new RuntimeException('No hay una plantilla DOCX no docente activa.');
        }

        $defaultPath = resource_path('convocatorias/Convocatoria_Abierta_2026.docx');
        if (! is_file($defaultPath)) {
            throw new RuntimeException('No se encuentra la plantilla DOCX abierta integrada al sistema.');
        }

        return $defaultPath;
    }

    private function pdfCacheKey(Convocatoria $convocatoria): string
    {
        $templateType = $this->templateTypeFor($convocatoria);
        $templatePath = $this->activeTemplatePath($templateType);
        $templateHash = hash_file('sha256', $templatePath);

        if (! is_string($templateHash)) {
            throw new RuntimeException('No fue posible verificar la plantilla DOCX de la convocatoria.');
        }

        return 'convocatoria-pdf:'.hash('sha256', serialize([
            self::PDF_CACHE_VERSION,
            $templateType,
            $templateHash,
            $convocatoria->getAttributes(),
        ]));
    }

    private function temporaryPdf(string $contents): string
    {
        $temporaryPdfPath = tempnam(storage_path('app'), 'convocatoria-pdf-');

        if ($temporaryPdfPath === false) {
            throw new RuntimeException('No fue posible preparar el PDF temporal de la convocatoria.');
        }

        if (file_put_contents($temporaryPdfPath, $contents) !== strlen($contents)) {
            $this->deleteTemporaryFile($temporaryPdfPath);

            throw new RuntimeException('No fue posible copiar el PDF de la caché para enviarlo.');
        }

        return $temporaryPdfPath;
    }

    private function deleteTemporaryFile(string|false $path): void
    {
        if ($path !== false && is_file($path) && ! unlink($path)) {
            Log::warning('No se pudo eliminar un archivo temporal de convocatoria.', [
                'path' => $path,
            ]);
        }
    }
}
