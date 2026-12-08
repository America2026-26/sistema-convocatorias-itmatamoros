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
        Schema::table('catalogo_plazas', function (Blueprint $table): void {
            $table->text('generales')->nullable();
            $table->text('alternativa')->nullable();
            $table->string('tipo_alternativa', 1)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalogo_plazas', function (Blueprint $table): void {
            $table->dropColumn(['generales', 'alternativa', 'tipo_alternativa']);
        });
    }
};
