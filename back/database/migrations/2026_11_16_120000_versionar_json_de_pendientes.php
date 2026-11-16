<?php

use App\Integrations\Institucional\VersionesPendiente;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('versiones_pendientes_institucionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuente_id')->constrained('fuentes');
            $table->string('endpoint');
            $table->text('cm')->nullable();
            $table->char('hash', 64);
            // JSON (no JSONB): conserva los tokens numéricos y el texto canónico del hash.
            $table->json('datos');
            $table->unique(['fuente_id', 'endpoint', 'cm', 'hash'], 'versiones_pendientes_identidad_hash_unique');
        });
        Schema::table('observaciones_institucionales', function (Blueprint $table) {
            $table->foreignId('version_id')->nullable()->constrained('versiones_pendientes_institucionales');
            $table->index('version_id');
            $table->index(['cm', 'id'], 'observaciones_pendientes_cm_id_index');
        });
        DB::table('observaciones_institucionales as o')
            ->join('importaciones_institucionales as i', 'i.id', '=', 'o.importacion_id')
            ->select('o.id', 'o.cm', 'o.datos', 'i.fuente_id', 'i.endpoint')
            ->chunkById(500, function ($observaciones) {
                foreach ($observaciones as $observacion) {
                    $version = VersionesPendiente::guardar($observacion->fuente_id, $observacion->endpoint, $observacion->cm, $observacion->datos);
                    DB::table('observaciones_institucionales')->where('id', $observacion->id)->update(['version_id' => $version]);
                }
            }, 'o.id', 'id');
        DB::statement('ALTER TABLE observaciones_institucionales ALTER COLUMN version_id SET NOT NULL');
        Schema::table('observaciones_institucionales', fn (Blueprint $table) => $table->dropColumn('datos'));
    }

    public function down(): void
    {
        Schema::table('observaciones_institucionales', fn (Blueprint $table) => $table->json('datos')->nullable());
        DB::statement('UPDATE observaciones_institucionales o SET datos = v.datos FROM versiones_pendientes_institucionales v WHERE v.id = o.version_id');
        DB::statement('ALTER TABLE observaciones_institucionales ALTER COLUMN datos SET NOT NULL');
        Schema::table('observaciones_institucionales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('version_id');
            $table->dropIndex('observaciones_pendientes_cm_id_index');
        });
        Schema::dropIfExists('versiones_pendientes_institucionales');
    }
};
