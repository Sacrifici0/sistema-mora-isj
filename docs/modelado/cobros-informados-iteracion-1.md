# Cobros informados — Iteración 1: contrato y modelo

## Alcance

Base de persistencia y validación para importar canceladas de GeoPagos y SUCIVE.
La información representa cobros informados por padrón, no facturas canceladas
individuales ni imputaciones contables. Pendientes sigue siendo la fuente del
saldo vencido. No se aplicará la regla de «todo lo anterior está pago».

Esta iteración entrega migración, proyección validada y pruebas del modelo. La
lectura paginada y el importador corresponden a la iteración 2; la ejecución desde
Sincronización y recuperación, a la 3; la visualización en Cartera, a la 4.

## Contrato revisado

Referencia principal: `docs/modelado/openapi-utec-geopagos.json`, versión 2.0.0,
y cliente/explorador existentes. El documento `api-institucional.md` conserva
pasajes de manuales anteriores que dicen «sin paginación»: para esta entrega
prevalecen los parámetros y metadatos del contrato v2.

| Origen | Endpoint relativo a `/api/v1/utec/` |
| --- | --- |
| GeoPagos | `facturas/canceladas` |
| SUCIVE | `sucive/facturas/canceladas` |

- `fecha_desde` incluida, `fecha_hasta` excluida, ambas obligatorias `AAAA-MM-DD`.
- `page`, `per_page` (máximo 1000) e `include_total`; recorrer hasta
  `meta.has_more=false`, validando continuidad y formato de las páginas.
- Filtros disponibles: `cm`, `numero_padron`, `localidad`, `nombre`, `documento`,
  `numero_cobro`; SUCIVE también admite `matricula`.
- La sincronización de cobertura consultará por fechas y paginación **sin filtros
  de personas o padrones**. Una consulta filtrada no acredita cobertura del día.
- Devuelve el último cobro de cada CM dentro del período, no todos los movimientos.
  Dividir por días reduce omisiones, pero no recupera varios cobros del mismo día.
- Un mismo cobro puede aparecer asociado a varios CM. Su importe corresponde a
  todas las líneas del cobro: no es el importe asignado a ese padrón.
- El manual documenta que SUCIVE excluye el CM 80; se conserva como limitación
  conocida, sin afirmar que no tiene cobros.
- `PERSONA` y `DOCUMENTO` son datos administrativos informados, no prueba de quién
  pagó. No modifican automáticamente titulares ni contactos locales.

### Campos y proyección

| Campo recibido | Representación local |
| --- | --- |
| `CM` | Texto numérico normalizado, sin conversión a entero de máquina |
| `NUMERO_COBRO` | Texto numérico normalizado; admite int64 y valores grandes |
| `FECHA_COBRO` | Fecha obligatoria y hora nullable, sin inventar medianoche |
| `IMPORTE_TOTAL` | Decimal exacto `numeric(20,2)`, nullable, permite negativos y cero |
| Otros campos | Registro completo en observaciones, incluidos desconocidos, vacíos y nulos |

GeoPagos tiene ejemplos con fecha y hora; el manual muestra solo fecha. Se admiten
ambas formas y se conserva la precisión recibida. SUCIVE ejemplifica fecha sola.
La hora no declara zona: no se transforma en un instante UTC. La fecha de cobro
no es fecha de vencimiento ni define el período de deuda pagado.

El importador deberá tokenizar números JSON como texto antes de decodificar, como
hace la importación de pendientes: ni identificadores ni importes pasarán por
`float`. `CobroInstitucional` rechaza floats ya decodificados y datos no
representables; nunca redondea para hacerlos entrar. La observación conserva la
representación recibida (incluidos ceros iniciales y decimales) y las incidencias.

## Identidad conservadora y cobros compartidos

La clave de una **asociación informada** es:

`(fuente_id, cm, numero_cobro, fecha_cobro)`

No se presume que `NUMERO_COBRO` sea globalmente único, ni siquiera entre años.
La fecha forma parte de la clave para no fusionar números reutilizados en días
distintos; la hora no, para que recibir precisión adicional no duplique la fila.
Los identificadores numéricos eliminan ceros iniciales en la proyección; el valor
original queda en la observación.

- Repetir una consulta o solapar períodos vuelve a encontrar la misma asociación.
- El mismo número/fecha en varios CM conserva **una asociación por CM**. No se
  reparte ni suma su importe como recaudación, tampoco se presupone que los
  importes repetidos acrediten pagos independientes.
- Un número igual en otro origen nunca se fusiona.
- Una fecha corregida podría crear otra clave: hasta confirmar la estabilidad
  del número, una coincidencia de origen/CM/número en otra fecha se conserva y
  se señala para revisión; no se elimina ni fusiona automáticamente.
- Si un número se reutiliza en el mismo CM y día, el contrato no permite distinguir
  los pagos. Este modelo deduplica información recibida, **no certifica identidad
  contable de movimientos**. La garantía requiere confirmación del proveedor.
- Si una relectura cambia importe u hora, se conserva la nueva observación y la
  anterior. La iteración 2 actualizará la proyección con la consulta posterior,
  registrando el cambio; contradicciones dentro de una misma consulta se tratarán
  como incidencias, sin elegir silenciosamente una fila.

## Tablas

### `importaciones_cobros`

Un intento de consulta de un origen y período. Conserva endpoint, parámetros,
usuario, modo de documentos ficticios, estado, resumen, error sanitizado y fechas
de inicio/fin. No tiene unicidad por período: los reintentos generan otro intento.
La base exige `fecha_hasta > fecha_desde`.

`provisional` identifica una consulta que incluye el día actual: no debe avanzar
la cobertura definitiva. Los estados y el coordinador de cobertura se implementan
en las iteraciones 2–3. Un intento incompleto, filtrado o con filas rechazadas no
podrá acreditarse como período completamente incorporado. Un período completo
acredita la respuesta del endpoint, no un historial exhaustivo de pagos.

### `cobros_informados`

Proyección de la asociación definida arriba, con fecha, hora, importe informado,
primera/última consulta y `padron_id` opcional. El vínculo se resolverá solamente
por `(fuente_id, CM)`, nunca por documento o número visible de padrón.

Si no existe el padrón, la asociación queda sin vincular: no crea contribuyentes,
padrones, facturas ni deudas. Una importación posterior podrá completar el vínculo
cuando exista exactamente el padrón de ese origen y CM. Eliminar un padrón no
elimina la información del cobro. No hay relación a una deuda o factura porque
el contrato no proporciona la imputación.

### `observaciones_cobros`

Una fila por posición y página del intento. Conserva datos completos, incidencias,
resultado, instante de consulta y vínculo opcional a la asociación. Una fila
inválida también se conserva aunque no pueda proyectarse. Reconsultar no borra
observaciones anteriores. Las posiciones son únicas dentro de intento/página.

No se reutiliza `pagos_informados`: esa tabla requiere fecha/hora e importe no
nulos y está orientada a facturas; tampoco dispone de identidad de padrón ni del
historial de observaciones requerido por este contrato.

## Reglas para las siguientes iteraciones

1. Importar desde Sincronización, con selección de origen y fechas; dividir el
   rango en ventanas diarias semiabiertas y recorrer todas las páginas.
2. Validar que cada fecha recibida pertenece al período consultado, y registrar
   anomalías antes de acreditar completitud.
3. Persistir cada página y su resultado de forma transaccional; completar un
   período solo después de procesar y validar la última página.
4. Preservar registros previos si la nueva respuesta está vacía o una fila deja
   de aparecer. Esa ausencia no demuestra anulación ni impago.
5. No restar importes, cambiar estados ni recalcular mora a partir de cobros.
   La mora sigue derivándose de las fechas informadas por pendientes.
6. En Cartera mostrar «Cobros informados», con origen y fecha de consulta, sin
   totales de recaudación ni afirmaciones de historial completo.

Pendientes de decisión antes de la carga histórica: fecha inicial y margen de
reconsulta. La conciliación de facturas, reversos y anulaciones necesita más
información del proveedor y está fuera de este circuito.

## Verificación reproducible

`ModeloCobrosInformadosTest` comprueba identificadores grandes, importes exactos,
nulos y negativos, precisión de fecha/hora, fechas inválidas, unicidad, asociaciones
compartidas entre CM, separación de fuentes, registros sin padrón, observaciones
repetidas y ausencia de modificaciones en deudas.

```sh
docker compose exec -T api php artisan test --filter=ModeloCobrosInformadosTest
```
