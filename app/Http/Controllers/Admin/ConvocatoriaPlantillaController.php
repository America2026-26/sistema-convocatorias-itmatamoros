<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ConvocatoriaPlantilla;
use App\Services\LibreOfficeDocxPdfConverter;
use App\Services\OneDriveDocumentStorage;
use App\Services\OneDriveStoragePaths;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ConvocatoriaPlantillaController extends Controller
{
    private const GUIDE_PATH = 'guias/plantillas-convocatoria.pdf';

    public function index(): View
    {
        $plantillasActuales = ConvocatoriaPlantilla::query()
            ->where('es_actual', true)
            ->get();

        return view('admin.convocatoria-plantillas.index', [
            'plantillas' => ConvocatoriaPlantilla::query()
                ->with('publicador')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(5),
            'plantillasActuales' => $plantillasActuales->pluck('id', 'tipo_concurso'),
            'plantillasActualesPorTipo' => $plantillasActuales->keyBy('tipo_concurso'),
            'tipos' => ConvocatoriaPlantilla::TYPES,
            'guideAvailable' => Storage::disk('local')->exists(self::GUIDE_PATH),
            'templateVariables' => $this->templateVariableGuide(),
        ]);
    }

    /**
     * @return list<array{variable: string, description: string, example: string}>
     */
    private function templateVariableGuide(): array
    {
        return [
            ['variable' => 'lugar_emision', 'description' => 'Lugar donde se emite la convocatoria.', 'example' => 'Instituto Tecnológico de Matamoros'],
            ['variable' => 'localidad_instituto', 'description' => 'Ciudad y estado del Instituto.', 'example' => 'Matamoros, Tamaulipas'],
            ['variable' => 'fecha_emision', 'description' => 'Fecha de publicación o emisión en formato largo.', 'example' => '8 de diciembre de 2026'],
            ['variable' => 'tipo_personal', 'description' => 'Personal al que corresponde la plaza.', 'example' => 'Docente'],
            ['variable' => 'tipo_concurso', 'description' => 'Clasificación de la convocatoria.', 'example' => 'Abierta'],
            ['variable' => 'titulo', 'description' => 'Título generado con la clave y la descripción de la plaza.', 'example' => 'E3617 - Profesor de matemáticas'],
            ['variable' => 'numero_convocatoria', 'description' => 'Número único asignado según el tipo de convocatoria.', 'example' => 'CAD001/2026'],
            ['variable' => 'instituto', 'description' => 'Nombre del Instituto que emite la convocatoria.', 'example' => 'Instituto Tecnológico de Matamoros'],
            ['variable' => 'fundamento_normativo', 'description' => 'Fundamento normativo aplicable al tipo de personal.', 'example' => 'Normatividad laboral vigente aplicable al personal docente.'],
            ['variable' => 'clave_o_grupo', 'description' => 'Clave presupuestal o grupo del puesto no docente.', 'example' => '1456 IP07539 00.0 000203'],
            ['variable' => 'clave_presupuestal', 'description' => 'Clave presupuestal de la plaza.', 'example' => 'E3617'],
            ['variable' => 'ur', 'description' => 'Clave de unidad responsable importada de la columna UR.', 'example' => 'ITM'],
            ['variable' => 'diagonal', 'description' => 'Diagonal de la persona o plaza en el catálogo.', 'example' => 'DIA-ND-001'],
            ['variable' => 'descripcion_plaza', 'description' => 'Descripción del puesto importada del catálogo.', 'example' => 'Profesor de matemáticas'],
            ['variable' => 'grupo_puesto', 'description' => 'Grupo o categoría del puesto no docente.', 'example' => 'Servicios generales'],
            ['variable' => 'categoria_nivel', 'description' => 'Categoría y nivel de la plaza.', 'example' => 'Profesor Asociado'],
            ['variable' => 'categoria_y_nivel', 'description' => 'Categoría y nivel aspirado o vacante.', 'example' => 'Profesor Asociado'],
            ['variable' => 'plazas_disponibles', 'description' => 'Cantidad de plazas disponibles para la convocatoria.', 'example' => '1'],
            ['variable' => 'jornada_horario', 'description' => 'Resumen de días y horario de labores.', 'example' => 'Lunes a viernes · 08:00 a 16:00'],
            ['variable' => 'salario', 'description' => 'Salario mensual con símbolo de moneda.', 'example' => '$25,000.00'],
            ['variable' => 'salario_mensual', 'description' => 'Salario mensual con símbolo de moneda.', 'example' => '$25,000.00'],
            ['variable' => 'despensa_mensual', 'description' => 'Ayuda mensual de despensa no docente con símbolo de moneda.', 'example' => '$1,518.54'],
            ['variable' => 'horas', 'description' => 'Cantidad de horas semanales o de la plaza; muestra solo el valor numérico.', 'example' => '20'],
            ['variable' => 'jornada', 'description' => 'Menos de 20 horas se muestran con un decimal; 20 o más se representa como 00.0 (tiempo completo).', 'example' => '00.0 (6 horas: 06.0)'],
            ['variable' => 'hora_inicio_m', 'description' => 'Inicio del horario de recepción matutino.', 'example' => '12:00'],
            ['variable' => 'hora_fin_m', 'description' => 'Fin del horario de recepción matutino (13:00 para no docente).', 'example' => '13:00'],
            ['variable' => 'hora_inicio_v', 'description' => 'Inicio del horario de recepción vespertino (17:00 para no docente).', 'example' => '17:00'],
            ['variable' => 'hora_fin_v', 'description' => 'Fin del horario de recepción vespertino.', 'example' => '19:00'],
            ['variable' => 'area_conocimiento', 'description' => 'Área de conocimiento de la plaza docente.', 'example' => 'Ciencias Exactas e Ingenierías'],
            ['variable' => 'area_materia', 'description' => 'Disciplina del área de conocimiento.', 'example' => 'Matemáticas'],
            ['variable' => 'asignaturas', 'description' => 'Asignaturas asociadas a la plaza.', 'example' => 'Álgebra, Cálculo'],
            ['variable' => 'jornada_dias', 'description' => 'Días de trabajo de la plaza.', 'example' => 'Lunes a viernes'],
            ['variable' => 'horario_laboral', 'description' => 'Horario de labores de la plaza.', 'example' => '08:00 a 16:00'],
            ['variable' => 'adscripcion', 'description' => 'Área o unidad de adscripción.', 'example' => 'Instituto Tecnológico de Matamoros'],
            ['variable' => 'departamento_adscripcion', 'description' => 'Departamento al que se adscribe la plaza.', 'example' => 'Ciencias Básicas'],
            ['variable' => 'escolaridad_minima', 'description' => 'Escolaridad mínima requerida para el puesto.', 'example' => 'Licenciatura'],
            ['variable' => 'competencias', 'description' => 'Competencias requeridas para el puesto.', 'example' => 'Atención y soporte'],
            ['variable' => 'perfil_academico', 'description' => 'Perfil académico requerido.', 'example' => 'Maestría en matemáticas'],
            ['variable' => 'requisitos_reglamentarios', 'description' => 'Requisitos reglamentarios aplicables.', 'example' => 'Cumplir la normativa vigente'],
            ['variable' => 'generales', 'description' => 'Texto de la columna GENERALES del Excel docente.', 'example' => 'Experiencia en docencia relacionada con la plaza'],
            ['variable' => 'alternativa1', 'description' => 'Texto de AlternativaI cuando está seleccionada; si no aplica, muestra “No aplica.”.', 'example' => 'Presentar programa de estudios'],
            ['variable' => 'alternativa2', 'description' => 'Texto de alternativaII cuando está seleccionada; si no aplica, muestra “No aplica.”.', 'example' => 'No aplica.'],
            ['variable' => 'periodo_contratacion', 'description' => 'Periodo previsto de contratación.', 'example' => '6 meses'],
            ['variable' => 'requisitos_ingreso', 'description' => 'Requisitos institucionales de ingreso.', 'example' => 'Acreditar experiencia laboral'],
            ['variable' => 'lugar_recepcion', 'description' => 'Lugar donde se recibe la documentación.', 'example' => 'TecNM de Matamoros'],
            ['variable' => 'periodo_recepcion', 'description' => 'Fechas de inicio y fin de recepción en formato largo.', 'example' => '8 de diciembre de 2026 al 22 de diciembre de 2026'],
            ['variable' => 'horario_recepcion', 'description' => 'Texto complementario del horario de recepción.', 'example' => '12:00 a 14:00 y 16:00 a 19:00'],
            ['variable' => 'periodo_vigencia', 'description' => 'Inicio y fin de vigencia en formato largo.', 'example' => 'Del 8 de diciembre de 2026 al 6 de febrero de 2027'],
            ['variable' => 'pruebas_evaluacion', 'description' => 'Pruebas de evaluación aplicables.', 'example' => 'Crítica escrita del programa de estudios o investigación'],
            ['variable' => 'requisitos_especificos', 'description' => 'Información o requisitos adicionales capturados en la convocatoria.', 'example' => 'Sin información adicional'],
            ['variable' => 'fecha_inicio', 'description' => 'Fecha de inicio en formato largo.', 'example' => '8 de diciembre de 2026'],
            ['variable' => 'fecha_fin', 'description' => 'Fecha de cierre en formato largo.', 'example' => '22 de diciembre de 2026'],
            ['variable' => 'dia_desierto', 'description' => 'Fecha en que se declararía desierto el concurso no docente.', 'example' => '23 de diciembre de 2026'],
            ['variable' => 'fecha_inicio_dit', 'description' => 'Inicio de la evaluación de expedientes no docentes.', 'example' => '23 de diciembre de 2026'],
            ['variable' => 'fecha_fin_dit', 'description' => 'Fin de la evaluación de expedientes no docentes.', 'example' => '22 de enero de 2027'],
            ['variable' => 'fecha_resultados_pre', 'description' => 'Fecha de publicación de resultados preliminares no docentes.', 'example' => '23 de enero de 2027'],
            ['variable' => 'fecha_inconformidad', 'description' => 'Fecha de recepción de inconformidades no docentes.', 'example' => '23 de enero de 2027'],
            ['variable' => 'hora_inicio_in', 'description' => 'Hora inicial para recibir inconformidades no docentes.', 'example' => '12:00'],
            ['variable' => 'hora_fin_in', 'description' => 'Hora final para recibir inconformidades no docentes.', 'example' => '13:00'],
            ['variable' => 'fecha_dictamen_def', 'description' => 'Fecha de publicación del dictamen definitivo no docente.', 'example' => '9 de febrero de 2027'],
            ['variable' => 'fecha_limite_dictamenes', 'description' => 'Fecha límite para dictámenes en formato largo.', 'example' => '6 de febrero de 2027'],
            ['variable' => 'fecha_evaluacion', 'description' => 'Aviso sobre la fecha de evaluación.', 'example' => 'Se notificará oportunamente'],
            ['variable' => 'hora_evaluacion', 'description' => 'Aviso sobre la hora de evaluación.', 'example' => 'Se notificará oportunamente'],
            ['variable' => 'lugar_evaluacion', 'description' => 'Aviso sobre el lugar de evaluación.', 'example' => 'Se informará por medios oficiales'],
            ['variable' => 'fecha_fin_vigencia', 'description' => 'Fecha final de vigencia en formato largo.', 'example' => '6 de febrero de 2027'],
            ['variable' => 'documentacion_obligatoria', 'description' => 'Documentación que debe entregar la persona aspirante.', 'example' => 'Currículum Vitae documentado en PDF'],
            ['variable' => 'fecha_resultados', 'description' => 'Aviso sobre la publicación de resultados.', 'example' => 'Se notificará por medios oficiales'],
            ['variable' => 'nombre_director', 'description' => 'Nombre de quien dirige el Instituto, si se capturó.', 'example' => 'Nombre del director'],
            ['variable' => 'observaciones_area', 'description' => 'Observaciones adicionales del área.', 'example' => 'Observaciones del área académica'],
            ['variable' => 'documento_cv', 'description' => 'Requisito de currículum según el tipo de convocatoria.', 'example' => 'Currículum Vitae documentado en PDF'],
            ['variable' => 'documento_titulos', 'description' => 'Requisito de títulos o grados académicos.', 'example' => 'Título(s) profesional(es) y/o grado(s) académico(s) en PDF'],
            ['variable' => 'documento_identificacion', 'description' => 'Requisito de identificación oficial.', 'example' => 'Identificación oficial vigente en PDF'],
            ['variable' => 'documentos_adicionales', 'description' => 'Documentos adicionales solicitados.', 'example' => 'Constancias de experiencia docente y profesional'],
        ];
    }

    public function store(Request $request, OneDriveStoragePaths $storagePaths): RedirectResponse
    {
        $data = $request->validate([
            'tipo_concurso' => ['required', Rule::in(ConvocatoriaPlantilla::TYPES)],
            'documento' => ['required', 'file', 'mimes:docx', 'extensions:docx', 'max:20480'],
        ]);

        $file = $data['documento'];
        $originalName = mb_substr($file->getClientOriginalName(), 0, 255);
        $path = $storagePaths->convocatoriaTemplate(
            $data['tipo_concurso'],
            (string) Str::uuid(),
        );
        $path = $file->storeAs(
            dirname($path),
            basename($path),
            OneDriveDocumentStorage::SYNC_DISK,
        );

        if ($path === false) {
            throw new RuntimeException('No fue posible guardar el archivo DOCX de la plantilla.');
        }

        try {
            $plantilla = DB::transaction(function () use ($data, $originalName, $path, $request): ConvocatoriaPlantilla {
                ConvocatoriaPlantilla::query()
                    ->where('tipo_concurso', $data['tipo_concurso'])
                    ->lockForUpdate()
                    ->get(['id']);

                ConvocatoriaPlantilla::query()
                    ->where('tipo_concurso', $data['tipo_concurso'])
                    ->where('es_actual', true)
                    ->update(['es_actual' => false]);

                $plantilla = ConvocatoriaPlantilla::query()->create([
                    'tipo_concurso' => $data['tipo_concurso'],
                    'origen' => ConvocatoriaPlantilla::ORIGIN_UPLOAD,
                    'archivo_nombre' => $originalName,
                    'archivo_path' => $path,
                    'storage_disk' => OneDriveDocumentStorage::SYNC_DISK,
                    'es_actual' => true,
                    'publicado_por' => $request->user()->id,
                ]);

                AuditLog::record('convocatoria_plantilla.published', $request->user(), null, [
                    'plantilla_id' => $plantilla->id,
                    'tipo_concurso' => $plantilla->tipo_concurso,
                    'archivo_nombre' => $plantilla->archivo_nombre,
                ]);

                return $plantilla;
            });
        } catch (Throwable $exception) {
            if (! Storage::disk(OneDriveDocumentStorage::SYNC_DISK)->delete($path)) {
                Log::error('No se pudo eliminar un DOCX de plantilla tras fallar su publicación.', [
                    'path' => $path,
                ]);
            }

            throw $exception;
        }

        return redirect()->route('admin.convocatoria-plantillas.index')
            ->with('status', "La plantilla {$plantilla->tipo_concurso} se publicó y quedó disponible en el historial.");
    }

    public function destroy(Request $request, ConvocatoriaPlantilla $plantilla): RedirectResponse
    {
        abort_unless($plantilla->isUploadedDocx(), 404);

        $wasCurrent = false;

        DB::transaction(function () use ($request, $plantilla, &$wasCurrent): void {
            ConvocatoriaPlantilla::query()
                ->where('tipo_concurso', $plantilla->tipo_concurso)
                ->lockForUpdate()
                ->get(['id']);
            $plantilla = ConvocatoriaPlantilla::query()->lockForUpdate()->findOrFail($plantilla->id);
            abort_unless($plantilla->isUploadedDocx(), 404);
            $disk = Storage::disk($plantilla->storage_disk ?: 'local');

            if (
                $plantilla->archivo_path !== null
                && $disk->exists($plantilla->archivo_path)
                && ! $disk->delete($plantilla->archivo_path)
            ) {
                throw new RuntimeException('No fue posible eliminar el archivo privado de la plantilla.');
            }

            $wasCurrent = $plantilla->es_actual;
            $templateType = $plantilla->tipo_concurso;

            AuditLog::record('convocatoria_plantilla.deleted', $request->user(), null, [
                'plantilla_id' => $plantilla->id,
                'tipo_concurso' => $templateType,
                'archivo_nombre' => $plantilla->archivo_nombre,
                'plantilla_activa_eliminada' => $wasCurrent,
            ]);

            $plantilla->delete();

            if ($wasCurrent) {
                $previousTemplate = ConvocatoriaPlantilla::query()
                    ->where('tipo_concurso', $templateType)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();

                if ($previousTemplate !== null) {
                    $previousTemplate->forceFill(['es_actual' => true])->save();
                }
            }
        });

        return redirect()
            ->route('admin.convocatoria-plantillas.index')
            ->with(
                'status',
                $wasCurrent
                    ? 'Se eliminó la plantilla y se activó la versión anterior disponible.'
                    : 'Se eliminó la versión histórica de la plantilla.',
            );
    }

    public function downloadDocx(ConvocatoriaPlantilla $plantilla): StreamedResponse
    {
        abort_unless($plantilla->isUploadedDocx(), 404);
        $disk = Storage::disk($plantilla->storage_disk ?: 'local');
        abort_unless(
            $plantilla->archivo_path !== null
                && $disk->exists($plantilla->archivo_path),
            404,
        );

        return $disk->download(
            $plantilla->archivo_path,
            'plantilla-'.Str::slug($plantilla->tipo_concurso).'-'.$plantilla->created_at->format('Y-m').'.docx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        );
    }

    public function openInWord(ConvocatoriaPlantilla $plantilla): RedirectResponse|BinaryFileResponse
    {
        abort_unless($plantilla->isUploadedDocx(), 404);
        $disk = Storage::disk($plantilla->storage_disk ?: 'local');
        abort_unless(
            $plantilla->archivo_path !== null
                && $disk->exists($plantilla->archivo_path),
            404,
        );

        $webBaseUrl = config('services.onedrive.web_base_url');
        if (is_string($webBaseUrl) && trim($webBaseUrl) !== '') {
            $segments = array_map(
                'rawurlencode',
                array_values(array_filter(
                    explode('/', str_replace('\\', '/', trim($plantilla->archivo_path, '/'))),
                    static fn (string $segment): bool => $segment !== '',
                )),
            );

            return redirect()->away(rtrim(trim($webBaseUrl), '/').'/'.implode('/', $segments));
        }

        $absoluteFileUrl = route('admin.convocatoria-plantillas.docx', $plantilla);
        $desktopProtocol = 'ms-word:ofe|u|'.$absoluteFileUrl;

        if (str_starts_with(config('app.url', ''), 'http://localhost') === false) {
            return redirect()->away($desktopProtocol);
        }

        return response()->file($disk->path($plantilla->archivo_path), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'inline; filename="'.Str::ascii($plantilla->archivo_nombre).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ])->setPrivate();
    }

    public function downloadGuide(): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists(self::GUIDE_PATH), 404);

        return $disk->download(self::GUIDE_PATH, 'guia-publicacion-plantillas.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadPdf(
        ConvocatoriaPlantilla $plantilla,
        LibreOfficeDocxPdfConverter $pdfConverter,
    ): BinaryFileResponse {
        abort_unless($plantilla->isUploadedDocx(), 404);

        return $this->downloadUploadedPdf($plantilla, $pdfConverter);
    }

    private function downloadUploadedPdf(
        ConvocatoriaPlantilla $plantilla,
        LibreOfficeDocxPdfConverter $pdfConverter,
    ): BinaryFileResponse {
        $disk = Storage::disk($plantilla->storage_disk ?: 'local');
        abort_unless(
            $plantilla->archivo_path !== null
                && $disk->exists($plantilla->archivo_path),
            404,
        );

        $temporaryPath = $pdfConverter->convert($disk->get($plantilla->archivo_path));

        return response()->download(
            $temporaryPath,
            'plantilla-'.Str::slug($plantilla->tipo_concurso).'-'.$plantilla->created_at->format('Y-m').'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        )->deleteFileAfterSend(true);
    }
}
