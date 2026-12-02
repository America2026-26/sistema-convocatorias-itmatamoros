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
        Schema::create('catalogo_plazas', function (Blueprint $table) {
            $table->id();
            $table->string('clave_presupuestal', 100)->unique();
            $table->string('categoria', 150)->nullable();
            $table->string('descripcion_plaza', 500)->nullable();
            $table->string('horas_plaza', 50)->nullable();
            $table->string('dias_trabajo', 150)->nullable();
            $table->string('horario_labores', 150)->nullable();
            $table->string('area_conocimiento', 255)->nullable();
            $table->string('disciplina_area_conocimiento', 255)->nullable();
            $table->json('asignaturas')->nullable();
            $table->string('adscripcion', 255)->nullable();
            $table->string('departamento_adscripcion', 255)->nullable();
            $table->text('perfil_academico_requerido')->nullable();
            $table->text('requisitos_reglamentarios')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalogo_plazas');
    }
};
