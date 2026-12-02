<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'consultas_cobros_seguimiento',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('corte_desde_id')
                    ->constrained('cortes_muestra')
                    ->restrictOnDelete();

                $table->foreignId('corte_hasta_id')
                    ->constrained('cortes_muestra')
                    ->restrictOnDelete();

                $table->foreignId('usuario_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                $table->foreignId('importacion_geo_id')
                    ->nullable()
                    ->constrained('importaciones_cobros')
                    ->restrictOnDelete();

                $table->foreignId('importacion_sucive_id')
                    ->nullable()
                    ->constrained('importaciones_cobros')
                    ->restrictOnDelete();

                $table->date('fecha_desde');
                $table->date('fecha_hasta');

                $table->string('estado', 20)
                    ->default('pendiente')
                    ->index();

                $table->timestampTz('solicitada_en');
                $table->timestampTz('iniciada_en')
                    ->nullable();

                $table->timestampTz('finalizada_en')
                    ->nullable();

                $table->text('error')->nullable();

                $table->unique(
                    ['corte_desde_id', 'corte_hasta_id'],
                    'consulta_cobros_seguimiento_cortes_unique'
                );

                $table->timestamps();
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'consultas_cobros_seguimiento'
        );
    }
};