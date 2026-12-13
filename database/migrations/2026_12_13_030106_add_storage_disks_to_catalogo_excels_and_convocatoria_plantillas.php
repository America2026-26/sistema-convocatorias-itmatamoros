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
        Schema::table('catalogo_excels', function (Blueprint $table) {
            $table->string('storage_disk', 64)->default('local');
        });

        Schema::table('convocatoria_plantillas', function (Blueprint $table) {
            $table->string('storage_disk', 64)->default('local');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalogo_excels', function (Blueprint $table) {
            $table->dropColumn('storage_disk');
        });

        Schema::table('convocatoria_plantillas', function (Blueprint $table) {
            $table->dropColumn('storage_disk');
        });
    }
};
