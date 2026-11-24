<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('convocatorias', function (Blueprint $table) {
            $table->dateTime('fecha_publicacion')->nullable()->after('estatus');
        });

        DB::table('convocatorias')
            ->whereNull('fecha_publicacion')
            ->update(['fecha_publicacion' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('convocatorias', function (Blueprint $table) {
            $table->dropColumn('fecha_publicacion');
        });
    }
};
