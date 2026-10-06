<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contactos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $table->foreignId('fuente_id')->nullable()->constrained('fuentes')->nullOnDelete();
            $table->string('tipo'); // canal: SMS, WhatsApp, Email, Carta, Llamada
            $table->string('valor');
            $table->boolean('principal')->default(false);
            $table->string('estado')->default('activo');
            $table->boolean('pertenece_a_tercero')->default(false);
            $table->string('titular_descripcion')->nullable();
            $table->date('fecha_obtencion')->nullable();
            $table->date('fecha_baja')->nullable();
            $table->string('motivo_baja')->nullable();
            $table->timestamps();
            
            $table->index(['contribuyente_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contactos');
    }
};
