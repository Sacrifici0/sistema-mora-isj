<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

final class EndpointsInstitucionales
{
    public const CATALOGO = [
        'contribuyentes-geopagos' => ['nombre' => 'Contribuyentes', 'origen' => 'GeoPagos', 'requiere_fechas' => false],
        'facturas/canceladas' => ['nombre' => 'Facturas canceladas', 'origen' => 'GeoPagos', 'requiere_fechas' => true],
        'facturas/pendientes' => ['nombre' => 'Facturas pendientes', 'origen' => 'GeoPagos', 'requiere_fechas' => false],
        'geopat/contribuyentes' => ['nombre' => 'Contribuyentes', 'origen' => 'GeoPat', 'requiere_fechas' => false],
        'geopat/facturas/canceladas' => ['nombre' => 'Facturas canceladas', 'origen' => 'GeoPat', 'requiere_fechas' => true],
        'geopat/facturas/pendientes' => ['nombre' => 'Facturas pendientes', 'origen' => 'GeoPat', 'requiere_fechas' => false],
    ];
}
