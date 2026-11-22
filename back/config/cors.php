<?php

// La SPA y la API se sirven desde el mismo origen: sin rutas CORS no se envía
// Access-Control-Allow-Origin y el navegador bloquea lecturas desde otros sitios.
return [
    'paths' => [],
];
