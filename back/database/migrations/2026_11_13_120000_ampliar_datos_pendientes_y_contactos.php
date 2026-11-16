<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deudas', function (Blueprint $table) {
            foreach (['cant_fact_venc', 'cant_fact_con_deuda', 'anio_desde', 'anio_hasta', 'cant_anios_deuda'] as $campo) {
                $table->integer($campo)->nullable();
            }
            foreach (['deuda_facturas', 'saldo_a_favor', 'credito_descontado'] as $campo) {
                $table->decimal($campo, 14, 2)->nullable();
            }
            $table->jsonb('estado_campos_institucionales')->nullable();
        });
        Schema::table('padrones', function (Blueprint $table) {
            $table->string('direccion')->nullable();
            $table->string('numero_puerta')->nullable();
            $table->jsonb('estado_campos_institucionales')->nullable();
        });
        Schema::table('contactos', function (Blueprint $table) {
            $table->unsignedBigInteger('contribuyente_id')->nullable()->change();
            $table->foreignId('padron_id')->nullable()->constrained('padrones')->cascadeOnDelete();
            // Clave inmutable del dato recibido: editar o dar de baja no permite reimportarlo.
            $table->string('clave_institucional', 64)->nullable();
            $table->boolean('modificado_manualmente')->default(false);
            $table->unique(['padron_id', 'fuente_id', 'clave_institucional'], 'contactos_origen_unico');
        });
        Schema::create('contactos_institucionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contacto_id')->constrained('contactos')->cascadeOnDelete();
            $table->foreignId('padron_id')->constrained('padrones')->cascadeOnDelete();
            $table->foreignId('fuente_id')->constrained('fuentes')->cascadeOnDelete();
            $table->string('clave', 64);
            $table->string('persona_informada')->nullable();
            $table->unique(['padron_id', 'fuente_id', 'clave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contactos_institucionales');
        Schema::table('contactos', function (Blueprint $table) {
            $table->dropUnique('contactos_origen_unico');
            $table->dropConstrainedForeignId('padron_id');
            $table->dropColumn(['clave_institucional', 'modificado_manualmente']);
            // Mantener nullable evita perder contactos sin identidad al revertir.
        });
        Schema::table('padrones', fn (Blueprint $table) => $table->dropColumn(['direccion', 'numero_puerta', 'estado_campos_institucionales']));
        Schema::table('deudas', fn (Blueprint $table) => $table->dropColumn([
            'cant_fact_venc', 'cant_fact_con_deuda', 'anio_desde', 'anio_hasta', 'cant_anios_deuda',
            'deuda_facturas', 'saldo_a_favor', 'credito_descontado', 'estado_campos_institucionales',
        ]));
    }
};
