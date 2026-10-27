<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ejecuciones_sincronizacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('estado');
            $table->unsignedInteger('version')->default(1);
            $table->json('origenes');
            $table->text('mensaje');
            $table->timestampTz('fecha_inicio');
            $table->timestampTz('fecha_fin')->nullable();
            $table->timestampTz('vence_en');
        });
        DB::statement("CREATE UNIQUE INDEX una_sincronizacion_activa ON ejecuciones_sincronizacion ((true)) WHERE estado IN ('en_cola', 'en_curso')");
        Schema::table('importaciones_institucionales', function (Blueprint $table) {
            $table->foreignId('ejecucion_id')->nullable()->constrained('ejecuciones_sincronizacion');
        });
    }

    public function down(): void
    {
        Schema::table('importaciones_institucionales', fn (Blueprint $table) => $table->dropConstrainedForeignId('ejecucion_id'));
        Schema::dropIfExists('ejecuciones_sincronizacion');
    }
};
