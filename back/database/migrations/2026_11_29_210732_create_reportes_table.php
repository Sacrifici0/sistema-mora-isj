<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reportes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('usuario_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('tipo', 30);
            $table->jsonb('parametros');

            $table->string('estado', 20)
                ->default('pendiente');

            $table->string('nombre_archivo')->nullable();
            $table->string('ruta_archivo')->nullable();

            $table->unsignedBigInteger('cantidad_registros')
                ->nullable();

            $table->timestampTz('iniciado_en')->nullable();
            $table->timestampTz('finalizado_en')->nullable();
            $table->timestampTz('expira_en')->nullable();

            $table->text('error')->nullable();

            $table->timestampsTz();

            $table->index(['usuario_id', 'created_at']);
            $table->index(['estado', 'expira_en']);
            $table->index(['tipo', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reportes');
    }
};