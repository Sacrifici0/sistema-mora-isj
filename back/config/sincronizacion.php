<?php

return [

    // Valor inicial de la migración; luego manda programacion_mensual en la base.
    'mensual' => (bool) env('SINCRONIZACION_MENSUAL', false),

    /*
    | Ejecución automática diaria (INT-03). La hora es de Montevideo. Requiere
    | los servicios `worker` y `scheduler` levantados.
    */
    'automatica' => (bool) env('SINCRONIZACION_AUTOMATICA', false),

    'hora' => env('SINCRONIZACION_HORA', '03:00'),

    'zona_horaria' => env('SINCRONIZACION_ZONA_HORARIA', 'America/Montevideo'),

    /*
    | Importadores, en el orden en que se ejecutan: primero contribuyentes,
    | después pendientes y por último canceladas. Cada uno implementa
    | App\Integrations\Institucional\Importacion\ImportadorInstitucional.
    */
    'importadores' => [
        //
    ],

];
