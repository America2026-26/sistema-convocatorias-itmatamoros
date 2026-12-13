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
        Schema::table('calendario_eventos', function (Blueprint $table) {
            $table->boolean('es_no_laborable')->default(false)->after('fecha');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('calendario_eventos', function (Blueprint $table) {
            $table->dropColumn('es_no_laborable');
        });
    }
};
