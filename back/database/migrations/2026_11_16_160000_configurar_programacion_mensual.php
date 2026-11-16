<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programacion_mensual', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->boolean('activa');
            $t->unsignedSmallInteger('dia')->default(1);
            $t->string('hora', 5)->default('02:00');
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('actualizada_por')->nullable()->constrained('users');
            $t->timestampTz('actualizada_en')->nullable();
        });
        DB::statement('ALTER TABLE programacion_mensual ADD CONSTRAINT programacion_mensual_unica CHECK (id = 1 AND dia BETWEEN 1 AND 31)');
        DB::table('programacion_mensual')->insert(['id' => 1, 'activa' => (bool) config('sincronizacion.mensual')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('programacion_mensual');
    }
};
