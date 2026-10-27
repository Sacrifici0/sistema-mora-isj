<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribuyentes', function (Blueprint $table) {
            $table->string('cedula_normalizada', 8)->nullable()->unique();
        });
        DB::statement('ALTER TABLE contribuyentes ALTER COLUMN codigo_contribuyente DROP NOT NULL, ALTER COLUMN nombre DROP NOT NULL');
        DB::statement('ALTER TABLE padrones ALTER COLUMN contribuyente_id DROP NOT NULL');
        Schema::table('padrones', function (Blueprint $table) {
            foreach (['numero_padron', 'matricula', 'bloque', 'unidad', 'localidad'] as $campo) {
                if (! Schema::hasColumn('padrones', $campo)) {
                    $table->text($campo)->nullable();
                }
            }
        });
        if (Schema::hasColumn('padrones', 'block')) {
            DB::table('padrones')->whereNull('bloque')->update(['bloque' => DB::raw('block')]);
        }
        DB::statement('ALTER TABLE deudas ALTER COLUMN importe_total DROP NOT NULL, ALTER COLUMN importe_total DROP DEFAULT, ALTER COLUMN importe_vencido DROP NOT NULL, ALTER COLUMN importe_vencido DROP DEFAULT, ALTER COLUMN dias_mora DROP NOT NULL, ALTER COLUMN dias_mora DROP DEFAULT');
        Schema::table('deudas', function (Blueprint $table) {
            $table->string('convenio_informado', 2)->nullable();
            $table->text('tributos_informados')->nullable();
            $table->text('anios_informados')->nullable();
            $table->date('fecha_ultimo_vencimiento')->nullable();
            $table->timestampTz('actualizado_institucional_en')->nullable();
        });
        Schema::create('importaciones_institucionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuente_id')->constrained('fuentes');
            $table->string('endpoint');
            $table->string('estado');
            $table->boolean('parcial')->default(true);
            $table->unsignedInteger('limite')->default(100);
            $table->json('resumen')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('fecha_inicio');
            $table->timestampTz('fecha_fin')->nullable();
        });
        Schema::create('observaciones_institucionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_id')->constrained('importaciones_institucionales');
            $table->unsignedInteger('posicion');
            $table->text('cm')->nullable();
            $table->json('datos');
            $table->json('incidencias');
            $table->string('resultado');
            $table->foreignId('padron_id')->nullable()->constrained('padrones');
            $table->foreignId('deuda_id')->nullable()->constrained('deudas');
            $table->unique(['importacion_id', 'posicion']);
        });
    }

    public function down(): void
    {
        // La vuelta al esquema obligatorio debe fallar si hay datos incompatibles,
        // en vez de inventar nombres, titulares o importes para permitir el rollback.
        DB::statement('ALTER TABLE contribuyentes ALTER COLUMN codigo_contribuyente SET NOT NULL, ALTER COLUMN nombre SET NOT NULL');
        DB::statement('ALTER TABLE padrones ALTER COLUMN contribuyente_id SET NOT NULL');
        DB::statement('ALTER TABLE deudas ALTER COLUMN importe_total SET NOT NULL, ALTER COLUMN importe_total SET DEFAULT 0, ALTER COLUMN importe_vencido SET NOT NULL, ALTER COLUMN importe_vencido SET DEFAULT 0, ALTER COLUMN dias_mora SET NOT NULL, ALTER COLUMN dias_mora SET DEFAULT 0');
        Schema::dropIfExists('observaciones_institucionales');
        Schema::dropIfExists('importaciones_institucionales');
        Schema::table('deudas', fn (Blueprint $table) => $table->dropColumn(['convenio_informado', 'tributos_informados', 'anios_informados', 'fecha_ultimo_vencimiento', 'actualizado_institucional_en']));
        $campos = Schema::hasColumn('padrones', 'block')
            ? ['bloque']
            : ['numero_padron', 'matricula', 'bloque', 'unidad', 'localidad'];
        Schema::table('padrones', fn (Blueprint $table) => $table->dropColumn($campos));
        Schema::table('contribuyentes', fn (Blueprint $table) => $table->dropColumn('cedula_normalizada'));
    }
};
