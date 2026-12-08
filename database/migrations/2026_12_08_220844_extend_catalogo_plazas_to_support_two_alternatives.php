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
        Schema::table('catalogo_plazas', function (Blueprint $table): void {
            $table->text('alternativa_i')->nullable();
            $table->text('alternativa_ii')->nullable();
            $table->string('tipo_alternativa', 3)->nullable()->change();
        });

        DB::table('catalogo_plazas')
            ->where('tipo_alternativa', '1')
            ->whereNotNull('alternativa')
            ->update(['alternativa_i' => DB::raw('alternativa')]);

        DB::table('catalogo_plazas')
            ->where('tipo_alternativa', '2')
            ->whereNotNull('alternativa')
            ->update(['alternativa_ii' => DB::raw('alternativa')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('catalogo_plazas')->where('tipo_alternativa', '1,2')->exists()) {
            throw new RuntimeException(
                'No se pueden revertir alternativas dobles sin perder información del catálogo.',
            );
        }

        DB::table('catalogo_plazas')
            ->where('tipo_alternativa', '1')
            ->update(['alternativa' => DB::raw('alternativa_i')]);

        DB::table('catalogo_plazas')
            ->where('tipo_alternativa', '2')
            ->update(['alternativa' => DB::raw('alternativa_ii')]);

        Schema::table('catalogo_plazas', function (Blueprint $table): void {
            $table->dropColumn(['alternativa_i', 'alternativa_ii']);
            $table->string('tipo_alternativa', 1)->nullable()->change();
        });
    }
};
