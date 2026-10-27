<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX una_sincronizacion_activa');
        DB::statement("CREATE UNIQUE INDEX una_sincronizacion_activa ON ejecuciones_sincronizacion ((true)) WHERE estado IN ('en_cola', 'en_curso', 'deteniendo')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX una_sincronizacion_activa');
        DB::statement("CREATE UNIQUE INDEX una_sincronizacion_activa ON ejecuciones_sincronizacion ((true)) WHERE estado IN ('en_cola', 'en_curso')");
    }
};
