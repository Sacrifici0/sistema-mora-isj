<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sincronizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuente_id')
                ->nullable()
                ->constrained('fuentes')
                ->nullOnDelete();
            $table->dateTime('fecha_inicio');
            $table->dateTime('fecha_fin')->nullable();
            $table->string('estado')->default('en_curso');
            $table->integer('cantidad_registros')->default(0);
            $table->integer('cantidad_errores')->default(0);
            $table->string('endpoint')->nullable();
            $table->text('detalle_error')->nullable();
            $table->timestamps();
            
            $table->index(['estado', 'fecha_inicio']);
        });

        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->dateTime('fecha_hora');
            $table->string('tipo_operacion');
            $table->string('entidad');
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->string('accion')->nullable();
            $table->json('valores_antes')->nullable();
            $table->json('valores_despues')->nullable();
            $table->string('fuente')->nullable();
            $table->string('ip')->nullable();
            $table->timestamps();
            
            $table->index(['entidad', 'entidad_id']);
            $table->index('fecha_hora');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
        Schema::dropIfExists('sincronizaciones');
    }
};
