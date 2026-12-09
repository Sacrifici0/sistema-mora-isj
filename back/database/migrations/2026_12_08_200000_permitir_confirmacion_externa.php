<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE confirmaciones_pago ALTER COLUMN observacion_cobro_id DROP NOT NULL');
    }

    public function down(): void
    {
        if (DB::table('confirmaciones_pago')->whereNull('observacion_cobro_id')->exists()) {
            throw new RuntimeException('Hay confirmaciones externas registradas; no se puede volver a exigir un cobro institucional.');
        }
        DB::statement('ALTER TABLE confirmaciones_pago ALTER COLUMN observacion_cobro_id SET NOT NULL');
    }
};
