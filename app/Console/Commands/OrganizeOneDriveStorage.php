<?php

namespace App\Console\Commands;

use App\Models\CatalogoExcel;
use App\Models\Convocatoria;
use App\Models\ConvocatoriaPlantilla;
use App\Models\PostulacionDocumento;
use App\Services\OneDriveDocumentStorage;
use App\Services\OneDriveStoragePaths;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('storage:organize-onedrive {--execute : Copiar y actualizar referencias; sin esta opción solo realiza una simulación}')]
#[Description('Reorganiza archivos existentes dentro de OneDrive mediante rutas jerárquicas verificadas')]
class OrganizeOneDriveStorage extends Command
{
    public function handle(
        OneDriveDocumentStorage $documentStorage,
        OneDriveStoragePaths $paths,
    ): int {
        $execute = (bool) $this->option('execute');
        $copied = 0;
        $skipped = 0;
        $failures = 0;

        $this->info($execute
            ? 'Ejecutando reorganización jerárquica de OneDrive.'
            : 'Modo simulación. Usa --execute para aplicar la reorganización.');

        $postulacionDocuments = PostulacionDocumento::query()
            ->with('postulacion.convocatoria')
            ->orderBy('id')
            ->cursor();

        foreach ($postulacionDocuments as $documento) {
            $postulacion = $documento->postulacion;

            if (! $postulacion) {
                $failures++;
                $this->warn("Documento de postulación #{$documento->id}: no tiene postulación asociada.");

                continue;
            }

            $destination = $paths->postulacionDocument(
                $postulacion,
                1,
                $documento->clave,
            );

            if ($documento->storage_disk === 'onedrive_sync' && $documento->path === $destination) {
                $skipped++;

                continue;
            }

            if (! $execute) {
                $this->line("COPIAR documento #{$documento->id}: {$documento->path} -> {$destination}");
                $copied++;

                continue;
            }

            try {
                $documentStorage->copyToSync($documento->storage_disk, $documento->path, $destination);
                $documento->update([
                    'path' => $destination,
                    'storage_disk' => 'onedrive_sync',
                ]);
                $copied++;
            } catch (\Throwable $exception) {
                $failures++;
                $this->error("Documento #{$documento->id}: {$exception->getMessage()}");
            }
        }

        $callouts = [
            [Convocatoria::query()->with('postulaciones')->cursor(), 'convocatorias'],
            [CatalogoExcel::query()->orderBy('id')->cursor(), 'catalogos'],
            [ConvocatoriaPlantilla::query()->whereNotNull('archivo_path')->orderBy('id')->cursor(), 'plantillas'],
        ];

        foreach ($callouts as [$records, $kind]) {
            foreach ($records as $record) {
                $sourceDisk = match ($kind) {
                    'convocatorias' => 'onedrive_sync',
                    'catalogos', 'plantillas' => $record->storage_disk ?? 'local',
                };
                $sourcePath = match ($kind) {
                    'convocatorias' => 'convocatorias/'.$record->id.'/convocatoria.pdf',
                    'catalogos' => $record->ruta_archivo,
                    'plantillas' => $record->archivo_path,
                };
                $destination = match ($kind) {
                    'convocatorias' => $paths->convocatoriaPdf($record),
                    'catalogos' => $paths->catalogoExcel(
                        $record->tipo,
                        (string) $record->id,
                        pathinfo($record->nombre_archivo, PATHINFO_EXTENSION),
                    ),
                    'plantillas' => $paths->convocatoriaTemplate(
                        $record->tipo_concurso,
                        (string) $record->id,
                        'docx',
                    ),
                };

                if ($sourcePath === null || $sourcePath === '') {
                    continue;
                }

                if (! $execute) {
                    $this->line("REVISAR {$kind} #{$record->id}: {$sourcePath} -> {$destination}");
                    $copied++;

                    continue;
                }

                try {
                    $documentStorage->copyToSync($sourceDisk, $sourcePath, $destination);

                    if ($kind === 'catalogos') {
                        $record->update([
                            'ruta_archivo' => $destination,
                            'storage_disk' => 'onedrive_sync',
                        ]);
                    } elseif ($kind === 'plantillas') {
                        $record->update([
                            'archivo_path' => $destination,
                            'storage_disk' => 'onedrive_sync',
                        ]);
                    }

                    $copied++;
                } catch (\Throwable $exception) {
                    $failures++;
                    $this->error("{$kind} #{$record->id}: {$exception->getMessage()}");
                }
            }
        }

        $this->newLine();
        $this->info("Acciones propuestas/aplicadas: {$copied}. Ya organizados/sin cambios: {$skipped}. Fallos: {$failures}.");

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
