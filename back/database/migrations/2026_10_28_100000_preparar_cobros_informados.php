<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('importaciones_cobros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuente_id')->constrained('fuentes');
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('endpoint');
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->string('estado')->default('en_curso');
            $table->boolean('provisional')->default(false);
            $table->boolean('documentos_ficticios')->default(false);
            $table->json('parametros');
            $table->json('resumen')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('fecha_inicio');
            $table->timestampTz('fecha_fin')->nullable();
            $table->index(['fuente_id', 'fecha_desde', 'fecha_hasta']);
        });
        DB::statement('ALTER TABLE importaciones_cobros ADD CONSTRAINT importaciones_cobros_periodo_check CHECK (fecha_hasta > fecha_desde)');

        // Una fila es un cobro informado para un CM, no una imputación de pago.
        Schema::create('cobros_informados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuente_id')->constrained('fuentes');
            $table->string('cm');
            $table->string('numero_cobro');
            $table->date('fecha_cobro');
            $table->time('hora_cobro')->nullable();
            $table->decimal('importe_informado', 20, 2)->nullable();
            $table->foreignId('padron_id')->nullable()->constrained('padrones')->nullOnDelete();
            $table->timestampTz('primera_consulta_en');
            $table->timestampTz('ultima_consulta_en');
            $table->unique(['fuente_id', 'cm', 'numero_cobro', 'fecha_cobro'], 'cobros_informados_identidad_unique');
            $table->index(['padron_id', 'fecha_cobro']);
            $table->index(['fuente_id', 'numero_cobro', 'fecha_cobro'], 'cobros_informados_referencia_index');
        });

        Schema::create('observaciones_cobros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_id')->constrained('importaciones_cobros');
            $table->unsignedInteger('pagina');
            $table->unsignedInteger('posicion');
            $table->foreignId('cobro_informado_id')->nullable()->constrained('cobros_informados');
            $table->json('datos');
            $table->json('incidencias');
            $table->string('resultado');
            $table->timestampTz('consultado_en');
            $table->unique(['importacion_id', 'pagina', 'posicion'], 'observaciones_cobros_posicion_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observaciones_cobros');
        Schema::dropIfExists('cobros_informados');
        Schema::dropIfExists('importaciones_cobros');
    }
};
