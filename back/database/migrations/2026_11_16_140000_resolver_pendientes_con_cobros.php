<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cobros_informados', fn (Blueprint $t) => $t->text('motivo_anulacion')->nullable());
        DB::statement("UPDATE cobros_informados c SET motivo_anulacion = x.motivo FROM (
            SELECT DISTINCT ON (cobro_informado_id) cobro_informado_id,
                CASE WHEN json_typeof(datos->'MOTIVO_ANULACION') = 'string' THEN datos->>'MOTIVO_ANULACION' END AS motivo
            FROM observaciones_cobros WHERE resultado IN ('creadas', 'actualizadas', 'sin_cambios')
            ORDER BY cobro_informado_id, id DESC) x WHERE x.cobro_informado_id = c.id");
        Schema::create('consultas_revision', function (Blueprint $t) {
            $t->id();
            $t->foreignId('revision_id')->constrained('revisiones_pendientes');
            $t->foreignId('usuario_id')->nullable()->constrained('users');
            $t->string('estado')->default('en_cola');
            $t->unsignedInteger('intentos')->default(0);
            $t->timestampTz('solicitada_en');
            $t->timestampTz('iniciada_en')->nullable();
            $t->timestampTz('finalizada_en')->nullable();
            $t->text('error')->nullable();
        });
        DB::statement("CREATE UNIQUE INDEX consultas_revision_activa_unique ON consultas_revision (revision_id) WHERE estado IN ('en_cola', 'en_curso')");
        Schema::create('intentos_consulta_revision', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consulta_id')->constrained('consultas_revision');
            $t->unsignedInteger('numero');
            $t->foreignId('importacion_cobros_id')->nullable()->constrained('importaciones_cobros');
            $t->string('estado')->default('en_curso');
            $t->timestampTz('iniciado_en');
            $t->timestampTz('finalizado_en')->nullable();
            $t->text('error')->nullable();
            $t->unique(['consulta_id', 'numero']);
        });
        Schema::create('confirmaciones_pago', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deuda_id')->constrained('deudas');
            $t->foreignId('revision_id')->constrained('revisiones_pendientes');
            $t->foreignId('observacion_cobro_id')->constrained('observaciones_cobros');
            $t->foreignId('usuario_id')->constrained('users');
            $t->timestampTz('confirmada_en');
            $t->text('observaciones');
            $t->string('estado_anterior');
            $t->timestampTz('revertida_en')->nullable();
            $t->foreignId('revertida_por')->nullable()->constrained('users');
            $t->text('motivo_reversion')->nullable();
            $t->timestampTz('reaparecida_en')->nullable();
            $t->foreignId('importacion_reaparicion_id')->nullable()->constrained('importaciones_institucionales');
            $t->index(['deuda_id', 'id']);
        });
        Schema::table('deudas', function (Blueprint $t) {
            $t->foreignId('confirmacion_pago_id')->nullable()->constrained('confirmaciones_pago');
            $t->foreignId('ausencia_importacion_id')->nullable()->constrained('importaciones_institucionales');
        });
        DB::statement('UPDATE deudas d SET ausencia_importacion_id = (SELECT r.importacion_apertura_id FROM revisiones_pendientes r WHERE r.deuda_id = d.id ORDER BY r.id DESC LIMIT 1) WHERE d.ausencia_detectada_en IS NOT NULL');
        $permiso = DB::table('permisos')->insertGetId(['nombre' => 'confirmar_pagos',
            'descripcion' => 'Consultar cobros de revisión, confirmar pagos y revertir confirmaciones', 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('roles')->whereIn('nombre', ['ADMINISTRADOR', 'APROBADOR'])->pluck('id') as $rol) {
            DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $rol, 'permiso_id' => $permiso]);
        }
    }

    public function down(): void
    {
        // Restaura los estados locales antes de retirar el circuito de confirmación.
        DB::statement('UPDATE deudas d SET estado = c.estado_anterior FROM confirmaciones_pago c WHERE c.id = d.confirmacion_pago_id');
        Schema::table('deudas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('confirmacion_pago_id');
            $t->dropConstrainedForeignId('ausencia_importacion_id');
        });
        Schema::dropIfExists('confirmaciones_pago');
        Schema::dropIfExists('intentos_consulta_revision');
        Schema::dropIfExists('consultas_revision');
        Schema::table('cobros_informados', fn (Blueprint $t) => $t->dropColumn('motivo_anulacion'));
        DB::table('permisos')->where('nombre', 'confirmar_pagos')->delete();
    }
};
