<?php

use App\Services\Auditoria\ParticionesAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GM-36: la auditoría pasa a ser append-only y particionada por mes.
 *
 * - Volumen: el sistema corre en infraestructura local y se usa todos los
 *   días. Particionar por `fecha_hora` mantiene chicos los índices, las
 *   consultas por período leen solo sus meses y archivar un período es un
 *   DETACH PARTITION, sin DELETE masivo (R-06).
 * - Postgres exige que la PK incluya la clave de partición: (id, fecha_hora).
 * - SEG-AUD-02: los triggers rechazan UPDATE, DELETE y TRUNCATE, aun
 *   fuera de la aplicación. Por eso el FK a users es RESTRICT: con SET NULL,
 *   borrar un usuario haría un UPDATE que el trigger rechaza.
 * - `auditorias_default` recibe lo que caiga fuera de las particiones creadas,
 *   para no perder registros si el comando programado deja de correr.
 * - La tabla no tenía datos: nada escribía en ella antes de este sprint.
 * - OR REPLACE en la función: migrate:fresh borra las tablas pero no las funciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::drop('auditorias');

        DB::statement(<<<'SQL'
            CREATE TABLE auditorias (
                id bigint GENERATED ALWAYS AS IDENTITY,
                user_id bigint NULL REFERENCES users (id) ON DELETE RESTRICT,
                fecha_hora timestamp(0) without time zone NOT NULL,
                tipo_operacion varchar(255) NOT NULL,
                entidad varchar(255) NOT NULL,
                entidad_id bigint NULL,
                accion varchar(255) NULL,
                resultado varchar(255) NOT NULL DEFAULT 'EXITOSA',
                valores_antes jsonb NULL,
                valores_despues jsonb NULL,
                fuente varchar(255) NULL,
                ip varchar(255) NULL,
                created_at timestamp(0) without time zone NULL,
                PRIMARY KEY (id, fecha_hora),
                CONSTRAINT auditorias_resultado_check CHECK (resultado IN ('EXITOSA', 'FALLIDA'))
            ) PARTITION BY RANGE (fecha_hora)
            SQL);

        DB::statement('CREATE INDEX auditorias_fecha_hora_index ON auditorias (fecha_hora)');
        DB::statement('CREATE INDEX auditorias_user_id_fecha_hora_index ON auditorias (user_id, fecha_hora)');
        DB::statement('CREATE INDEX auditorias_entidad_entidad_id_index ON auditorias (entidad, entidad_id)');
        DB::statement('CREATE INDEX auditorias_tipo_operacion_index ON auditorias (tipo_operacion)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION auditorias_inmutable() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'La auditoría no se puede modificar ni eliminar.';
            END;
            $$
            SQL);

        DB::statement(
            'CREATE TRIGGER auditorias_inmutable BEFORE UPDATE OR DELETE ON auditorias '.
            'FOR EACH ROW EXECUTE FUNCTION auditorias_inmutable()'
        );

        // TRUNCATE no dispara los triggers de fila; se protege la tabla y cada partición.
        $particiones = app(ParticionesAuditoria::class);
        $particiones->protegerContraTruncate('auditorias');

        DB::statement('CREATE TABLE auditorias_default PARTITION OF auditorias DEFAULT');
        $particiones->protegerContraTruncate('auditorias_default');
        $particiones->asegurar(CarbonImmutable::now(), 3);
    }

    public function down(): void
    {
        // Borrar la tabla padre elimina las particiones y el trigger.
        DB::statement('DROP TABLE auditorias');
        DB::statement('DROP FUNCTION auditorias_inmutable()');

        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->dateTime('fecha_hora');
            $table->string('tipo_operacion');
            $table->string('entidad');
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->string('accion')->nullable();
            $table->json('valores_antes')->nullable();
            $table->json('valores_despues')->nullable();
            $table->string('fuente')->nullable();
            $table->string('ip')->nullable();
            $table->timestamps();

            $table->index(['entidad', 'entidad_id']);
            $table->index('fecha_hora');
        });
    }
};
