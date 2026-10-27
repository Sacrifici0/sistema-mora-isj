<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importaciones_institucionales', function (Blueprint $table) {
            $table->unsignedInteger('limite')->nullable()->default(null)->change();
        });
        Schema::table('ejecuciones_sincronizacion', function (Blueprint $table) {
            $table->boolean('parcial')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('ejecuciones_sincronizacion', function (Blueprint $table) {
            $table->dropColumn('parcial');
        });
        // Las importaciones completas conservan su límite nulo como dato histórico.
    }
};
