<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('postulacion_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('postulacion_id')
                ->constrained('postulaciones')
                ->cascadeOnDelete();
            $table->unsignedInteger('numero_version');
            $table->json('informacion')->nullable();
            $table->json('documentos');
            $table->foreignId('enviado_por')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->dateTime('enviado_en')->nullable();
            $table->timestamps();

            $table->unique(
                ['postulacion_id', 'numero_version'],
                'postulacion_versiones_postulacion_numero_unique',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('postulacion_versiones');
    }
};
