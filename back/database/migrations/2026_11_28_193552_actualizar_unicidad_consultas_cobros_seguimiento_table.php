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
                $table->dropUnique(
                    'consulta_cobros_seguimiento_cortes_unique'
                );

                $table->unique(
                    [
                        'corte_desde_id',
                        'corte_hasta_id',
                        'version_criterio_temporal',
                    ],
                    'consulta_cobros_seguimiento_cortes_version_unique'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'consultas_cobros_seguimiento',
            function (Blueprint $table) {
                $table->dropUnique(
                    'consulta_cobros_seguimiento_cortes_version_unique'
                );

                $table->unique(
                    [
                        'corte_desde_id',
                        'corte_hasta_id',
                    ],
                    'consulta_cobros_seguimiento_cortes_unique'
                );
            }
        );
    }
};