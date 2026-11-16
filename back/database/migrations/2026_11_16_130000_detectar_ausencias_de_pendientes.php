<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importaciones_institucionales', fn (Blueprint $t) => $t->string('evaluacion_ausencias')->default('no_evaluada'));
        Schema::table('deudas', function (Blueprint $t) {
            $t->timestampTz('ultima_presencia_en')->nullable();
            $t->foreignId('ultima_presencia_importacion_id')->nullable()->constrained('importaciones_institucionales');
            $t->timestampTz('ausencia_detectada_en')->nullable();
        });
        Schema::create('revisiones_pendientes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deuda_id')->constrained('deudas');
            $t->foreignId('anterior_id')->nullable()->constrained('revisiones_pendientes');
            $t->foreignId('importacion_apertura_id')->constrained('importaciones_institucionales');
            $t->foreignId('importacion_reaparicion_id')->nullable()->constrained('importaciones_institucionales');
            $t->timestampTz('detectada_en');
            $t->timestampTz('ultima_presencia_en')->nullable();
            $t->timestampTz('reaparecida_en')->nullable();
            $t->decimal('importe_institucional', 14, 2)->nullable();
            $t->string('motivo')->default('ausencia');
            $t->string('estado')->default('abierta');
            $t->index(['deuda_id', 'id']);
        });
        DB::statement("CREATE UNIQUE INDEX revisiones_pendientes_abierta_unique ON revisiones_pendientes (deuda_id) WHERE estado = 'abierta'");
        // Solo establece presencia histórica; no inventa ausencias retrospectivas.
        DB::statement("UPDATE deudas d SET ultima_presencia_en = x.fecha_inicio, ultima_presencia_importacion_id = x.importacion_id
            FROM (SELECT DISTINCT ON (d2.id) d2.id, i.id AS importacion_id, i.fecha_inicio
                FROM deudas d2 JOIN padrones p ON p.id = d2.padron_id
                JOIN importaciones_institucionales i ON i.fuente_id = d2.fuente_id
                JOIN observaciones_institucionales o ON o.importacion_id = i.id AND o.cm = p.cm
                WHERE d2.actualizado_institucional_en IS NOT NULL AND i.parcial = false
                    AND i.estado IN ('ok', 'con_incidencias')
                    AND i.endpoint IN ('facturas/pendientes', 'sucive/facturas/pendientes')
                ORDER BY d2.id, i.id DESC) x WHERE d.id = x.id");
    }

    public function down(): void
    {
        Schema::dropIfExists('revisiones_pendientes');
        Schema::table('deudas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('ultima_presencia_importacion_id');
            $t->dropColumn(['ultima_presencia_en', 'ausencia_detectada_en']);
        });
        Schema::table('importaciones_institucionales', fn (Blueprint $t) => $t->dropColumn('evaluacion_ausencias'));
    }
};
