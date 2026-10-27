# Sprint 2 — Iteración 4: Cartera y documentos ficticios

Fecha: 27/10/2026.

## Identidad en el entorno de pruebas

El usuario confirmó que todos los documentos actuales de la API son ficticios,
estables entre consultas y corresponden siempre a la misma persona. Esta aclaración
actualiza el supuesto de cédulas reales de las iteraciones anteriores.

`INSTITUCIONAL_DOCUMENTOS_FICTICIOS` tiene valor predeterminado `false` y está activado
en el entorno local. Se normalizan puntos, guiones, espacios y el cero inicial de CI
de siete dígitos. En modo ficticio se omite únicamente el dígito verificador:
documentos vacíos, ceros y formatos inválidos siguen pendientes. No se generan documentos.

La columna existente `cedula_normalizada` funciona como clave normalizada también
en esta base de pruebas. Cada importación registra `documentos_ficticios` para
conservar la regla aplicada. La migración no reescribe observaciones ni identidades
históricas. Un cambio a datos reales requiere una base separada y modo estricto;
desactivar la opción no convierte los registros ficticios existentes en datos reales.

Se mantienen los controles de nombres discrepantes, documentos locales duplicados,
cambio de titular y coincidencias con padrones locales. La reimportación vincula
padrones pendientes sin crear otras deudas ni alterar contactos locales.

## Cartera

- Mantiene tabla, filtros, resumen, panel lateral y navegación a contribuyentes.
- Tolera personas pendientes y nombres/códigos ausentes; no genera enlaces a IDs nulos.
- Separa CM, número de padrón, matrícula y tipo informado por el origen.
- Expone códigos de tributos, años, primer/último vencimiento y última actualización.
- Distingue convenio informado por la fuente de convenios locales vigentes.
- Los importes viajan como cadenas decimales o `null`. La presentación conserva
  centésimos, signo y precisión; no asigna moneda no informada ni convierte nulos en cero.
- La ficha de contribuyente suma con centésimos enteros (`BigInt`). Un total desconocido
  no se completa con el importe vencido. La suma de vencidos usa solo valores conocidos.
- El resumen indica deudas sin importe y sin clasificación. Advierte el alcance parcial
  y la posible deuda compartida por convenios: no es un total consolidado validado.
- La falta de facturas se presenta como desglose no disponible, no como ausencia de deuda.
- Búsqueda por documento (incluida normalización), CM, nombre, código, número de padrón
  y matrícula. Filtros por origen, vínculo pendiente, sin clasificar y convenio informado.
- Los filtros de contacto y convenio locales mantienen su semántica explícita.
- Orden estable con ID como desempate e importes/días nulos al final.
- Fechas de vencimiento serializadas como fecha civil y presentadas sin desplazamiento
  por huso horario, con año de cuatro dígitos.

## Información institucional e incidencias

### Clasificación del deudor por política institucional

La tabla, el detalle y los filtros exponen `clasificaciones_deudor`, calculadas al
consultar los datos existentes. No requieren reimportación. Son independientes del
segmento de mora y no utilizan el catálogo ficticio del seed ni el campo singular
histórico `clase_deudor_id`.

| PADTIPO | Tributos | Clasificación |
| --- | --- | --- |
| CIU | 201, 301, 2401, 3101, 3801 | CIU |
| CIR | 101, 3802 | CIR |
| SEM | 35701, 801, 802 | Impuesto Ley 12.700 |
| FAC | Códigos numéricos distintos de 10206, 7502 y 7503 | Concesiones |
| FAC | 10206 | Instituciones Piscina Fraternidad |
| FAC | 7502, 7503 | Hogar estudiantil |

Fuente: «Política Gestión Morosidad simplificada — Alcance para Sistema Gestión
Morosidad UTEC». Convenios (`CNV`) queda pendiente de la consulta aparte indicada
en la política; no se deduce del indicador `CONVENIO`.

El usuario confirmó que una deuda con tributos de varias clases debe mostrar todas
las coincidencias. `FAC` + `8000,10206` muestra Concesiones y Piscina Fraternidad,
conservando una deuda y un importe. Los filtros usan existencia de códigos completos,
sin multiplicar filas ni sumas. No se reparten importes entre clases. Sin datos o
sin regla aplicable se muestra «Sin clasificación». Los códigos admiten separación
por comas, punto y coma o espacios; texto no numérico no se interpreta como un tributo.

Verificación: reglas simples y múltiples, códigos repetidos, excepciones FAC,
ausencias, tipos no previstos, coincidencias exactas y paridad entre listado,
detalle, filtros y resumen; 8 pruebas de Cartera/clasificación (105 aserciones).

El detalle carga la última observación de origen + CM, incluso si quedó pendiente,
e identifica fecha, endpoint, resultado, modo documental e incidencias. Expone
persona, documento, teléfono, correo, dirección, puerta y procedencia SUCIVE tal como
se recibieron, distinguiendo ausencia, nulo y vacío.

Los datos de contacto se muestran como información institucional no verificada.
No se promueven automáticamente a contactos operativos: pendientes puede traer
listas, contactos de convenio o datos de terceros. No se inventan canales ni se
sobrescriben correcciones locales. El enriquecimiento de esta entrega aprovecha
las observaciones persistidas de pendientes; no consulta otros endpoints.

Sincronización permite desplegar incidencias por ejecución mediante
`GET /api/sincronizacion/importaciones/{ejecucion}/incidencias`, con cuenta activa y
permiso `ver_sincronizacion`. Devuelve CM, origen, resultado y motivos; no expone
documentos ni contactos. La lectura ocurre al desplegar, sin polling. Cartera mantiene
su permiso `ver_cartera` para consultar el detalle institucional.

Los motivos documentales nuevos distinguen documento ausente, formato inválido y
verificador incorrecto. Las observaciones históricas conservan su descripción original.

## Verificación

- Suite backend completa: 150 pruebas aprobadas. Comprobaciones específicas de
  resumen nulo y filtro de importe cero incluidas en las pruebas del importador.
- Frontend: 14 pruebas aprobadas; compilación correcta; lint sin errores y cuatro
  advertencias preexistentes.
- Pruebas de transición estricto/ficticio, reimportación, unicidad entre orígenes,
  conservación de conflictos, filtros, decimales exactos, nulos, fechas, permisos e incidencias.
- Navegador: detalle sin contribuyente, total desconocido, búsqueda por documento,
  navegación a ficha, filtro de vínculos pendientes, incidencias desplegables y
  panel lateral a 390 px.

### Reimportación local con la API de pruebas

Antes: 200 deudas institucionales y 200 padrones, con 188 pendientes de vinculación.
Se ejecutó una sincronización desde la interfaz mediante el trabajador y Reverb:

| Origen | Recibidos/procesados | Creados | Actualizados | Sin cambios | Con incidencias |
| --- | --- | --- | --- | --- | --- |
| GeoPagos | 100 | 0 | 93 | 7 | 0 |
| SUCIVE | 100 | 0 | 47 | 53 | 51 |

Después: siguen existiendo 200 deudas y 200 padrones. Quedan 48 padrones sin persona
por documento ausente. Las otras tres incidencias son nombres diferentes para un
mismo documento; se conserva el nombre local y su trazabilidad.

Se aplicó la migración y se reinició el trabajador dedicado. La validación amplia
de la iteración 5 sigue siendo una etapa posterior; esta ejecución comprueba la
vinculación y la presentación con los datos ficticios actuales del proveedor.
