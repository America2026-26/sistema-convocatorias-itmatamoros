<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('convocatorias', function (Blueprint $table) {
            $table->string('numero_convocatoria', 255)->nullable();
        });

        $numbers = [];

        DB::table('convocatorias')
            ->select(['id', 'tipo_concurso', 'detalles_especificos'])
            ->orderBy('id')
            ->chunkById(100, function ($convocatorias) use (&$numbers): void {
                foreach ($convocatorias as $convocatoria) {
                    $detailsJson = (string) ($convocatoria->detalles_especificos ?? '{}');
                    $details = json_decode(
                        $detailsJson === '' ? '{}' : $detailsJson,
                        true,
                        512,
                        JSON_THROW_ON_ERROR,
                    );
                    $rawNumber = is_array($details)
                        ? ($details['numero_convocatoria'] ?? null)
                        : null;

                    if (! is_scalar($rawNumber) || trim((string) $rawNumber) === '') {
                        continue;
                    }

                    $number = mb_strtoupper(trim((string) $rawNumber));
                    if (mb_strlen($number) > 255) {
                        throw new RuntimeException(
                            "El número de convocatoria del registro {$convocatoria->id} excede 255 caracteres.",
                        );
                    }

                    $uniqueKey = mb_strtoupper($convocatoria->tipo_concurso).'|'.$number;
                    if (isset($numbers[$uniqueKey])) {
                        throw new RuntimeException(
                            "Los registros {$numbers[$uniqueKey]} y {$convocatoria->id} repiten un número de convocatoria del mismo tipo.",
                        );
                    }

                    $numbers[$uniqueKey] = $convocatoria->id;

                    DB::table('convocatorias')
                        ->where('id', $convocatoria->id)
                        ->update(['numero_convocatoria' => $number]);
                }
            });

        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement(
                'CREATE UNIQUE INDEX [convocatorias_tipo_concurso_numero_unique] ON [convocatorias] ([tipo_concurso], [numero_convocatoria]) WHERE [numero_convocatoria] IS NOT NULL',
            );

            return;
        }

        Schema::table('convocatorias', function (Blueprint $table) {
            $table->unique(
                ['tipo_concurso', 'numero_convocatoria'],
                'convocatorias_tipo_concurso_numero_unique',
            );
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('DROP INDEX [convocatorias_tipo_concurso_numero_unique] ON [convocatorias]');
        } else {
            Schema::table('convocatorias', function (Blueprint $table) {
                $table->dropUnique('convocatorias_tipo_concurso_numero_unique');
            });
        }

        Schema::table('convocatorias', function (Blueprint $table) {
            $table->dropColumn('numero_convocatoria');
        });
    }
};
