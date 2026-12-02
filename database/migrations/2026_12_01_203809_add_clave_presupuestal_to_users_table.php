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
        Schema::table('users', function (Blueprint $table) {
            $table->string('clave_presupuestal', 100)->nullable();
            $table->index(
                ['role', 'tipo_usuario', 'clave_presupuestal'],
                'users_role_tipo_usuario_clave_presupuestal_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_tipo_usuario_clave_presupuestal_index');
            $table->dropColumn('clave_presupuestal');
        });
    }
};
