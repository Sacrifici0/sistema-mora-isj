<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\Fuente;
final class EndpointsInstitucionales
{
    public const CATALOGO = [
        'contribuyentes-geopagos' => ['nombre' => 'Contribuyentes', 'origen' => Fuente::GEO_TRIBUTO, 'requiere_fechas' => false],
        'facturas/pendientes' => ['nombre' => 'Facturas pendientes', 'origen' => Fuente::GEO_TRIBUTO, 'requiere_fechas' => false],
        'sucive/contribuyentes' => ['nombre' => 'Contribuyentes', 'origen' => 'SUCIVE', 'requiere_fechas' => false],
        'sucive/facturas/pendientes' => ['nombre' => 'Facturas pendientes', 'origen' => 'SUCIVE', 'requiere_fechas' => false],
    ];
}
