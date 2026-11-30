<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('convocatoria_plantillas', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_concurso', 20);
            $table->string('origen', 20);
            $table->string('archivo_nombre', 255);
            $table->text('archivo_path')->nullable();
            $table->boolean('es_actual')->default(false);
            $table->foreignId('publicado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tipo_concurso', 'es_actual']);
            $table->index(['created_at', 'id']);
        });

        $now = now();

        DB::table('convocatoria_plantillas')->insert([
            [
                'tipo_concurso' => 'Abierta',
                'origen' => 'sistema',
                'archivo_nombre' => 'Plantilla actual del sistema',
                'archivo_path' => null,
                'es_actual' => true,
                'publicado_por' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'tipo_concurso' => 'Cerrada',
                'origen' => 'sistema',
                'archivo_nombre' => 'Plantilla actual del sistema',
                'archivo_path' => null,
                'es_actual' => true,
                'publicado_por' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('convocatoria_plantillas');
    }
};
