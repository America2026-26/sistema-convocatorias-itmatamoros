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
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->string('resultado_final', 32)->nullable();
            $table->string('documento_resultado_path', 500)->nullable();
            $table->string('documento_resultado_storage_disk', 32)->nullable();
            $table->foreignId('resultado_revisado_por')->nullable()
                ->constrained('users')
                ->noActionOnDelete();
            $table->timestamp('resultado_revisado_en')->nullable();
            $table->index(['convocatoria_id', 'estatus', 'resultado_final'], 'postulaciones_final_filter_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->dropIndex('postulaciones_final_filter_index');
            $table->dropConstrainedForeignId('resultado_revisado_por');
            $table->dropColumn([
                'resultado_final',
                'documento_resultado_path',
                'documento_resultado_storage_disk',
                'resultado_revisado_en',
            ]);
        });
    }
};
