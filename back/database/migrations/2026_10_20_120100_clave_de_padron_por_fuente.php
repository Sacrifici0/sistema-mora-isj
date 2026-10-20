<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La Intendencia confirmo (20/10/2026) que el CM no se comparte entre GeoPagos y
 * SUCIVE: el mismo numero puede ser dos padrones distintos. La clave del padron
 * pasa a ser (fuente_id, cm) en lugar de cm global (DOM-03).
 *
 * fuente_id queda opcional para los padrones de carga local; NULLS NOT DISTINCT
 * evita que esos se dupliquen, igual que en deudas_padron_fuente_unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('padrones', function (Blueprint $table) {
            $table->foreignId('fuente_id')->nullable()->after('contribuyente_id')
                ->constrained('fuentes')->nullOnDelete();
        });

        DB::statement('UPDATE padrones SET fuente_id = (SELECT MIN(fuente_id) FROM deudas WHERE deudas.padron_id = padrones.id)');

        Schema::table('padrones', function (Blueprint $table) {
            $table->dropUnique(['cm']);
        });

        DB::statement(
            'ALTER TABLE padrones ADD CONSTRAINT padrones_fuente_cm_unique '.
            'UNIQUE NULLS NOT DISTINCT (fuente_id, cm)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE padrones DROP CONSTRAINT padrones_fuente_cm_unique');

        Schema::table('padrones', function (Blueprint $table) {
            $table->unique('cm');
            $table->dropConstrainedForeignId('fuente_id');
        });
    }
};
