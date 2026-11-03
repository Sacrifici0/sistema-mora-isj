<?php

namespace App\Services\Cartera;

use App\Models\ClaseDeudor;
use Illuminate\Database\Eloquent\Builder;

/** Reglas vigentes administradas en Configuración. */
class ClasificacionDeudor
{
    public static function catalogo(): array
    {
        return ClaseDeudor::where('estado', 'activo')->whereNotNull('modo_codigos')->orderBy('id')->get()
            ->map(fn ($clase) => ['id' => $clase->id, 'codigo' => $clase->codigo ?? 'id:'.$clase->id, 'nombre' => $clase->nombre])->all();
    }

    public static function normalizar(?string $tributos): array
    {
        $codigos = [];
        foreach (preg_split('/[,;\s]+/', trim($tributos ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $valor) {
            if (preg_match('/^[0-9]+$/D', $valor)) {
                $codigos[] = ltrim($valor, '0') ?: '0';
            }
        }

        return array_values(array_unique($codigos));
    }

    /** Consulta directa para consumidores que no proyectan una deuda. */
    public static function clasificar(?string $tipo, ?string $tributos): array
    {
        $codigos = self::normalizar($tributos);

        return ClaseDeudor::where('estado', 'activo')->whereNotNull('modo_codigos')
            ->where('pad_tipo', mb_strtoupper(trim($tipo ?? '')))->orderBy('id')->get()
            ->filter(fn ($clase) => ($clase->modo_codigos === 'excluye'
                ? array_diff($codigos, $clase->codigos) : array_intersect($codigos, $clase->codigos)) !== [])
            ->map(fn ($clase) => ['codigo' => $clase->codigo ?? 'id:'.$clase->id, 'nombre' => $clase->nombre])->values()->all();
    }

    /** Los alias son internos y fijos, nunca proceden de parámetros HTTP. */
    public static function coincidenciasSql(): string
    {
        return "SELECT DISTINCT COALESCE(NULLIF(LTRIM(t.codigo, '0'), ''), '0') AS codigo
            FROM regexp_split_to_table(COALESCE(deudas.tributos_informados, ''), '[,;\\s]+') t(codigo)
            WHERE t.codigo ~ '^[0-9]+$'
              AND CASE WHEN c.modo_codigos = 'excluye'
                  THEN NOT jsonb_exists(c.codigos, COALESCE(NULLIF(LTRIM(t.codigo, '0'), ''), '0'))
                  ELSE jsonb_exists(c.codigos, COALESCE(NULLIF(LTRIM(t.codigo, '0'), ''), '0')) END";
    }

    public static function clasesSql(): string
    {
        $coincidencias = self::coincidenciasSql();

        return "SELECT c.*,
                (SELECT jsonb_agg(codigo ORDER BY codigo) FROM ($coincidencias) codigos) AS codigos_coincidentes
            FROM clases_deudor c
            WHERE c.estado = 'activo' AND c.modo_codigos IS NOT NULL
              AND c.pad_tipo = (SELECT UPPER(TRIM(p.pad_tipo)) FROM padrones p WHERE p.id = deudas.padron_id)
              AND EXISTS ($coincidencias)";
    }

    public static function filtrar(Builder $query, string $codigo): void
    {
        $query->whereRaw('EXISTS (SELECT 1 FROM ('.self::clasesSql().") c
            WHERE COALESCE(c.codigo, 'id:' || c.id::text) = ?)", [$codigo]);
    }
}
