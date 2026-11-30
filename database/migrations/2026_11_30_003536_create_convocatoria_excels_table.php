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
        Schema::create('convocatoria_excels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('convocatoria_id')->constrained()->cascadeOnDelete();
            $table->foreignId('publicado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 32);
            $table->string('nombre_archivo', 255);
            $table->string('ruta_archivo', 500);
            $table->boolean('es_actual')->default(true);
            $table->timestamps();

            $table->index(['convocatoria_id', 'tipo', 'es_actual']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('convocatoria_excels');
    }
};
