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
        $duplicateDiagonal = DB::table('catalogo_plazas')
            ->select('diagonal')
            ->whereNotNull('diagonal')
            ->groupBy('diagonal')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateDiagonal !== null) {
            throw new RuntimeException(
                'No se puede aplicar la migración: hay diagonales repetidas entre los catálogos de personal.',
            );
        }

        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('DROP INDEX [catalogo_plazas_tipo_personal_clave_presupuestal_unique] ON [catalogo_plazas]');
            DB::statement('DROP INDEX [catalogo_plazas_tipo_personal_diagonal_unique] ON [catalogo_plazas]');
            DB::statement('CREATE INDEX [catalogo_plazas_tipo_personal_clave_presupuestal_index] ON [catalogo_plazas] ([tipo_personal], [clave_presupuestal])');
            DB::statement('CREATE UNIQUE INDEX [catalogo_plazas_diagonal_unique] ON [catalogo_plazas] ([diagonal]) WHERE [diagonal] IS NOT NULL');
        } else {
            Schema::table('catalogo_plazas', function (Blueprint $table) {
                $table->dropUnique('catalogo_plazas_tipo_personal_clave_presupuestal_unique');
                $table->dropUnique('catalogo_plazas_tipo_personal_diagonal_unique');
                $table->index(
                    ['tipo_personal', 'clave_presupuestal'],
                    'catalogo_plazas_tipo_personal_clave_presupuestal_index',
                );
                $table->unique('diagonal', 'catalogo_plazas_diagonal_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $duplicateBudgetKey = DB::table('catalogo_plazas')
            ->select('tipo_personal', 'clave_presupuestal')
            ->groupBy('tipo_personal', 'clave_presupuestal')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateBudgetKey !== null) {
            throw new RuntimeException(
                'No se puede revertir la migración: hay claves presupuestales repetidas en un catálogo de personal.',
            );
        }

        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('DROP INDEX [catalogo_plazas_tipo_personal_clave_presupuestal_index] ON [catalogo_plazas]');
            DB::statement('DROP INDEX [catalogo_plazas_diagonal_unique] ON [catalogo_plazas]');
            DB::statement('CREATE UNIQUE INDEX [catalogo_plazas_tipo_personal_clave_presupuestal_unique] ON [catalogo_plazas] ([tipo_personal], [clave_presupuestal])');
            DB::statement('CREATE UNIQUE INDEX [catalogo_plazas_tipo_personal_diagonal_unique] ON [catalogo_plazas] ([tipo_personal], [diagonal]) WHERE [diagonal] IS NOT NULL');
        } else {
            Schema::table('catalogo_plazas', function (Blueprint $table) {
                $table->dropIndex('catalogo_plazas_tipo_personal_clave_presupuestal_index');
                $table->dropUnique('catalogo_plazas_diagonal_unique');
                $table->unique(
                    ['tipo_personal', 'clave_presupuestal'],
                    'catalogo_plazas_tipo_personal_clave_presupuestal_unique',
                );
                $table->unique(
                    ['tipo_personal', 'diagonal'],
                    'catalogo_plazas_tipo_personal_diagonal_unique',
                );
            });
        }
    }
};
