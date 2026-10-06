<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribuyentes', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_contribuyente')->unique();
            $table->string('nombre');
            $table->string('tipo_persona')->nullable();
            $table->string('documento')->nullable();
            $table->string('estado')->default('activo');
            $table->timestamps();
            $table->index('nombre');
        });

        Schema::create('tributos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->string('estado')->default('activo');
            $table->timestamps();
        });

        Schema::create('fuentes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('tipo')->nullable();
            $table->text('descripcion')->nullable();
            $table->string('estado')->default('activo');
            $table->timestamps();
        });

        Schema::create('clases_deudor', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('pad_tipo')->nullable();
            $table->foreignId('tributo_id')->nullable()->constrained('tributos')->nullOnDelete();
            $table->text('descripcion')->nullable();
            $table->string('estado')->default('activo');
            $table->timestamps();
        });

        Schema::create('padrones', function (Blueprint $table) {
            $table->id();
            $table->string('cm')->unique();
            $table->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $table->string('pad_tipo')->nullable();
            $table->string('estado')->default('activo');
            $table->timestamps();
            $table->index('pad_tipo');
        });

        Schema::create('deudas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('padron_id')->constrained('padrones')->cascadeOnDelete();
            $table->foreignId('tributo_id')->constrained('tributos');
            $table->foreignId('fuente_id')->nullable()->constrained('fuentes')->nullOnDelete();
            $table->foreignId('clase_deudor_id')->nullable()->constrained('clases_deudor')->nullOnDelete();
            $table->string('estado')->default('vigente');
            $table->decimal('importe_total', 14, 2)->default(0);
            $table->decimal('importe_vencido', 14, 2)->default(0);
            $table->date('fecha_primera_vencida')->nullable();
            $table->integer('dias_mora')->default(0);
            $table->timestamps();
            $table->index(['estado', 'dias_mora']);
            $table->index('importe_vencido');
        });

        Schema::create('facturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deuda_id')->constrained('deudas')->cascadeOnDelete();
            $table->string('numero_factura');
            $table->date('fecha_emision')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->decimal('importe', 14, 2)->default(0);
            $table->decimal('saldo', 14, 2)->default(0);
            $table->string('estado')->default('PENDIENTE');
            $table->integer('posicion_secuencia')->nullable();
            $table->date('fecha_pago')->nullable();
            $table->timestamps();
            $table->index('estado');
            $table->unique(['deuda_id', 'numero_factura']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facturas');
        Schema::dropIfExists('deudas');
        Schema::dropIfExists('padrones');
        Schema::dropIfExists('clases_deudor');
        Schema::dropIfExists('fuentes');
        Schema::dropIfExists('tributos');
        Schema::dropIfExists('contribuyentes');
    }
};
