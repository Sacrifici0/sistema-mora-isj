<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('muestras', function (Blueprint $table) {
            $table->string('estado_generacion', 20)
                ->default('completada');

            $table->timestampTz('capturada_en')
                ->nullable();

            $table->timestampTz('generacion_iniciada_en')
                ->nullable();

            $table->timestampTz('generacion_finalizada_en')
                ->nullable();

            $table->text('error_generacion')
                ->nullable();

            $table->index('estado_generacion');
        });
    }

    public function down(): void
    {
        Schema::table('muestras', function (Blueprint $table) {
            $table->dropIndex(['estado_generacion']);

            $table->dropColumn([
                'estado_generacion',
                'capturada_en',
                'generacion_iniciada_en',
                'generacion_finalizada_en',
                'error_generacion',
            ]);
        });
    }
};