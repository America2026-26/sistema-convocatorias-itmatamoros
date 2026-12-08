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
        Schema::table('catalogo_plazas', function (Blueprint $table) {
            $table->string('nombre', 200)->nullable();
            $table->string('rfc', 13)->nullable();
            $table->string('curp', 18)->nullable();
            $table->string('diagonal', 100)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('diagonal', 100)->nullable();
        });

        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('CREATE UNIQUE INDEX [catalogo_plazas_tipo_personal_diagonal_unique] ON [catalogo_plazas] ([tipo_personal], [diagonal]) WHERE [diagonal] IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX [users_diagonal_unique] ON [users] ([diagonal]) WHERE [diagonal] IS NOT NULL');
        } else {
            Schema::table('catalogo_plazas', function (Blueprint $table) {
                $table->unique(
                    ['tipo_personal', 'diagonal'],
                    'catalogo_plazas_tipo_personal_diagonal_unique',
                );
            });

            Schema::table('users', function (Blueprint $table) {
                $table->unique('diagonal', 'users_diagonal_unique');
            });
        }

        DB::table('catalogo_excel_tipos')
            ->where('tipo', 'plazas')
            ->update([
                'nombre' => 'Información Personal Docente',
                'updated_at' => now(),
            ]);

        DB::table('catalogo_excel_tipos')
            ->where('tipo', 'plazas_no_docentes')
            ->update([
                'nombre' => 'Información Personal No Docente',
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('catalogo_excel_tipos')
            ->where('tipo', 'plazas')
            ->update([
                'nombre' => 'Información de plazas',
                'updated_at' => now(),
            ]);

        DB::table('catalogo_excel_tipos')
            ->where('tipo', 'plazas_no_docentes')
            ->update([
                'nombre' => 'Información de plazas no docentes',
                'updated_at' => now(),
            ]);

        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('DROP INDEX [catalogo_plazas_tipo_personal_diagonal_unique] ON [catalogo_plazas]');
            DB::statement('DROP INDEX [users_diagonal_unique] ON [users]');
        } else {
            Schema::table('catalogo_plazas', function (Blueprint $table) {
                $table->dropUnique('catalogo_plazas_tipo_personal_diagonal_unique');
            });

            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_diagonal_unique');
            });
        }

        Schema::table('catalogo_plazas', function (Blueprint $table) {
            $table->dropColumn(['nombre', 'rfc', 'curp', 'diagonal']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('diagonal');
        });
    }
};
