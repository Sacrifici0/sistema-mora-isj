<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use Illuminate\Support\Facades\DB;

final class VersionesPendiente
{
    public static function guardar(int $fuenteId, string $endpoint, ?string $cm, string $json): int
    {
        $datos = JsonInstitucional::canonicalizar($json);
        $clave = ['fuente_id' => $fuenteId, 'endpoint' => $endpoint, 'cm' => $cm, 'hash' => hash('sha256', $datos)];
        $version = [...$clave, 'datos' => $datos];
        // Sin CM no hay una identidad segura para agrupar distintas observaciones.
        if ($cm === null) {
            return DB::table('versiones_pendientes_institucionales')->insertGetId($version);
        }
        DB::table('versiones_pendientes_institucionales')->insertOrIgnore($version);
        $existente = DB::table('versiones_pendientes_institucionales')->where($clave)->first();
        if ($existente === null || $existente->datos !== $datos) {
            throw new \UnexpectedValueException('No se pudo verificar la integridad de la versión institucional.');
        }

        return $existente->id;
    }
}
