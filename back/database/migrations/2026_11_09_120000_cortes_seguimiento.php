<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Muestras fijas de padrones y sus cortes. La API solo entrega la foto del
 * momento y la mora se calcula al consultar: lo que no se guarda en cada corte
 * no se puede reconstruir después. Criterios en docs/modelado/cortes-seguimiento.md.
 */
return new class extends Migration
{
    private const PERMISOS = [
        'ver_seguimiento' => 'Ver muestras y cortes de seguimiento',
        'gestionar_seguimiento' => 'Crear muestras y generar cortes de seguimiento',
    ];

    public function up(): void
    {
        Schema::create('muestras', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->json('criterio');
            $table->string('estado')->default('activa');
            $table->foreignId('creada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('estado');
        });

        Schema::create('muestra_padron', function (Blueprint $table) {
            $table->foreignId('muestra_id')->constrained('muestras')->cascadeOnDelete();
            $table->foreignId('padron_id')->constrained('padrones')->restrictOnDelete();
            $table->primary(['muestra_id', 'padron_id']);
            $table->index('padron_id');
        });

        Schema::create('cortes_muestra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muestra_id')->constrained('muestras')->cascadeOnDelete();
            $table->date('fecha_corte');
            $table->string('tipo');
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('generado_en');
            $table->json('importaciones');
            $table->boolean('sincronizacion_en_curso')->default(false);
            $table->index(['muestra_id', 'fecha_corte']);
        });
        DB::statement("CREATE UNIQUE INDEX cortes_muestra_automatico_unique ON cortes_muestra (muestra_id, fecha_corte) WHERE tipo = 'automatico'");

        // Solo referencias y cifras: nombres y documentos se leen del padrón al mostrar.
        Schema::create('corte_padrones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corte_id')->constrained('cortes_muestra')->cascadeOnDelete();
            $table->foreignId('padron_id')->constrained('padrones')->restrictOnDelete();
            $table->foreignId('deuda_id')->nullable()->constrained('deudas')->nullOnDelete();
            $table->string('estado_observacion');
            $table->decimal('importe_vencido', 20, 2)->nullable();
            $table->integer('dias_mora')->nullable();
            $table->smallInteger('nivel_segmento')->nullable();
            $table->jsonb('evaluaciones');
            $table->date('fecha_primera_vencida')->nullable();
            $table->unique(['corte_id', 'padron_id']);
            $table->index('padron_id');
        });

        Schema::table('observaciones_institucionales', function (Blueprint $table) {
            $table->index(['importacion_id', 'cm']);
        });

        foreach (self::PERMISOS as $nombre => $descripcion) {
            DB::table('permisos')->insertOrIgnore([
                'nombre' => $nombre, 'descripcion' => $descripcion,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // Reparto provisional sujeto a USR-01, igual que en AuthSeeder.
        foreach ([
            'ADMINISTRADOR' => array_keys(self::PERMISOS),
            'ANALISTA' => array_keys(self::PERMISOS),
            'APROBADOR' => ['ver_seguimiento'],
        ] as $rol => $permisos) {
            $rolId = DB::table('roles')->where('nombre', $rol)->value('id');
            if ($rolId === null) {
                continue;
            }
            foreach (DB::table('permisos')->whereIn('nombre', $permisos)->pluck('id') as $permisoId) {
                DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $rolId, 'permiso_id' => $permisoId]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permisos')->whereIn('nombre', array_keys(self::PERMISOS))->delete();
        Schema::table('observaciones_institucionales', function (Blueprint $table) {
            $table->dropIndex(['importacion_id', 'cm']);
        });
        Schema::dropIfExists('corte_padrones');
        Schema::dropIfExists('cortes_muestra');
        Schema::dropIfExists('muestra_padron');
        Schema::dropIfExists('muestras');
    }
};
