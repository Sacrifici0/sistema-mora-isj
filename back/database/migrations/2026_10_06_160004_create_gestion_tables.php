<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_accion', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->string('medio_asociado')->nullable();
            $table->string('estado')->default('activo');
            $table->timestamps();
        });

        Schema::create('canales', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('configuracion_accion_mora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rango_mora_id')->constrained('rangos_mora')->cascadeOnDelete();
            $table->foreignId('tipo_accion_id')->constrained('tipos_accion')->cascadeOnDelete();
            $table->foreignId('canal_id')->nullable()->constrained('canales')->nullOnDelete();
            $table->boolean('habilitado')->default(true);
            $table->date('fecha_desde')->nullable();
            $table->date('fecha_hasta')->nullable();
            $table->timestamps();

            $table->unique(['rango_mora_id', 'tipo_accion_id', 'canal_id']);
        });

        Schema::create('acciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deuda_id')->constrained('deudas')->cascadeOnDelete();
            $table->foreignId('tipo_accion_id')->constrained('tipos_accion');
            $table->foreignId('canal_id')->nullable()->constrained('canales')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('contacto_id')->nullable()->constrained('contactos')->nullOnDelete();
            $table->dateTime('fecha_hora');
            $table->string('resultado')->nullable();
            $table->boolean('hubo_respuesta')->default(false);
            $table->text('descripcion')->nullable();
            $table->string('estado')->default('REGISTRADA');
            $table->timestamps();

            $table->index(['deuda_id', 'fecha_hora']);
            $table->index('estado');
        });

        Schema::create('revisiones_accion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accion_id')->constrained('acciones')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->dateTime('fecha_hora');
            $table->string('resultado'); // VALIDADA or OBSERVADA
            $table->text('observacion')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisiones_accion');
        Schema::dropIfExists('acciones');
        Schema::dropIfExists('configuracion_accion_mora');
        Schema::dropIfExists('canales');
        Schema::dropIfExists('tipos_accion');
    }
};
