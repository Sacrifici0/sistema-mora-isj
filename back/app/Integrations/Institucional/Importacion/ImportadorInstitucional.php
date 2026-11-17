<?php

declare(strict_types=1);

namespace App\Integrations\Institucional\Importacion;

/**
 * Costura entre el orquestador de la sincronización (GM-44) y la ingesta de
 * cada endpoint (GM-14, GM-15). El orquestador lee las páginas, deduplica,
 * compara hashes, registra errores y lleva `registros_origen`; el importador
 * es la única pieza que escribe en contribuyentes, padrones, deudas y demás.
 *
 * Los importadores se registran, en orden, en config/sincronizacion.php.
 */
interface ImportadorInstitucional
{
    /** Clave de EndpointsInstitucionales::CATALOGO, por ejemplo 'sucive/facturas/pendientes'. */
    public function endpoint(): string;

    /** Nombre de la fuente en la tabla `fuentes`: 'Geo Tributo' o 'SUCIVE'. */
    public function fuente(): string;

    /**
     * Parámetros fijos del endpoint, por ejemplo la ventana de fechas de canceladas.
     *
     * @return array<string, scalar>
     */
    public function filtros(): array;

    /**
     * Clave natural del registro dentro de (fuente, endpoint): hoy el CM, y en
     * canceladas 'CM|NUMERO_COBRO'.
     *
     * @param  array<string, mixed>  $fila
     *
     * @throws RegistroInvalido si la fila no trae los datos de la clave.
     */
    public function clave(array $fila): string;

    /**
     * Normaliza y valida. El hash que evita reaplicar sale de este resultado.
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     *
     * @throws RegistroInvalido con un mensaje en español si la fila no sirve.
     */
    public function normalizar(array $fila): array;

    /**
     * Crea o actualiza las entidades del sistema. Corre dentro de la
     * transacción de la página; si lanza, solo se revierte este registro.
     *
     * @param  array<string, mixed>  $normalizado
     */
    public function aplicar(array $normalizado): ResultadoAplicacion;
}
