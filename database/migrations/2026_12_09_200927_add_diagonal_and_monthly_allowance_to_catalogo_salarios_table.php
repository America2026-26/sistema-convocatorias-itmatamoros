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
        Schema::table('catalogo_salarios', function (Blueprint $table) {
            $table->string('diagonal', 100)->nullable();
            $table->decimal('despensa_mensual', 12, 2)->nullable();
        });

        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement(
                'CREATE UNIQUE INDEX [catalogo_salarios_tipo_personal_diagonal_unique] ON [catalogo_salarios] ([tipo_personal], [diagonal]) WHERE [diagonal] IS NOT NULL',
            );
        } else {
            Schema::table('catalogo_salarios', function (Blueprint $table) {
                $table->unique(
                    ['tipo_personal', 'diagonal'],
                    'catalogo_salarios_tipo_personal_diagonal_unique',
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalogo_salarios', function (Blueprint $table) {
            $table->dropUnique('catalogo_salarios_tipo_personal_diagonal_unique');
        });

        Schema::table('catalogo_salarios', function (Blueprint $table) {
            $table->dropColumn(['diagonal', 'despensa_mensual']);
        });
    }
};
