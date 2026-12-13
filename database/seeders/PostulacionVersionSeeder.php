<?php

namespace Database\Seeders;

use App\Models\Postulacion;
use App\Models\PostulacionVersion;
use Illuminate\Database\Seeder;

class PostulacionVersionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Postulacion::query()
            ->with('documentos')
            ->chunkById(100, function ($postulaciones): void {
                foreach ($postulaciones as $postulacion) {
                    if ($postulacion->versiones()->exists()) {
                        continue;
                    }

                    PostulacionVersion::query()->create([
                        'postulacion_id' => $postulacion->id,
                        'numero_version' => 1,
                        'informacion' => $postulacion->informacion,
                        'documentos' => $postulacion->documentos
                            ->map(fn ($documento): array => [
                                'clave' => $documento->clave,
                                'nombre' => $documento->nombre,
                                'path' => $documento->path,
                                'storage_disk' => $documento->storage_disk,
                            ])
                            ->all(),
                        'enviado_por' => $postulacion->user_id,
                        'enviado_en' => $postulacion->created_at ?? now(),
                    ]);
                }
            });
    }
}
