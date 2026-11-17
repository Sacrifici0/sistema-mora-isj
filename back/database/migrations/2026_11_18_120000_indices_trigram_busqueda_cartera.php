<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Índices trigram para la búsqueda `q` de Cartera (ILIKE '%…%'). */
return new class extends Migration
{
    private const COLUMNAS = [
        'padrones' => ['cm', 'numero_padron', 'matricula'],
        'contribuyentes' => ['codigo_contribuyente', 'nombre', 'documento'],
    ];

    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        foreach (self::COLUMNAS as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                DB::statement("CREATE INDEX IF NOT EXISTS {$tabla}_{$columna}_trgm ON {$tabla} USING gin ({$columna} gin_trgm_ops)");
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                DB::statement("DROP INDEX IF EXISTS {$tabla}_{$columna}_trgm");
            }
        }
    }
};
