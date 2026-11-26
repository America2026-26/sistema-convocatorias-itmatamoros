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
            $table->string('documento_resultado_definitivo_path', 1000)->nullable();
            $table->string('documento_resultado_definitivo_storage_disk', 32)->nullable();
            $table->foreignId('resultado_definitivo_revisado_por')->nullable()
                ->constrained('users')
                ->noActionOnDelete();
            $table->timestamp('resultado_definitivo_en')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resultado_definitivo_revisado_por');
            $table->dropColumn([
                'documento_resultado_definitivo_path',
                'documento_resultado_definitivo_storage_disk',
                'resultado_definitivo_en',
            ]);
        });
    }
};
