<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GM-45: historial de sincronizaciones y registros de origen.
 *
 * - `sincronizaciones` guarda una fila por endpoint y por corrida. Las filas de
 *   una misma corrida comparten `ejecucion_id`. Las pruebas de conexión que ya
 *   existen quedan como tipo `prueba`, sin `ejecucion_id`.
 * - `registros_origen` es la foto vigente de lo que entregó la API: una fila
 *   por (fuente, endpoint, clave) con el hash del registro normalizado. Sirve
 *   para no reaplicar lo que no cambió, detectar duplicados y marcar ausencias
 *   sin borrar nada (INT-04, INT-05). No guarda el cuerpo del registro (INT-07).
 * - `errores_sincronizacion` guarda las incidencias con mensajes propios, nunca
 *   el cuerpo de una respuesta HTTP (INT-09).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Algunas instalaciones aplicaron la antigua importación de contribuyentes.
        // Conservamos sus campos para no perder información del historial anterior.
        $importacionAnterior = Schema::hasColumn('sincronizaciones', 'tipo');
        $tieneUsuario = Schema::hasColumn('sincronizaciones', 'user_id');

        if ($importacionAnterior) {
            Schema::table('sincronizaciones', function (Blueprint $table) {
                $table->renameColumn('tipo', 'tipo_importacion_anterior');
                $table->string('estado_importacion_anterior')->nullable();
            });
            DB::statement('DROP INDEX IF EXISTS sincronizacion_contribuyentes_activa');
            DB::table('sincronizaciones')->update(['estado_importacion_anterior' => DB::raw('estado')]);
        }

        Schema::table('sincronizaciones', function (Blueprint $table) use ($tieneUsuario) {
            $table->uuid('ejecucion_id')->nullable()->index();
            $table->string('tipo')->default('prueba');
            $table->string('disparo')->default('manual');
            // RESTRICT, igual que en auditoría: el historial no pierde quién lo disparó.
            if ($tieneUsuario) {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            } else {
                $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            }
            $table->integer('cantidad_creados')->default(0);
            $table->integer('cantidad_actualizados')->default(0);
            $table->integer('cantidad_sin_cambios')->default(0);
            $table->integer('cantidad_duplicados')->default(0);
            $table->integer('cantidad_ausentes')->default(0);

            $table->index(['tipo', 'endpoint', 'fecha_inicio']);
        });

        if ($importacionAnterior) {
            DB::table('sincronizaciones')->where('tipo_importacion_anterior', 'contribuyentes')
                ->update(['tipo' => 'completa']);
            // El trabajador anterior ya no existe: sus tareas abiertas no pueden continuar.
            DB::table('sincronizaciones')->whereIn('estado', ['pendiente', 'en_curso'])
                ->update(['estado' => 'interrumpida']);
            foreach (['creados', 'actualizados', 'sin_cambios'] as $contador) {
                if (Schema::hasColumn('sincronizaciones', $contador)) {
                    DB::table('sincronizaciones')->update(['cantidad_'.$contador => DB::raw($contador)]);
                }
            }
        }

        DB::statement("ALTER TABLE sincronizaciones ADD CONSTRAINT sincronizaciones_tipo_check CHECK (tipo IN ('prueba', 'completa'))");
        DB::statement("ALTER TABLE sincronizaciones ADD CONSTRAINT sincronizaciones_disparo_check CHECK (disparo IN ('manual', 'automatico'))");
        DB::statement("ALTER TABLE sincronizaciones ADD CONSTRAINT sincronizaciones_estado_check CHECK (estado IN ('en_curso', 'ok', 'parcial', 'error', 'interrumpida'))");

        Schema::create('registros_origen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuente_id')->constrained('fuentes')->restrictOnDelete();
            $table->string('endpoint');
            $table->string('clave');
            $table->char('hash', 64);
            $table->string('entidad')->nullable();
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->foreignId('primera_sincronizacion_id')->constrained('sincronizaciones')->restrictOnDelete();
            $table->foreignId('ultima_sincronizacion_id')->constrained('sincronizaciones')->restrictOnDelete();
            $table->dateTime('visto_en');
            $table->dateTime('ausente_desde')->nullable();
            $table->timestamps();

            $table->unique(['fuente_id', 'endpoint', 'clave']);
            $table->index('ultima_sincronizacion_id');
        });

        Schema::create('errores_sincronizacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sincronizacion_id')->constrained('sincronizaciones')->cascadeOnDelete();
            $table->string('tipo');
            $table->string('clave')->nullable();
            $table->integer('pagina')->nullable();
            $table->text('mensaje');
            $table->timestamp('created_at')->nullable();

            $table->index('sincronizacion_id');
        });

        DB::statement("ALTER TABLE errores_sincronizacion ADD CONSTRAINT errores_sincronizacion_tipo_check CHECK (tipo IN ('registro', 'pagina', 'duplicado', 'conexion'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('errores_sincronizacion');
        Schema::dropIfExists('registros_origen');

        DB::statement('ALTER TABLE sincronizaciones DROP CONSTRAINT IF EXISTS sincronizaciones_tipo_check');
        DB::statement('ALTER TABLE sincronizaciones DROP CONSTRAINT IF EXISTS sincronizaciones_disparo_check');
        DB::statement('ALTER TABLE sincronizaciones DROP CONSTRAINT IF EXISTS sincronizaciones_estado_check');

        $importacionAnterior = Schema::hasColumn('sincronizaciones', 'tipo_importacion_anterior');
        Schema::table('sincronizaciones', function (Blueprint $table) use ($importacionAnterior) {
            $table->dropIndex(['tipo', 'endpoint', 'fecha_inicio']);
            if ($importacionAnterior) {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            } else {
                $table->dropConstrainedForeignId('user_id');
            }
            $table->dropColumn([
                'ejecucion_id', 'tipo', 'disparo',
                'cantidad_creados', 'cantidad_actualizados', 'cantidad_sin_cambios',
                'cantidad_duplicados', 'cantidad_ausentes',
            ]);
        });

        if ($importacionAnterior) {
            DB::table('sincronizaciones')->whereNotNull('estado_importacion_anterior')
                ->update(['estado' => DB::raw('estado_importacion_anterior')]);
            Schema::table('sincronizaciones', function (Blueprint $table) {
                $table->renameColumn('tipo_importacion_anterior', 'tipo');
                $table->dropColumn('estado_importacion_anterior');
            });
            DB::statement("CREATE UNIQUE INDEX sincronizacion_contribuyentes_activa ON sincronizaciones (fuente_id) WHERE tipo = 'contribuyentes' AND estado IN ('pendiente', 'en_curso')");
        }
    }
};
