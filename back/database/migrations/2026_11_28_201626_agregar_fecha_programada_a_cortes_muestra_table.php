<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cortes_muestra', function (Blueprint $table) {
            $table->date('fecha_programada')->nullable();
        });

        // Conserva la fecha programada de los cortes históricos.
        DB::table('cortes_muestra')
            ->where('tipo', 'automatico')
            ->update([
                'fecha_programada' => DB::raw('fecha_corte'),
            ]);

        // Elimina la restricción anterior.
        DB::statement(
            'DROP INDEX cortes_muestra_automatico_unique'
        );

        // Un único corte automático por muestra y cierre programado.
        DB::statement("
            CREATE UNIQUE INDEX cortes_muestra_automatico_programado_unique
            ON cortes_muestra (muestra_id, fecha_programada)
            WHERE tipo = 'automatico'
        ");

        // Los cortes automáticos deben tener fecha programada.
        // Los manuales no deben tenerla.
        DB::statement("
            ALTER TABLE cortes_muestra
            ADD CONSTRAINT cortes_muestra_fecha_programada_check
            CHECK (
                (tipo = 'automatico' AND fecha_programada IS NOT NULL)
                OR
                (tipo = 'manual' AND fecha_programada IS NULL)
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE cortes_muestra
            DROP CONSTRAINT cortes_muestra_fecha_programada_check
        ");

        DB::statement(
            'DROP INDEX cortes_muestra_automatico_programado_unique'
        );

        DB::statement("
            CREATE UNIQUE INDEX cortes_muestra_automatico_unique
            ON cortes_muestra (muestra_id, fecha_corte)
            WHERE tipo = 'automatico'
        ");

        Schema::table('cortes_muestra', function (Blueprint $table) {
            $table->dropColumn('fecha_programada');
        });
    }
};