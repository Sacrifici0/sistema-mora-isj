# Cobros informados — Iteración 2: importación por períodos

## Uso desde el backend

```sh
docker compose exec -T api php artisan institucional:importar-cobros 2026-10-20 2026-10-27 --origen=ambos --por-pagina=100
```

`desde` está incluido y `hasta` está excluido: el ejemplo consulta del 20 al 26 de
octubre. Orígenes admitidos: `GeoPagos`, `SUCIVE`, `ambos`. Por página: 1–1000.
No se aceptan fechas inexistentes, intervalos vacíos ni días futuros. Hasta mañana
permite consultar hoy, que queda marcado como provisional en horario de Uruguay.

El comando muestra resultados por día y origen sin datos personales. Devuelve
código 0 cuando todos los intentos terminan `ok`, y 1 si hay errores o incidencias
que revisar. Un código 1 no implica que no se haya guardado información: revisar
los contadores y el estado de cada intento.

Se acordó comenzar con siete días de prueba y luego una carga de treinta días.
Las fechas se especifican explícitamente; no se presupone un histórico completo.
El panel de Sincronización y la continuación automática corresponden a la
iteración 3. Esta iteración no expone una ruta HTTP de importación.

## Circuito implementado

1. Validar argumentos antes de consultar o crear intentos.
2. Dividir el período en ventanas diarias; registrar un intento por día/origen.
3. Consultar todas las páginas con totales, sin filtros por persona o padrón.
4. Tokenizar números JSON como texto, preservando identificadores y decimales.
5. Validar página, tamaño, total, última página y `has_more`. Una respuesta vacía
   coherente es válida. Cambios de total o paginación inconsistente producen error.
6. Guardar observaciones de cada página en una transacción.
7. Al terminar la lectura del día, detectar CM repetidos entre todas las páginas,
   validar filas y pertenencia al período, y proyectar los registros aceptados.
8. Conservar resumen, resultado, incidencias y error sanitizado.

### Atomicidad y errores

Las páginas se conservan progresivamente, pero los cobros se proyectan en una
única transacción **después de completar la lectura del día**. Esto permite
detectar contradicciones entre páginas antes de elegir una fila. Es una precisión
del plan inicial de persistencia por página: las observaciones son por página;
la proyección es por día.

Si falla una página, las observaciones anteriores quedan como `recibida` y el
intento termina en `error`, sin proyectar el día incompleto. Un error no impide
consultar los otros días/orígenes. Un reintento crea otro intento y vuelve a leer
el día, conservando la trazabilidad del fallo anterior.

La escritura de proyecciones se serializa mediante bloqueo transaccional; no se
mantiene un bloqueo durante HTTP. Una consulta iniciada antes no pisa información
de otra consulta posterior. No se borran cobros ausentes de una nueva respuesta.
La recuperación de procesos interrumpidos y la coordinación de cobertura se
implementan en la iteración 3; `en_curso` no acredita completitud.

### Vinculación e incidencias

- Un cobro se vincula solo con el padrón del mismo origen y CM.
- Si no existe, se guarda sin vínculo y con incidencia. No se crea un padrón ni
  una persona a partir de los datos del cobro.
- Reconsultar después de importar el padrón completa el vínculo.
- Repetir una asociación no duplica el cobro. Cambios de importe/hora o vínculo
  actualizan la proyección y mantienen todas las observaciones anteriores.
- Un CM repetido en la ventana se rechaza en todas sus apariciones, incluso si
  el número de cobro coincide: las filas originales permanecen para revisión.
- Una fecha fuera del período o una fila no representable quedan rechazadas.
- El mismo número de cobro en otra fecha se conserva como otra asociación y se
  señala para revisión, sin fusionar fechas ni suponer un pago nuevo.
- Una incidencia de vinculación no equivale a fila rechazada: el cobro sí existe.
  Los resúmenes distinguen ambos casos para que la siguiente iteración determine
  qué períodos pueden considerarse incorporados.

## Prueba real inicial

Período `[2026-10-20, 2026-10-27)`, dos orígenes, siete días completos.

Primera ejecución con páginas de 1000:

- GeoPagos: **943 filas recibidas**, **868 asociaciones creadas**, **75 filas
  rechazadas** por CM repetido dentro de su ventana diaria.
- SUCIVE: siete respuestas vacías válidas, sin errores.
- Las 868 asociaciones están pendientes de vinculación: sus padrones no están
  en la muestra local de pendientes.
- Las 75 filas repetidas corresponden a 35 grupos CM/día. Ningún grupo contiene
  distintos números de cobro; en 34 grupos se observaron diferencias en PERSONA
  y DOCUMENTO. No se eligió un titular ni una fila arbitrariamente.
- Se contrastó la huella de todas las filas locales de `deudas` antes y después:
  **sin modificaciones**.

Segunda ejecución del mismo período, con páginas de 100 para probar recorrido real:

- GeoPagos: **14 páginas**, 943 filas, **868 sin cambios**, 75 rechazadas,
  **cero creadas y cero actualizadas**.
- SUCIVE: siete páginas vacías válidas.
- Todos los IDs de cobros se conservaron, sin nuevos duplicados ni errores HTTP.

Estas incidencias permanecen disponibles en `observaciones_cobros`. Los días con
filas rechazadas no deben interpretarse como incorporación completa. El resultado
vacío de SUCIVE corresponde a este período; no acredita ausencia histórica de pagos.

## Pruebas automatizadas

`ImportadorCobrosTest` cubre paginación, ventanas diarias, día provisional,
reimportación, cambios y vinculación posterior, precisión JSON, conservación de
deudas, fallos parciales, reintentos, respuestas vacías, CM repetidos entre páginas,
fechas fuera del período, redirecciones, paginación inconsistente y consultas
desactualizadas. `ModeloCobrosInformadosTest` conserva las pruebas del esquema.

```sh
docker compose exec -T api php artisan test --filter="ImportadorCobrosTest|ModeloCobrosInformadosTest"
```
