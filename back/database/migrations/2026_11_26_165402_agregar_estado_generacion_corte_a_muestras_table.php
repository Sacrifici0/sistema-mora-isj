<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('muestras', function (Blueprint $table) {
            $table->string('estado_generacion_corte', 20)
                ->nullable();

            $table->timestampTz('corte_solicitado_en')
                ->nullable();

            $table->text('error_generacion_corte')
                ->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('muestras', function (Blueprint $table) {
            $table->dropColumn([
                'estado_generacion_corte',
                'corte_solicitado_en',
                'error_generacion_corte',
            ]);
        });
    }
};