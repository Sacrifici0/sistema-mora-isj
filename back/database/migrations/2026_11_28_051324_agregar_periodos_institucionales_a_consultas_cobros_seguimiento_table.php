<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'consultas_cobros_seguimiento',
            function (Blueprint $table) {
                $table->jsonb(
                    'periodos_institucionales'
                )->nullable();

                $table->unsignedSmallInteger(
                    'version_criterio_temporal'
                )->default(1);
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'consultas_cobros_seguimiento',
            function (Blueprint $table) {
                $table->dropColumn([
                    'periodos_institucionales',
                    'version_criterio_temporal',
                ]);
            }
        );
    }
};