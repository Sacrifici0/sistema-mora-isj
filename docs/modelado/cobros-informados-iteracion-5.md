# Cobros informados — Iteración 5: aceptación integrada

## Resultado

Validación técnica completada el **27/10/2026**: importación desde Sincronización,
cola real, progreso por WebSocket, lectura en Cartera y contribuyentes,
reimportación y conservación de deudas. Se realizó la carga acordada de treinta
días completos: **[2026-09-27, 2026-10-27)**, ambos orígenes.

La cobertura de GeoPagos queda **incompleta por incidencias de origen**. La
aceptación del circuito no certifica un historial exhaustivo de pagos ni la
conciliación de saldos. Los rechazos se conservan para revisión.

## Carga real desde Sincronización

Se eligió «Últimos 30 días» y se inició la ejecución **#3**, con sesenta tareas
diarias, sin filtros de entidades. Terminó `con_incidencias`, versión 250.

| Resultado | GeoPagos | SUCIVE |
| --- | ---: | ---: |
| Páginas leídas | 39 | 30 |
| Filas recibidas | 16.146 | 0 |
| Asociaciones nuevas | 14.017 | 0 |
| Asociaciones existentes sin cambios | 868 | 0 |
| Asociaciones actualizadas | 0 | 0 |
| Filas rechazadas | 1.261 | 0 |

El total guardado pasó de 868 a **14.885 asociaciones**. Las 1.261 filas
rechazadas tienen el motivo «CM repetido en el período; no se eligió una fila
arbitrariamente». No se seleccionaron titulares ni se distribuyeron importes.
Los contadores de incidencias incluyen vínculos pendientes y rechazos, por lo
que no equivalen a cobros descartados.

## Coincidencias reales y lectura

Se encontraron **cuatro asociaciones** coincidentes con los padrones locales
78, 81, 82 y 90, todas con vínculo guardado. Sus endpoints de cobros devolvieron
HTTP 200, una asociación por padrón y `vinculacion_pendiente=false`.

En navegador, sin interceptaciones HTTP, se verificó el cobro del padrón 78:

- En Cartera, buscando su CM y abriendo «Ver detalle».
- En el contribuyente 68, desplegando los cobros del padrón.
- Ambas vistas mostraron la misma referencia, fecha e importe real.
- El detalle de deuda mostró separadamente «Última consulta de pendientes».

Esta evidencia reemplaza la limitación de la iteración 4, cuando la muestra de
siete días todavía no coincidía con ningún padrón local. No se insertaron
registros financieros sintéticos en la base operativa.

## Reimportación e integridad

La ejecución **#4** repitió el mismo rango desde el panel:

- GeoPagos: 39 páginas, 16.146 filas, **14.885 sin cambios**, 1.261 rechazadas,
  **cero creadas y cero actualizadas**.
- SUCIVE: treinta páginas vacías válidas.
- Los identificadores, claves de asociación, importes, horas y vínculos
  conservaron la misma huella antes y después de reimportar.
- La consulta agrupada por `(fuente_id, cm, numero_cobro, fecha_cobro)` no
  encontró asociaciones duplicadas tras la carga inicial.
- Las **201 deudas** conservaron exactamente la misma huella de todas sus
  columnas antes de la carga y después de ambas ejecuciones.

Huellas SHA-256, calculadas sobre JSON de filas ordenadas por `id`:

```text
Deudas completas:
3091cbbbae0c938a1beee07ae515740ddc314880f933677760ef37bfd8c9e917

Cobros: id, fuente_id, cm, numero_cobro, fecha_cobro,
importe_informado, hora_cobro, padron_id:
6a1834fe43031a4ec88c225fcf08d6673186da7d0fb87fd0e8ecc5a2aa471dd9
```

Las fechas de última consulta y las observaciones sí se renuevan al reimportar;
no forman parte de la segunda huella.

## Progreso, recuperación y cobertura

Durante la ejecución #4 se capturaron **1.500 fragmentos distintos**, seis por
versión, hasta la versión 250. La pantalla llegó a sesenta períodos procesados
con **cero GET de seguimiento**. Al recargar recuperó el resultado persistido.

Los escenarios de caída de Reverb, corte del trabajador, respuesta tardía y
reintento selectivo están cubiertos por la suite automatizada; la comprobación
real de desconexión y cierre de pestaña está documentada en la iteración 3.

Cobertura final:

| Origen | Desde | Hasta continuo exclusivo | Días pendientes |
| --- | --- | --- | ---: |
| GeoPagos | 27/09/2026 | Sin continuidad desde el inicio | 28 |
| SUCIVE | 27/09/2026 | 27/10/2026 | 0 |

Solo dos días de GeoPagos cumplen el criterio de incorporación completa. Las
respuestas vacías válidas de SUCIVE acreditan la consulta de esos días, no la
ausencia histórica de pagos. Al finalizar no quedaron ejecuciones activas.

## Regresión automatizada

Se agregó una prueba de aceptación que recorre POST de sincronización → cola
real → importador → endpoint de cobros → detalle de Cartera → contribuyente.
Repite la ejecución, verifica el mismo ID, importe decimal exacto, vínculo,
observaciones nuevas, cola vacía y deuda idéntica. La API institucional se simula
solo dentro de la base aislada de pruebas.

```sh
docker compose exec -T api php artisan test --filter="SincronizacionCobrosTest|CobrosPadronTest|ImportadorCobrosTest|ModeloCobrosInformadosTest"
```

Resultado: **26 pruebas, 224 aserciones aprobadas**. Pint aplicado a la prueba
modificada. La compilación y las pruebas frontend de la iteración 4 siguen siendo
la última evidencia de frontend; esta iteración no modifica su implementación.

## Pendientes externos al cierre técnico

- Revisar con el proveedor los CM repetidos antes de certificar cobertura
  completa de GeoPagos. Repetir la misma respuesta no resuelve esos rechazos.
- La conciliación automática necesita identidad y aplicación de movimientos
  garantizadas por el proveedor.
- El cierre del alcance institucional completo del Sprint 2 y la consulta CNV
  se tratan separadamente de esta aceptación de cobros.
