# Cortes de seguimiento sobre muestras de padrones

**Estado:** implementado con criterios provisionales. Los indicadores no están validados con el cliente (ALC-02).

## Para qué sirve

Permite tomar un grupo fijo de padrones y comparar su situación entre dos fechas, por ejemplo enero contra abril, para analizar el resultado de las medidas adoptadas.

## Por qué hay que guardar cada corte

`facturas/pendientes` entrega solo la foto del momento y `MoraActual` calcula la mora al consultar, con la fecha y las reglas de hoy. Lo que no se guarda en cada corte no se puede reconstruir. **La comparación empieza con el corte inicial de la muestra: los meses anteriores no se pueden recuperar.**

## Reglas

| Tema | Criterio |
| --- | --- |
| Unidad | Padrón (origen + CM). Una persona con dos padrones cuenta como dos unidades. |
| Muestra | Selección individual (hasta 1000) o todos los padrones cuya deuda tiene `fecha_primera_vencida` dentro de un rango. |
| Integrantes | Fijos desde la creación: un padrón nuevo dentro del rango no se agrega después. |
| Corte inicial | Se genera al crear la muestra y sirve de línea base. |
| Corte automático | 23:30 de Montevideo del último día del mes, para cada muestra activa según su periodicidad: mensual (cada mes) o cuatrimestral (abril, agosto y diciembre). Se elige al crear la muestra y se cambia con `gestionar_seguimiento`. |
| Corte manual | A pedido, con permiso `gestionar_seguimiento`. Se rechaza durante una sincronización. |
| Cuatrimestres | No se guardan aparte: son los cortes automáticos de abril, agosto y diciembre, que generan tanto las muestras mensuales como las cuatrimestrales. |
| Inmutabilidad | Sin rutas para editar o borrar cortes o integrantes. Archivar una muestra solo detiene sus cortes automáticos. |
| Datos personales | Nombre y CM se leen del padrón al mostrar. La decisión de pago conserva una copia del responsable, fecha, observaciones y referencia de evidencia de ese momento. |

El corte automático no usa `lastDayOfMonth()` del programador: calcula el día con la zona de la aplicación (UTC), y a las 23:30 de Montevideo allí ya es el mes siguiente, por lo que el cierre no correría. Si el programador está detenido al cierre, ese corte se pierde y su ausencia se ve en la serie de la muestra.

## Estado de observación

La ausencia en pendientes no da de baja una deuda, así que su importe queda congelado. Por eso cada fila del corte registra:

| Estado | Significado | ¿Suma a la deuda informada? |
| --- | --- | --- |
| `observada` | El CM aparece en la última importación completa de su fuente, aunque sea con incidencias. | Sí |
| `no_observada` | Hay importación completa y el CM no aparece. **No significa que esté regularizado.** | No |
| `sin_referencia` | Padrón local o fuente sin importación completa. | Sí |

Es completa una importación de pendientes con `parcial = false` y estado `ok` o `con_incidencias`.

## Confirmaciones manuales y revisiones

Además de la observación institucional, cada nuevo corte guarda el estado local de la deuda, si tiene una revisión abierta y la confirmación de pago vigente. La comparación muestra ambas situaciones: una ausencia no sustituye una decisión manual ni acredita por sí sola un pago.

- Una deuda confirmada se presenta como **Pagada — confirmación manual**, con responsable, fecha y evidencia.
- Una reaparición vuelve a revisión en los cortes nuevos. No borra el pago histórico ni cambia los cortes anteriores.
- Las reversiones posteriores tampoco alteran la copia histórica de una decisión.
- Los cortes anteriores a esta integración conservan esos campos vacíos; no se reconstruyen con información actual.
- Los cobros informados no se restan del saldo institucional. Los indicadores de pagos confirmados cuentan decisiones vigentes al corte, no dinero recaudado.

## Indicadores

- **Deuda informada:** suma de `importe_vencido`, sin los no observados. No es un total consolidado: puede incluir deuda compartida por convenios (DOM-07).
- **Segmento:** nivel común a todas las clasificaciones del padrón, o «sin segmento único» si discrepan.
- **Movimiento:** bajó, subió, sin cambios, dejó de observarse, reapareció o sin dato, comparando el importe de ambos cortes.
- **Gestiones del período:** `fecha_hora` posterior al primer corte y hasta el segundo inclusive, sobre cualquier deuda del padrón.
- **Efectividad por tipo de acción:** de los padrones que recibieron cada tipo de acción en el período, cuántos bajaron o subieron su deuda y la variación del importe (sin los no observados). Un padrón con varios tipos cuenta en cada uno; «sin gestiones» se muestra como referencia, no como grupo de control.
- **Cobros informados del período:** `fecha_cobro` posterior a la fecha del primer corte y hasta la del segundo inclusive. No equivalen a recaudación (PAG-03).

## Límites de la lectura

- Muestra qué cambió, no que una medida lo haya causado: no hay grupo de control. La separación entre padrones con y sin gestiones orienta, pero los grupos no son comparables por construcción.
- Los días de mora suben solos con el tiempo, y con ellos el segmento.
- La comparación avisa si cambiaron las reglas de mora entre cortes, si ambos usan la misma importación o si alguno se generó durante una sincronización.

## Pendiente de definir

- Validar indicadores y denominadores con el cliente (ALC-02).
- Si el rango de fechas debe aplicarse sobre otro campo además del inicio de la mora.
- Retención de los cortes (SEG-02).
- Reparto definitivo de permisos (USR-01).
- Exportación a Excel, diferida (ALC-03).
