<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('convenios', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique();
            $table->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $table->string('estado')->default('vigente');
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->date('fecha_incumplimiento')->nullable();
            $table->text('observacion')->nullable();
            $table->timestamps();
        });

        Schema::create('convenio_factura', function (Blueprint $table) {
            $table->foreignId('convenio_id')->constrained('convenios')->cascadeOnDelete();
            $table->foreignId('factura_id')->constrained('facturas')->cascadeOnDelete();
            $table->primary(['convenio_id', 'factura_id']);
        });

        Schema::create('pagos_informados', function (Blueprint $table) {
            $table->foreignId('factura_id')->nullable()->constrained('facturas')->nullOnDelete();
            $table->foreignId('fuente_id')->nullable()->constrained('fuentes')->nullOnDelete();
            $table->dateTime('fecha_pago');
            $table->decimal('importe', 14, 2);
            $table->string('tipo')->nullable();
            $table->string('referencia_externa')->nullable();
            $table->dateTime('fecha_informado')->nullable();
            $table->string('estado')->default('informado');
            $table->index('referencia_externa');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_informados');
        Schema::dropIfExists('convenio_factura');
        Schema::dropIfExists('convenios');
    }
};
