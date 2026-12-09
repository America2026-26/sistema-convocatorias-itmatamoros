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
        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('DROP INDEX [catalogo_salarios_tipo_personal_clave_presupuestal_unique] ON [catalogo_salarios]');
            DB::statement('CREATE INDEX [catalogo_salarios_tipo_personal_clave_presupuestal_index] ON [catalogo_salarios] ([tipo_personal], [clave_presupuestal])');
        } else {
            Schema::table('catalogo_salarios', function (Blueprint $table) {
                $table->dropUnique('catalogo_salarios_tipo_personal_clave_presupuestal_unique');
                $table->index(
                    ['tipo_personal', 'clave_presupuestal'],
                    'catalogo_salarios_tipo_personal_clave_presupuestal_index',
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $duplicateBudgetKey = DB::table('catalogo_salarios')
            ->select('tipo_personal', 'clave_presupuestal')
            ->groupBy('tipo_personal', 'clave_presupuestal')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateBudgetKey !== null) {
            throw new RuntimeException(
                'No se puede revertir la migracion: hay claves presupuestales repetidas en un catalogo salarial.',
            );
        }

        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('DROP INDEX [catalogo_salarios_tipo_personal_clave_presupuestal_index] ON [catalogo_salarios]');
            DB::statement('CREATE UNIQUE INDEX [catalogo_salarios_tipo_personal_clave_presupuestal_unique] ON [catalogo_salarios] ([tipo_personal], [clave_presupuestal])');
        } else {
            Schema::table('catalogo_salarios', function (Blueprint $table) {
                $table->dropIndex('catalogo_salarios_tipo_personal_clave_presupuestal_index');
                $table->unique(
                    ['tipo_personal', 'clave_presupuestal'],
                    'catalogo_salarios_tipo_personal_clave_presupuestal_unique',
                );
            });
        }
    }
};
