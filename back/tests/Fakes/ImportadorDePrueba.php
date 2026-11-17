<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Integrations\Institucional\Importacion\ImportadorInstitucional;
use App\Integrations\Institucional\Importacion\RegistroInvalido;
use App\Integrations\Institucional\Importacion\ResultadoAplicacion;
use RuntimeException;

/**
 * Importador de facturas/pendientes que no escribe en la cartera: guarda en
 * memoria las filas aplicadas para que las pruebas las inspeccionen.
 */
class ImportadorDePrueba implements ImportadorInstitucional
{
    /** @var array<string, array<string, mixed>> */
    public static array $aplicados = [];

    public static int $llamadasAplicar = 0;

    public static function reiniciar(): void
    {
        self::$aplicados = [];
        self::$llamadasAplicar = 0;
    }

    public function endpoint(): string
    {
        return 'facturas/pendientes';
    }

    public function fuente(): string
    {
        return 'Geo Tributo';
    }

    public function filtros(): array
    {
        return ['convenio' => 'NO'];
    }

    public function clave(array $fila): string
    {
        if (! isset($fila['CM'])) {
            throw new RegistroInvalido('El registro no tiene CM.');
        }

        return (string) $fila['CM'];
    }

    public function normalizar(array $fila): array
    {
        if (($fila['IMPORTE'] ?? 0) < 0) {
            throw new RegistroInvalido('El importe no puede ser negativo.');
        }

        return ['cm' => (string) $fila['CM'], 'importe' => (float) ($fila['IMPORTE'] ?? 0), 'falla' => (bool) ($fila['FALLA'] ?? false)];
    }

    public function aplicar(array $normalizado): ResultadoAplicacion
    {
        self::$llamadasAplicar++;

        if ($normalizado['falla']) {
            throw new RuntimeException('Fallo interno con datos sensibles del CM '.$normalizado['cm']);
        }

        $creado = ! isset(self::$aplicados[$normalizado['cm']]);
        self::$aplicados[$normalizado['cm']] = $normalizado;

        return $creado ? ResultadoAplicacion::creado('deuda', 1) : ResultadoAplicacion::actualizado('deuda', 1);
    }
}
