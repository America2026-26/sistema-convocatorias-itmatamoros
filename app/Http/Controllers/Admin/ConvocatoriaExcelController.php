<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Convocatoria;
use App\Models\ConvocatoriaExcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ConvocatoriaExcelController extends Controller
{
    private const MAX_FILE_SIZE_KB = 20480;

    public function index(Convocatoria $convocatoria): View
    {
        $currentFiles = $convocatoria->excelFiles()
            ->where('es_actual', true)
            ->with('publicador')
            ->get()
            ->keyBy('tipo');

        $history = $convocatoria->excelFiles()
            ->with('publicador')
            ->latest()
            ->paginate(20);

        return view('admin.convocatorias.excels', [
            'convocatoria' => $convocatoria,
            'currentFiles' => $currentFiles,
            'history' => $history,
            'types' => ConvocatoriaExcel::TYPES,
        ]);
    }

    public function store(Request $request, Convocatoria $convocatoria): RedirectResponse
    {
        $data = $request->validate([
            'archivo_salarios' => [
                'nullable',
                'file',
                'mimes:xls,xlsx',
                'extensions:xls,xlsx',
                'max:'.self::MAX_FILE_SIZE_KB,
            ],
            'archivo_plazas' => [
                'nullable',
                'file',
                'mimes:xls,xlsx',
                'extensions:xls,xlsx',
                'max:'.self::MAX_FILE_SIZE_KB,
            ],
        ], [
            'archivo_salarios.mimes' => 'El archivo salarial debe ser un Excel .xls o .xlsx válido.',
            'archivo_salarios.extensions' => 'El archivo salarial debe tener extensión .xls o .xlsx.',
            'archivo_salarios.max' => 'El archivo salarial no puede superar los 20 MB.',
            'archivo_plazas.mimes' => 'El archivo de plazas debe ser un Excel .xls o .xlsx válido.',
            'archivo_plazas.extensions' => 'El archivo de plazas debe tener extensión .xls o .xlsx.',
            'archivo_plazas.max' => 'El archivo de plazas no puede superar los 20 MB.',
        ]);

        $uploads = array_filter([
            ConvocatoriaExcel::TYPE_SALARIES => $data['archivo_salarios'] ?? null,
            ConvocatoriaExcel::TYPE_POSITIONS => $data['archivo_plazas'] ?? null,
        ]);

        if ($uploads === []) {
            throw ValidationException::withMessages([
                'archivos' => 'Selecciona al menos un archivo Excel para publicar.',
            ]);
        }

        $storedFiles = [];

        try {
            foreach ($uploads as $type => $file) {
                $extension = strtolower($file->getClientOriginalExtension());
                $path = $file->storeAs(
                    'convocatoria-excels/'.$convocatoria->id.'/'.$type,
                    Str::uuid().'.'.$extension,
                    'local',
                );

                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('No fue posible guardar uno de los archivos Excel.');
                }

                $storedFiles[$type] = [
                    'path' => $path,
                    'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                ];
            }

            DB::transaction(function () use ($storedFiles, $convocatoria, $request): void {
                Convocatoria::query()->lockForUpdate()->findOrFail($convocatoria->id);

                foreach ($storedFiles as $type => $file) {
                    ConvocatoriaExcel::query()
                        ->where('convocatoria_id', $convocatoria->id)
                        ->where('tipo', $type)
                        ->where('es_actual', true)
                        ->update(['es_actual' => false]);

                    ConvocatoriaExcel::create([
                        'convocatoria_id' => $convocatoria->id,
                        'publicado_por' => $request->user()->id,
                        'tipo' => $type,
                        'nombre_archivo' => $file['name'],
                        'ruta_archivo' => $file['path'],
                        'es_actual' => true,
                    ]);

                    AuditLog::record('convocatoria.excel_uploaded', $request->user(), null, [
                        'convocatoria_id' => $convocatoria->id,
                        'tipo' => $type,
                        'nombre_archivo' => $file['name'],
                    ]);
                }
            });
        } catch (Throwable $exception) {
            foreach ($storedFiles as $file) {
                if (! Storage::disk('local')->delete($file['path'])) {
                    Log::error('No se pudo limpiar un archivo Excel tras fallar su publicación.', [
                        'path' => $file['path'],
                        'exception' => $exception->getMessage(),
                    ]);
                }
            }

            throw $exception;
        }

        return redirect()
            ->route('admin.convocatorias.excels.index', $convocatoria)
            ->with('status', 'Los archivos Excel fueron publicados.');
    }

    public function download(Convocatoria $convocatoria, ConvocatoriaExcel $archivo): StreamedResponse
    {
        abort_unless((int) $archivo->convocatoria_id === (int) $convocatoria->id, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($archivo->ruta_archivo), 404);

        $extension = strtolower(pathinfo($archivo->nombre_archivo, PATHINFO_EXTENSION));
        $downloadName = sprintf(
            'convocatoria-%s-%s-%s.%s',
            $convocatoria->id,
            $archivo->tipo,
            $archivo->created_at->format('Y-m'),
            $extension,
        );
        $contentType = $extension === 'xls'
            ? 'application/vnd.ms-excel'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return $disk->download($archivo->ruta_archivo, $downloadName, [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
