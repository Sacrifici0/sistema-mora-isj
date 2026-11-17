<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cada cuántos meses se genera el corte automático: 1 (mensual) o 4 (cuatrimestral). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('muestras', function (Blueprint $table) {
            $table->unsignedSmallInteger('periodicidad_meses')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('muestras', function (Blueprint $table) {
            $table->dropColumn('periodicidad_meses');
        });
    }
};
