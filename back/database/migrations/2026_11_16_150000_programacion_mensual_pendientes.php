<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ejecuciones_sincronizacion', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->nullable()->change();
            $t->string('disparo')->default('manual');
            $t->string('periodo', 7)->nullable();
            $t->timestampTz('programada_para')->nullable();
            $t->timestampTz('procesamiento_inicio')->nullable();
            $t->foreignId('reintento_de_id')->nullable()->unique()->constrained('ejecuciones_sincronizacion');
        });
        DB::statement('CREATE UNIQUE INDEX una_ejecucion_mensual_por_periodo ON ejecuciones_sincronizacion (periodo) WHERE periodo IS NOT NULL AND reintento_de_id IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX una_ejecucion_mensual_por_periodo');
        Schema::table('ejecuciones_sincronizacion', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reintento_de_id');
            $t->dropColumn(['disparo', 'periodo', 'programada_para', 'procesamiento_inicio']);
        });
        // Se conserva user_id nullable para no borrar ejecuciones del sistema al revertir.
    }
};
