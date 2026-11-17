<?php

declare(strict_types=1);

require __DIR__.'/../../Support/PaginaPendientesSintetica.php';

use Tests\Support\PaginaPendientesSintetica;

$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($ruta === '/salud') {
    echo 'ok';

    return;
}
if (! in_array($ruta, ['/api/v1/utec/facturas/pendientes', '/api/v1/utec/sucive/facturas/pendientes'], true)) {
    http_response_code(404);
    exit('Solo se simulan pendientes.');
}
$config = json_decode(file_get_contents(getenv('VALIDACION_ESTADO')), true, flags: JSON_THROW_ON_ERROR);
$pagina = (int) ($_GET['page'] ?? 0);
$cantidad = (int) ($_GET['per_page'] ?? 0);
if ($pagina < 1 || $cantidad < 1 || $cantidad > 1000 || ($_GET['include_total'] ?? '') !== 'true') {
    http_response_code(422);
    exit('Paginación inválida.');
}
$origen = str_contains($ruta, '/sucive/') ? 'SUCIVE' : 'Geo Tributo';
file_put_contents(getenv('VALIDACION_PETICIONES'), json_encode(['origen' => $origen, 'pagina' => $pagina])."\n", FILE_APPEND | LOCK_EX);
if (($config['fallo_origen'] ?? null) === $origen && $pagina === ($config['fallo_pagina'] ?? 2)) {
    if (($config['fallo'] ?? '') === 'interrupcion') {
        // El padre mata al worker mientras espera esta respuesta, después del commit anterior.
        file_put_contents(getenv('VALIDACION_BARRERA'), 'lista');
        $limite = microtime(true) + 60;
        while (! is_file(getenv('VALIDACION_BARRERA').'.liberar') && microtime(true) < $limite) {
            usleep(50000);
        }
    } elseif (($config['fallo'] ?? '') === 'json') {
        header('Content-Type: application/json');
        exit('{inválido');
    } else {
        http_response_code(401);
        exit('Fallo simulado.');
    }
}
header('Content-Type: application/json');
echo json_encode(PaginaPendientesSintetica::crear($config['cantidad'], $pagina, $cantidad, $config['escenario']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
