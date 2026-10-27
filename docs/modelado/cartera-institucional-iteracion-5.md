# Sprint 2 — Iteración 5: validación integral de pendientes y Cartera

Fecha: 27/10/2026. Resultado: circuito de pendientes validado con la API de pruebas,
documentos ficticios y fallos controlados. Las pruebas no certifican identidades reales.

## Alcance y entorno

- API institucional real de pruebas, con `INSTITUCIONAL_DOCUMENTOS_FICTICIOS=true`.
- Máximo de 100 pendientes por origen y ejecución; sin recorrer otras páginas.
- Laravel, PostgreSQL, trabajador `institucional`, Reverb y navegador autenticado.
- Fallos, cambios de importes y recuperación de ejecuciones vencidas: base aislada
  `mora_test` con HTTP simulado. No se alteraron registros de negocio locales para
  fabricar esos casos.
- Las consultas de contraste local fueron de solo lectura. Se conservan aquí
  resultados agregados, sin documentos, nombres, teléfonos ni respuestas originales.

## Nuevas pruebas reproducibles

`back/tests/Feature/CircuitoInstitucionalTest.php` integra el inicio HTTP, rechazo de
inicio duplicado, cola real de base de datos consumida por `queue:work --once`,
importador, eventos, lectura de Cartera, incidencias y auditoría.

Realiza tres ejecuciones simuladas consecutivas:

1. Guarda dos padrones GeoPagos y uno SUCIVE, con el mismo CM entre fuentes y una
   persona pendiente. Verifica varias clasificaciones, decimales, fechas y nulos.
2. Cambia importe y tributos de una deuda, omite otro padrón y recibe una página
   SUCIVE vacía. Verifica actualización de clasificación, conservación de IDs,
   permanencia de deudas omitidas y suma exacta del resumen.
3. Recibe HTTP 500 de GeoPagos y éxito SUCIVE, que completa la identidad pendiente.
   Conserva la deuda del origen fallido y el contacto local. Comprueba resultado
   parcial explícito, versiones consecutivas y auditoría de inicio/finalización.

`SincronizacionTiempoRealTest` incorpora recuperación de una ejecución `en_curso`
vencida: un origen ya confirmó una deuda, pero todavía no publicó su resultado;
el otro tiene una importación abierta. La recuperación conserva la deuda y los
contadores confirmados, cierra la importación abierta, es idempotente y permite
otro inicio. Una entrega tardía del trabajo no vuelve a consultar al proveedor.

La suite existente cubre además timeout HTTP, errores sanitizados, rollback de
página, redirecciones, límite de 100, revocación de permisos, fallos de broadcasting,
documentos inválidos, reglas múltiples y respuestas/eventos fuera de orden.

## Ejecuciones contra la API de pruebas

Línea de base: 200 deudas, 200 padrones y 48 vínculos pendientes. Última ejecución: #5.

| Ejecución | Origen | Recibidos | Procesados | Creados | Actualizados | Sin cambios | Con incidencias |
| --- | --- | --- | --- | --- | --- | --- | --- |
| #6 | GeoPagos | 100 | 100 | 1 | 0 | 99 | 0 |
| #6 | SUCIVE | 100 | 100 | 0 | 0 | 100 | 51 |
| #7 | GeoPagos | 100 | 100 | 0 | 0 | 100 | 0 |
| #7 | SUCIVE | 100 | 100 | 0 | 0 | 100 | 51 |

La primera página GeoPagos cambió desde la ejecución #5: ingresó un padrón y otro
quedó fuera de la muestra. Resultado final: **201 deudas y 201 padrones**.

- Se conservaron los 200 IDs originales, contrastados mediante huella del conjunto.
- El padrón fuera de la nueva muestra conserva su deuda pendiente.
- Cero claves duplicadas `(padron_id, fuente_id)`.
- La segunda ejecución idéntica no creó ni actualizó entidades de negocio.
- El campo de última consulta y las observaciones sí se renuevan, como corresponde.

## Contraste de datos

Se compararon las respuestas de la ejecución #7, preservadas en las observaciones,
contra las proyecciones guardadas: **2.500 comparaciones, cero diferencias**.

- GeoPagos: 100 filas, 1.200 comparaciones.
- SUCIVE: 100 filas, 1.300 comparaciones.
- Campos: importe exacto, vencimientos, convenio, tributos, años, atributos de padrón
  disponibles y documento normalizado/persona vinculada.
- Los importes se contrastaron con aritmética decimal, sin `float`.
- Las discrepancias de nombre se revisaron separadamente, porque deliberadamente
  se conserva el nombre local en lugar de sobrescribirlo.

Desde el navegador se recorrió la API de Cartera: **201 filas y 201 IDs distintos**.
Se contrastaron ocho detalles representativos de las combinaciones origen/tipo
presentes: importes, fechas, tributos y clasificaciones del listado frente al
detalle y su observación original, sin diferencias.

En la muestra GeoPagos de #7: 32 Concesiones, 36 CIU, 4 CIR y 2 Impuesto Ley 12.700.
Los 26 restantes son CNV/FER. SUCIVE contiene CNV/PAT. Esos tipos no se asignan a
clases inventadas: Convenios espera su consulta específica y FER/PAT no tienen una
regla definida en la política aportada. Las clasificaciones múltiples se verifican
con casos sintéticos de la suite, ya que esta muestra no aporta todas las combinaciones.

## Revisión de incidencias

- **48 documentos ausentes en SUCIVE:** también falta el nombre en esas respuestas.
  La ausencia se comprobó en el contenido original recibido; no es un rechazo por
  dígito verificador ni una pérdida durante la importación.
- **3 nombres discrepantes para documentos vinculados:** no se explican únicamente
  por mayúsculas o espacios. Se mantiene el nombre local y la observación del origen.
- GeoPagos no presenta incidencias en las dos ejecuciones nuevas.

Las 51 observaciones de SUCIVE siguen disponibles para revisión; no se resuelven
mediante nombres fabricados ni reasignación automática de titularidad.

## Navegador, cola y WebSocket

### Ejecución #6: cierre de pestaña y reanudación del trabajador

1. Se detuvo temporalmente `worker-institucional` sin ejecuciones activas.
2. Se inició desde la pantalla: quedó en cola y se deshabilitó el inicio duplicado.
3. Se cerró la pestaña y se abrió otra en la misma sesión. Recuperó la ejecución
   persistida y mantuvo el botón bloqueado.
4. Se levantó el trabajador. El navegador recibió ocho eventos reales de Reverb,
   versiones 2 a 9, hasta el resultado final con incidencias.
5. Entre la suscripción inicial y el final hubo **cero GET de seguimiento**.

### Ejecución #7: resultado mientras Reverb no estaba disponible

1. Se detuvo temporalmente Reverb y se inició otra ejecución desde la interfaz.
2. El trabajador finalizó y persistió sus resultados aunque no pudo publicarlos.
3. Se levantó Reverb. El cliente reintentó automáticamente hasta recuperar la
   conexión, autorizó el canal privado y efectuó **un único GET de recuperación**.
4. La pantalla pasó del estado encolado al resultado final sin repetir la importación.
   Durante esa ejecución se observó un POST de inicio, ningún evento recibido y
   ese único GET posterior. No hubo polling HTTP.

La reconexión usa los tiempos de reintento del cliente: no es instantánea tras
restaurar el servicio. La lectura manual sigue disponible durante la desconexión.
Ambos servicios se dejaron levantados al terminar.

## Criterios de aceptación

| Criterio | Evidencia | Resultado |
| --- | --- | --- |
| Importación acotada por origen | #6/#7 y pruebas del cliente | Cumplido |
| Correspondencia API/persistencia/Cartera | 2.500 comparaciones y ocho detalles REST | Cumplido |
| Reimportación sin duplicados | IDs preservados; #7 sin cambios | Cumplido |
| Ausencia de la muestra no cancela | Caso real #6 y prueba integrada | Cumplido |
| Cambios actualizan la deuda y su clase | Prueba integrada de importe/tributos | Cumplido |
| Incidencias trazables | 48 ausencias y 3 discrepancias revisadas | Cumplido |
| Proceso independiente del navegador | Cierre/reapertura de pestaña en #6 | Cumplido |
| Seguimiento sin polling | Eventos #6 y recuperación única #7 | Cumplido |
| Fallos por origen y del trabajador | Pruebas integradas y de recuperación | Cumplido |
| Permisos y protección de datos en eventos | Suite REST/canal privado | Cumplido |

## Comprobaciones automatizadas

- Backend completo: **153 pruebas, 1.087 aserciones aprobadas**.
- Frontend: **14 pruebas aprobadas**.
- Pint: comprobación de los archivos de prueba nuevos/modificados.

```sh
docker compose exec -T api php artisan test
docker compose exec -T front npm test
docker compose exec -T api php artisan test --filter="CircuitoInstitucionalTest|SincronizacionTiempoRealTest"
```

No fue necesario modificar reglas de producción para completar estos escenarios.
La entrega añade pruebas de regresión y esta evidencia de aceptación. La conciliación
de canceladas y el cálculo de segmentos de mora requieren sus propias implementaciones.
