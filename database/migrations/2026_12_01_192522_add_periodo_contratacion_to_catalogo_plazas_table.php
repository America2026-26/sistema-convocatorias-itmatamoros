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
            $table->string('periodo_contratacion')->nullable()->after('requisitos_reglamentarios');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalogo_plazas', function (Blueprint $table) {
            $table->dropColumn('periodo_contratacion');
        });
    }
};
