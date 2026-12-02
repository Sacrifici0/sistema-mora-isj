<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'configuraciones_seguimiento_cobros',
            function (Blueprint $table) {
                $table->id();
                $table->integer('cantidad')->default(1);
                $table->string('unidad', 10)->default('meses');
                $table->integer('version')->default(1);
                $table->timestamps();
            }
        );

        DB::statement("
            ALTER TABLE configuraciones_seguimiento_cobros
            ADD CONSTRAINT seguimiento_cobros_registro_unico
            CHECK (id = 1)
        ");

        DB::statement("
            ALTER TABLE configuraciones_seguimiento_cobros
            ADD CONSTRAINT seguimiento_cobros_periodo_valido
            CHECK (
                (unidad = 'dias' AND cantidad BETWEEN 1 AND 365)
                OR
                (unidad = 'semanas' AND cantidad BETWEEN 1 AND 52)
                OR
                (unidad = 'meses' AND cantidad BETWEEN 1 AND 12)
            )
        ");

        DB::statement("
            ALTER TABLE configuraciones_seguimiento_cobros
            ADD CONSTRAINT seguimiento_cobros_version_valida
            CHECK (version >= 1)
        ");

        DB::table('configuraciones_seguimiento_cobros')->insert([
            'cantidad' => 1,
            'unidad' => 'meses',
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'configuraciones_seguimiento_cobros'
        );
    }
};