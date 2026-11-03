<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clases_deudor', function (Blueprint $table) {
            $table->string('codigo')->nullable()->unique();
            // Nulos para conservar las clases heredadas sin inventar reglas.
            $table->string('modo_codigos')->nullable();
            $table->jsonb('codigos')->nullable();
        });
        DB::statement("ALTER TABLE clases_deudor ADD CONSTRAINT clases_regla_valida CHECK (
            (modo_codigos IS NULL AND codigos IS NULL) OR
            (modo_codigos IS NOT NULL AND modo_codigos IN ('incluye', 'excluye')
             AND pad_tipo IS NOT NULL AND length(trim(pad_tipo)) > 0
             AND codigos IS NOT NULL AND jsonb_typeof(codigos) = 'array'
             AND codigos <> '[]'::jsonb))");
        DB::statement('CREATE UNIQUE INDEX clases_regla_unica ON clases_deudor (pad_tipo, modo_codigos, codigos) WHERE modo_codigos IS NOT NULL');

        // Dos límites bastan para representar tres segmentos consecutivos sin huecos.
        Schema::create('configuraciones_mora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clase_deudor_id')->nullable()->constrained('clases_deudor')->restrictOnDelete();
            $table->integer('temprana_hasta');
            $table->integer('inicial_hasta');
            $table->timestamps();
        });
        DB::statement('ALTER TABLE configuraciones_mora ADD CONSTRAINT configuraciones_mora_ambito_unico UNIQUE NULLS NOT DISTINCT (clase_deudor_id)');
        DB::statement('ALTER TABLE configuraciones_mora ADD CONSTRAINT configuraciones_mora_limites_validos CHECK (temprana_hasta >= 0 AND inicial_hasta > temprana_hasta AND inicial_hasta < 2147483647)');
    }

    public function down(): void
    {
        Schema::dropIfExists('configuraciones_mora');
        DB::statement('DROP INDEX clases_regla_unica');
        DB::statement('ALTER TABLE clases_deudor DROP CONSTRAINT clases_regla_valida');
        Schema::table('clases_deudor', fn (Blueprint $table) => $table->dropColumn(['codigo', 'modo_codigos', 'codigos']));
    }
};
