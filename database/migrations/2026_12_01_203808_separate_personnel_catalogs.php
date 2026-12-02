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
        Schema::table('catalogo_plazas', function (Blueprint $table) {
            $table->dropUnique('catalogo_plazas_clave_presupuestal_unique');
            $table->string('tipo_personal', 32)->default('Docente');
            $table->string('grupo_puesto', 150)->nullable();
            $table->text('escolaridad_minima')->nullable();
            $table->text('competencias')->nullable();
            $table->text('requisitos_ingreso')->nullable();
            $table->unique(['tipo_personal', 'clave_presupuestal']);
        });

        Schema::table('catalogo_salarios', function (Blueprint $table) {
            $table->dropUnique('catalogo_salarios_clave_presupuestal_unique');
            $table->string('tipo_personal', 32)->default('Docente');
            $table->unique(['tipo_personal', 'clave_presupuestal']);
        });

        DB::table('catalogo_excel_tipos')->insert([
            [
                'tipo' => 'plazas_no_docentes',
                'nombre' => 'Información de plazas no docentes',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tipo' => 'salarios_no_docentes',
                'nombre' => 'Información salarial no docente',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('catalogo_excel_tipos')
            ->whereIn('tipo', ['plazas_no_docentes', 'salarios_no_docentes'])
            ->delete();

        Schema::table('catalogo_plazas', function (Blueprint $table) {
            $table->dropUnique('catalogo_plazas_tipo_personal_clave_presupuestal_unique');
            $table->dropColumn([
                'tipo_personal',
                'grupo_puesto',
                'escolaridad_minima',
                'competencias',
                'requisitos_ingreso',
            ]);
            $table->unique('clave_presupuestal');
        });

        Schema::table('catalogo_salarios', function (Blueprint $table) {
            $table->dropUnique('catalogo_salarios_tipo_personal_clave_presupuestal_unique');
            $table->dropColumn('tipo_personal');
            $table->unique('clave_presupuestal');
        });
    }
};
