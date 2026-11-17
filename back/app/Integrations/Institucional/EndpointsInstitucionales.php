<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\Fuente;
final class EndpointsInstitucionales
{
    public const CATALOGO = [
        'contribuyentes-geopagos' => ['nombre' => 'Contribuyentes', 'origen' => Fuente::GEO_TRIBUTO, 'requiere_fechas' => false],
        'facturas/canceladas' => ['nombre' => 'Facturas canceladas', 'origen' => Fuente::GEO_TRIBUTO, 'requiere_fechas' => true],
        'facturas/pendientes' => ['nombre' => 'Facturas pendientes', 'origen' => Fuente::GEO_TRIBUTO, 'requiere_fechas' => false],
        'sucive/contribuyentes' => ['nombre' => 'Contribuyentes', 'origen' => 'SUCIVE', 'requiere_fechas' => false],
        'sucive/facturas/canceladas' => ['nombre' => 'Facturas canceladas', 'origen' => 'SUCIVE', 'requiere_fechas' => true],
        'sucive/facturas/pendientes' => ['nombre' => 'Facturas pendientes', 'origen' => 'SUCIVE', 'requiere_fechas' => false],
    ];
}
