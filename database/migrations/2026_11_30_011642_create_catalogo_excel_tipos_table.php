<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('catalogo_excel_tipos', function (Blueprint $table) {
            $table->string('tipo', 32)->primary();
            $table->string('nombre', 100);
            $table->timestamps();
        });

        DB::table('catalogo_excel_tipos')->insert([
            [
                'tipo' => 'plazas',
                'nombre' => 'Información de plazas',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tipo' => 'salarios',
                'nombre' => 'Información salarial',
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
        Schema::dropIfExists('catalogo_excel_tipos');
    }
};
