<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inconformidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('postulacion_id')->unique()->constrained('postulaciones')->cascadeOnDelete();
            $table->text('motivo');
            $table->string('documento_path', 500);
            $table->string('documento_storage_disk', 32);
            $table->string('estatus', 32)->default('pendiente');
            $table->string('resultado_original', 32);
            $table->string('documento_resultado_original_path', 500)->nullable();
            $table->string('documento_resultado_original_storage_disk', 32)->nullable();
            $table->foreignId('resultado_original_revisado_por')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamp('resultado_original_revisado_en')->nullable();
            $table->text('comentarios_resolucion')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamp('revisado_en')->nullable();
            $table->string('documento_resolucion_path', 500)->nullable();
            $table->string('documento_resolucion_storage_disk', 32)->nullable();
            $table->timestamps();

            $table->index(['estatus', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inconformidades');
    }
};
