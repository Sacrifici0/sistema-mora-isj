<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corte_padrones', function (Blueprint $table) {
            // Sin reconstruir cortes anteriores a partir del estado actual.
            $table->string('estado_deuda')->nullable();
            $table->boolean('revision_abierta')->nullable();
            // Copia histórica: una reversión o reaparición no modifica el corte.
            $table->jsonb('confirmacion_pago')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('corte_padrones', function (Blueprint $table) {
            $table->dropColumn(['estado_deuda', 'revision_abierta', 'confirmacion_pago']);
        });
    }
};
