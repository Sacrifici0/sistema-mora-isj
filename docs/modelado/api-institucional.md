# Referencia de la API institucional (UTEC GeoPagos)

Referencia de los endpoints que la Intendencia expone para el proyecto. Sirve de base para el modelado de datos y para el caso de uso [Sincronizar la cartera con la API institucional](casos-de-uso.md).

## Fuente y estado del documento

- **Fuentes** (todas publicadas por la Intendencia):
  - Especificacion OpenAPI 3.0.3, version `1.1.0`, obtenida el 23/09/2026 de `https://servicios.sanjose.gub.uy/utec_geopagos_service/docs/openapi.json`. Copia local: [openapi-utec-geopagos.json](openapi-utec-geopagos.json).
  - *API UTEC GeoPagos, Manual de uso e integracion* (11 pags., `/docs/Manual.pdf`): cubre los 3 endpoints de GeoPagos.
  - *API UTEC GeoPat, Adjunto al manual* (6 pags., `/docs/Anexo_1.pdf`): cubre los 3 endpoints de GeoPat, hoy SUCIVE.
- **Alcance:** la referencia del contrato procede de esos tres documentos. Los ejemplos son ficticios. Se documentaron pruebas sin datos autenticados el 24/09/2026 (ver seccion correspondiente); **no se verificaron respuestas con datos autenticados**, volumen, formatos reales ni tiempos de las consultas exitosas.
- **Discrepancias entre fuentes:** en algunos puntos el manual y el spec no coinciden (ver [Discrepancias a verificar](#discrepancias-a-verificar)). Donde hay conflicto, este documento lo indica en lugar de elegir una version.
- Los apartados marcados como **Observacion** son interpretaciones a validar con el cliente, no requisitos.

**Seguimiento:** las verificaciones de integracion y los limites para el desarrollo
se mantienen en el [registro central](../definiciones-pendientes.md), especialmente
`DOM-01` a `DOM-07`, `INT-01` a `INT-09`, `PAG-01` a `PAG-04` y `CNV-01`.
La existencia de esta referencia no acredita que todos los casos de uso puedan
implementarse con los datos actuales.

## Version 2.0.0 (20/10/2026)

La Intendencia publico la version `2.0.0` del contrato en respuesta a los tiempos de espera agotados. La copia local [openapi-utec-geopagos.json](openapi-utec-geopagos.json) se actualizo el 20/10/2026. Cambios:

- **Paginado en los seis endpoints:** `page` (desde 1, por defecto 1), `per_page` (por defecto 100, maximo 1000) e `include_total` (por defecto `true`; con `0`, `meta.total` y `meta.last_page` vuelven en `null` y la consulta es mas liviana). `meta` informa `total`, `current_page`, `per_page`, `last_page`, `from`, `to`, `has_more` y `parameters`. Para recorrer un endpoint se aumenta `page` hasta que `meta.has_more` sea `false`.
- **Filtros combinables:** `cm`, `numero_padron`, `nombre`, `localidad`, `tipo_padron`, `documento`, `numero_cobro` (solo cobros) y `convenio` (`SI`/`NO`, solo pendientes). Los endpoints de SUCIVE agregan `matricula`. `nombre` y `localidad` buscan por coincidencia parcial.
- **GeoPat pasa a llamarse SUCIVE:** las rutas `geopat/*` son ahora `sucive/*` (patentes, multas y demas tributos de SUCIVE). Las respuestas de SUCIVE agregan el campo `MATRICULA`.
- **El `CM` no se comparte entre GeoPagos y SUCIVE** (confirmado por la Intendencia el 20/10/2026): el mismo numero puede identificar padrones distintos en cada origen. No se debe usar un `CM` de un origen para buscar en el otro. En el sistema, el padron se identifica por `(fuente_id, cm)`.

El sistema usa `page=1&per_page=1` en la prueba de conexion y en la pagina de pruebas, y toma la cantidad de `meta.total`. La lectura completa se hace con `ClienteInstitucional::paginas()`, de a 1000 registros y con `include_total=0`.

## Datos generales

**Verificación posterior (26/10/2026):** los seis endpoints respondieron con datos
autenticados y paginación válida en consultas acotadas. Se verificó también el
explorador de la aplicación. Ver [evidencia y límites de la prueba](../reuniones/demo-api-institucional.md).
Las secciones históricas que indican ausencia de paginación o pruebas autenticadas
corresponden al contrato y relevamiento anteriores a estas actualizaciones.

| Item | Valor |
| :--- | :--- |
| URL base | `https://servicios.sanjose.gub.uy/utec_geopagos_service` |
| Prefijo de los endpoints | `/api/v1/utec` |
| Metodo | Todos los endpoints son `GET` (solo lectura) |
| Formato de respuesta | JSON |
| Autenticacion | HTTP Basic (usuario y contrasena entregados por la IMSJ). No hay llamada de login ni token: las credenciales acompanan **cada** solicitud. |
| Cabeceras | `Authorization: Basic <base64(usuario:clave)>` (lo arma el cliente HTTP) y `Accept: application/json`. Sin cuerpo: los parametros van en la URL. |
| Fuente de los datos | Bases institucionales tributaria, de personas y de transacciones. La API solo consulta y devuelve; no crea, modifica ni elimina. |
| Documentacion interactiva | La URL base abre una vista Swagger. El manual (`/docs/Manual.pdf`) y el Anexo 1 GeoPat, hoy SUCIVE (`/docs/Anexo_1.pdf`) estan enlazados desde ese portal. |

La API expone dos origenes de datos, con consultas equivalentes para cada uno:

- **GeoPagos:** padrones con contribuyente registrado en Personas y datos de GeoPagos.
- **SUCIVE:** padrones activos de SUCIVE (ver [Anexo 1](https://servicios.sanjose.gub.uy/utec_geopagos_service/docs/Anexo_1.pdf)).

## Resumen de endpoints

| # | Origen | Endpoint | Parametros | Devuelve |
| :-: | :--- | :--- | :--- | :--- |
| 1 | GeoPagos | `/api/v1/utec/contribuyentes-geopagos` | paginado y filtros | Padrones activos con su contribuyente y datos de contacto |
| 2 | GeoPagos | `/api/v1/utec/facturas/canceladas` | `fecha_desde`, `fecha_hasta`, paginado y filtros | Ultimo cobro de cada padron en el periodo |
| 3 | GeoPagos | `/api/v1/utec/facturas/pendientes` | paginado y filtros | Deuda vencida acumulada por padron |
| 4 | SUCIVE | `/api/v1/utec/sucive/contribuyentes` | paginado y filtros | Padrones activos de SUCIVE con datos administrativos |
| 5 | SUCIVE | `/api/v1/utec/sucive/facturas/canceladas` | `fecha_desde`, `fecha_hasta`, paginado y filtros | Ultimo cobro de cada padron de SUCIVE en el periodo |
| 6 | SUCIVE | `/api/v1/utec/sucive/facturas/pendientes` | paginado y filtros | Deuda vencida acumulada por padron de SUCIVE |

"Canceladas" corresponde a las facturas **pagadas** (cobros). Es la consulta que alimenta el caso de uso de actualizacion de facturas pagadas.

## Convenciones comunes

### Estructura de la respuesta exitosa (200)

```json
{
  "data": [ { "...": "registros" } ],
  "meta": {
    "total": 1,
    "parameters": { "fecha_desde": "2026-09-02", "fecha_hasta": "2026-09-03" }
  }
}
```

| Campo | Descripcion |
| :--- | :--- |
| `data` | Arreglo de registros. Su forma depende del endpoint. |
| `meta.total` | Cantidad de **filas** de `data` de la respuesta completa (la vista Swagger solo muestra una vista previa). No es necesariamente la cantidad de padrones ni de cobros distintos. |
| `meta.parameters` | Fechas enviadas (solo en `canceladas`). En los endpoints sin parametros los manuales dicen que es un objeto vacio `{}`, pero los ejemplos del spec muestran `[]`; el parser debe tolerar ambas formas. |

Una respuesta `200` con `data: []` es valida: significa que no hay registros que cumplan la consulta, no un error. Las respuestas devuelven **el resultado completo: no hay paginacion ni filtros** por CM, cantidad de filas u otros campos (salvo las fechas de `canceladas`).

### Fechas

- Formato de los parametros: `AAAA-MM-DD`.
- `fecha_desde` **se incluye**; `fecha_hasta` **no se incluye** y debe ser posterior a `fecha_desde`. Para todo septiembre de 2026: `fecha_desde=2026-09-01` y `fecha_hasta=2026-10-01`.
- No se envian horas, ni barras (`/`), ni formatos `DD-MM-AAAA` o `MM-DD-AAAA`.
- Las fechas de los registros llegan como `AAAA-MM-DD` o `AAAA-MM-DD HH:mm:ss` segun el campo (ver cada esquema). Ninguna fuente indica zona horaria.
- `FECHA_COBRO` es la fecha del cobro, **no** la del vencimiento de la factura.

### Importes

Los importes (`IMPORTE_TOTAL`, `IMPORTE_DEUDA`) pueden llegar como **texto numerico** (`"1250.50"`) o como **numero** (`double`), pueden ser **negativos** (ajustes) y pueden ser `null`. Se redondean a dos decimales. Se recomienda parsear a decimal exacto y no a punto flotante.

### Valores nulos y vacios

`null` indica dato no disponible o nunca asignado en la base; **no equivale a 0**. Ademas pueden aparecer **cadenas vacias** (`""`), porque la API devuelve lo guardado en las bases. Hay que normalizar ambos casos. Identificadores, numeros de padron, telefonos y documentos se tratan como **texto**, sin operar con ellos.

Casi todos los campos descriptivos son `nullable`. Los campos que el contrato no marca como nulos son `CM`, `NUMERO_COBRO`, `FECHA_COBRO`, `CONVENIO`, `DEUDA_DESDE`, `ULTIMO_VENCIMIENTO` y, solo en GeoPagos, `PERSONA` de `pendientes`. Los importes admiten `null` de forma explicita.

### Codigos de error

| Codigo | Cuando | Cuerpo (ejemplo de los manuales) |
| :-: | :--- | :--- |
| `401` | Falta autenticacion o las credenciales son incorrectas. Incluye el encabezado `WWW-Authenticate`. | `{ "message": "Credenciales invalidas o ausentes." }` |
| `422` | Parametros faltantes, invalidos o retirados: fechas mal formadas o `fecha_hasta` igual o anterior a `fecha_desde`. | `{ "message": "La fecha final debe ser posterior a la fecha inicial.", "errors": { "fecha_hasta": ["..."] } }` |
| `500` | No se pudo procesar la solicitud. | `{ "message": "No fue posible procesar la consulta solicitada." }` |
| `503` | No se pudo consultar la base de datos. | `{ "message": "No fue posible consultar la base de datos GeoPagos." }` (SUCIVE: `... SUCIVE.`) |
| `404` / `405` | Ruta inexistente / metodo no permitido (nombre de llamado mal escrito). | No documentado |

Notas:

- Los endpoints `pendientes` documentan un `422` aunque no reciben parametros: hay que **quitar `fecha_corte`** si todavia se envia. Es un parametro retirado y enviarlo devuelve `422`.
- Ante un `503` los manuales sugieren reintentar una vez; si persiste, informar al responsable el endpoint, parametros, fecha y hora, y mensaje. Ante un `500`, informar directamente.

### Orden de los resultados y tiempos

| Endpoint | Orden |
| :--- | :--- |
| `contribuyentes` (GeoPagos y SUCIVE) | `CM` ascendente |
| `canceladas` (GeoPagos y SUCIVE) | `FECHA_COBRO` descendente y luego `NUMERO_COBRO` descendente |
| `pendientes` (GeoPagos y SUCIVE) | `CM` descendente |

El tiempo de respuesta depende del volumen, la base de datos y la conectividad; no hay un tiempo garantizado. El manual sugiere probar `canceladas` con intervalos chicos e ir ampliandolos hasta detectar el punto en que se vuelve lento. Su ejemplo en PHP usa 10 s de conexion y 120 s de espera total.

## Endpoints

### 1. Contribuyentes GeoPagos

`GET /api/v1/utec/contribuyentes-geopagos` (`obtenerContribuyentesGeopagos`)

Padrones activos que tienen un contribuyente registrado en Personas, con numero y tipo de padron, localidad, nombre, telefonos y correos. Si el padron tiene registros en GeoPagos se agregan los datos del ultimo; si no, el padron igual aparece con esos campos en `null`. No requiere que tenga facturas.

**Parametros:** ninguno. **Orden:** `CM` ascendente. **Respuestas:** `200`, `401`, `503`.

`NOMBRE/TELEFONO/EMAIL_GEOPAGOS` provienen de la **ultima transaccion** del padron en GeoPagos; los `*_PERSONAS`, de la persona vinculada en Personas. Son dos juegos de contacto independientes y pueden diferir.

| Campo | Tipo | Nulo | Descripcion |
| :--- | :--- | :-: | :--- |
| `CM` | integer | no | Identificador interno del padron (ID del registro en la base). No es el numero de padron. |
| `NUMERO_PADRON` | string | si | Numero de padron real. El manual lo ejemplifica como numero y el spec como texto (ver discrepancias). |
| `TIPO_PADRON` | string | si | Tipo de padron en el origen (ej. `COM`). |
| `LOCALIDAD` | string | si | |
| `BLOCK` | string | si | Bloque (propiedad horizontal). |
| `UNIDAD` | string | si | Unidad (propiedad horizontal). |
| `NOMBRE_PERSONAS` | string | si | Nombre del ultimo contribuyente vinculado al padron en Personas. |
| `TELEFONO_PERSONAS` | string | si | |
| `EMAIL_PERSONAS` | string | si | |
| `NOMBRE_GEOPAGOS` | string | si | Nombre segun el ultimo registro en GeoPagos. |
| `TELEFONO_GEOPAGOS` | string | si | |
| `EMAIL_GEOPAGOS` | string | si | |
| `FECHA_ULTIMO_GEOPAGO` | string | si | Fecha y hora del ultimo registro en GeoPagos: `AAAA-MM-DD HH:mm:ss`. |

Ejemplo:

```json
{
  "data": [{
    "CM": 123, "NUMERO_PADRON": "4567", "TIPO_PADRON": "COM",
    "LOCALIDAD": "Localidad de ejemplo", "BLOCK": null, "UNIDAD": null,
    "NOMBRE_PERSONAS": "Persona de ejemplo", "TELEFONO_PERSONAS": null,
    "EMAIL_PERSONAS": "persona@example.test",
    "NOMBRE_GEOPAGOS": "Persona de ejemplo", "TELEFONO_GEOPAGOS": null,
    "EMAIL_GEOPAGOS": "persona@example.test",
    "FECHA_ULTIMO_GEOPAGO": "2026-09-02 14:30:00"
  }],
  "meta": { "total": 1, "parameters": [] }
}
```

### 2. Facturas canceladas (cobros) GeoPagos

`GET /api/v1/utec/facturas/canceladas` (`obtenerFacturasCanceladas`)

El **ultimo cobro de cada padron** dentro del periodo, con numero, fecha, importe y datos del titular.

**Parametros (query, ambos obligatorios):**

| Parametro | Tipo | Descripcion | Ejemplo |
| :--- | :--- | :--- | :--- |
| `fecha_desde` | date | Primer dia de la busqueda (incluido). | `2026-09-02` |
| `fecha_hasta` | date | Dia limite (excluido). Posterior a `fecha_desde`. | `2026-09-03` |

**Respuestas:** `200`, `401`, `422`, `503`.

**Criterios de la consulta:**

- Para cada `CM` se elige el cobro de fecha mas reciente dentro del intervalo. Un intervalo amplio **no** da un historial completo: sigue devolviendo un solo cobro por `CM`.
- Orden: `FECHA_COBRO` descendente y luego `NUMERO_COBRO` descendente.
- **No es un total de recaudacion:** selecciona ultimos cobros por padron y puede repetir importes de cobros compartidos entre padrones.
- `PERSONA` sale de la relacion administrativa mas reciente del padron; **no acredita quien pago** y puede ser `null`.

| Campo | Tipo | Nulo | Descripcion |
| :--- | :--- | :-: | :--- |
| `CM` | integer | no | Identificador interno del padron. |
| `NUMERO_PADRON` | string | si | |
| `BLOCK` | string | si | |
| `UNIDAD` | string | si | |
| `LOCALIDAD` | string | si | |
| `PERSONA` | string | si | Persona vinculada al padron (puede ser una empresa). |
| `DOCUMENTO` | string | si | Documento de esa persona. Tratar como texto. |
| `NUMERO_COBRO` | integer | no | Identificador del cobro seleccionado para ese `CM`. |
| `FECHA_COBRO` | string | no | Fecha del cobro. **Formato en discrepancia:** el manual muestra `AAAA-MM-DD`; el spec, `AAAA-MM-DD HH:mm:ss`. |
| `IMPORTE_TOTAL` | importe | si | Suma de todas las lineas del cobro, redondeada a 2 decimales. Puede ser negativa o `null`. |

Ejemplo:

```json
{
  "data": [{
    "CM": 123, "NUMERO_PADRON": "4567", "BLOCK": null, "UNIDAD": null,
    "LOCALIDAD": "Localidad de ejemplo", "PERSONA": "Persona de ejemplo",
    "DOCUMENTO": "Documento de ejemplo", "NUMERO_COBRO": 9876,
    "FECHA_COBRO": "2026-09-02", "IMPORTE_TOTAL": "1250.50"
  }],
  "meta": { "total": 1, "parameters": { "fecha_desde": "2026-09-02", "fecha_hasta": "2026-09-03" } }
}
```

### 3. Facturas pendientes (deuda vencida) GeoPagos

`GET /api/v1/utec/facturas/pendientes` (`obtenerFacturasPendientes`)

Deuda vencida **agregada por padron**: tributos y anios involucrados, primer y ultimo vencimiento, datos del titular y si tiene convenio activo. El importe suma la factura y sus lineas adicionales, mas la deuda vencida de los convenios activos vinculados al padron. Incluye vencimientos anteriores a hoy (hoy no se incluye) y la deuda de meses y anios anteriores que siga pendiente.

**Parametros:** ninguno. Usa la **fecha actual de la base de datos**. **Respuestas:** `200`, `401`, `422`, `503`.

**Criterios de la consulta:**

- La deuda se agrupa por `CM` y se ordena por `CM` descendente.
- El importe suma cantidades de facturas y de sus lineas **con sus signos** (pueden existir ajustes negativos), mas la deuda vencida de convenios activos relacionados.
- Refleja la deuda pendiente **ahora**; no reconstruye la deuda a una fecha historica. Ejecutar la misma llamada otro dia puede dar otro resultado por nuevos vencimientos o pagos.
- La deuda de un convenio puede aparecer tanto en el padron del propio convenio como en los padrones vinculados, por lo que **no debe sumarse toda la respuesta como total general** (aviso explicito del Anexo SUCIVE; por analogia aplica tambien aqui).

| Campo | Tipo | Nulo | Descripcion |
| :--- | :--- | :-: | :--- |
| `CM` | integer | no | Identificador interno del padron. |
| `NUMERO_PADRON` | string | si | |
| `BLOCK` | string | si | |
| `UNIDAD` | string | si | |
| `PADTIPO` | string | si | Codigo de tipo de padron en el origen (ej. `COM`). Equivale a `TIPO_PADRON` de `contribuyentes`. |
| `LOCALIDAD` | string | si | |
| `PERSONA` | string | no | Nombre del titular. |
| `DOCUMENTO` | string | si | |
| `TELEFONO` | string | si | |
| `EMAIL` | string | si | |
| `DIRECCION` | string | si | |
| `NUMERO_PUERTA` | string | si | |
| `CONVENIO` | string | no | Enumerado `SI` / `NO`: hay una relacion de convenio activa con un padron de convenio activo. No indica que la deuda este pagada. |
| `TRIBUTOS_DEUDA` | string | si | Codigos de tributo distintos, ordenados y separados por coma (ej. `"1, 2"`). Es texto, no una lista JSON. |
| `IMPORTE_DEUDA` | importe | si | Deuda vencida antes de hoy: facturas, sus lineas y convenios activos vinculados. |
| `DEUDA_DESDE` | date | no | Vencimiento mas antiguo entre las facturas incluidas (`AAAA-MM-DD`). |
| `ULTIMO_VENCIMIENTO` | date | no | Vencimiento mas reciente entre las facturas incluidas (`AAAA-MM-DD`). |
| `ANIOS_DEUDA` | string | si | Anios de las facturas, sin repetir y separados por coma (ej. `"2025, 2026"`). Es texto, no una lista JSON. |

Ejemplo:

```json
{
  "data": [{
    "CM": 123, "NUMERO_PADRON": "4567", "BLOCK": null, "UNIDAD": null,
    "PADTIPO": "COM", "LOCALIDAD": "Localidad de ejemplo",
    "PERSONA": "Persona de ejemplo", "DOCUMENTO": "Documento de ejemplo",
    "TELEFONO": null, "EMAIL": "persona@example.test",
    "DIRECCION": "Calle de ejemplo", "NUMERO_PUERTA": "100",
    "CONVENIO": "NO", "TRIBUTOS_DEUDA": "1, 2", "IMPORTE_DEUDA": "1550.00",
    "DEUDA_DESDE": "2025-08-15", "ULTIMO_VENCIMIENTO": "2026-08-15",
    "ANIOS_DEUDA": "2025, 2026"
  }],
  "meta": { "total": 1, "parameters": [] }
}
```

### 4. Contribuyentes SUCIVE

`GET /api/v1/utec/sucive/contribuyentes` (`obtenerContribuyentesSucive`)

Padrones activos de SUCIVE con su numero y tipo de padron y los datos administrativos del ultimo contribuyente vinculado si estan cargados. Nombre, telefono, correo y localidad pueden venir en `null`. No incluye contactos ni transacciones de GeoPagos: no tiene ninguna conexion con esa base, por lo que faltan `NOMBRE_GEOPAGOS`, `TELEFONO_GEOPAGOS`, `EMAIL_GEOPAGOS` y `FECHA_ULTIMO_GEOPAGO`.

**Parametros:** ninguno. **Orden:** `CM` ascendente. **Respuestas:** `200`, `401`, `500`, `503`.

| Campo | Tipo | Nulo | Descripcion |
| :--- | :--- | :-: | :--- |
| `CM` | integer | no | Identificador interno del padron. |
| `NUMERO_PADRON` | integer o string | si | Numero de padron en SUCIVE. Puede venir vacio. |
| `TIPO_PADRON` | string | si | |
| `LOCALIDAD` | string | si | |
| `BLOCK` | string | si | |
| `UNIDAD` | string | si | |
| `NOMBRE_PERSONAS` | string | si | Ultimo contribuyente vinculado al padron en Personas. |
| `TELEFONO_PERSONAS` | string | si | |
| `EMAIL_PERSONAS` | string | si | |

Ejemplo:

```json
{
  "data": [{
    "CM": 123, "NUMERO_PADRON": 4567, "TIPO_PADRON": "COM", "LOCALIDAD": null,
    "BLOCK": null, "UNIDAD": null, "NOMBRE_PERSONAS": null,
    "TELEFONO_PERSONAS": null, "EMAIL_PERSONAS": null
  }],
  "meta": { "total": 1, "parameters": [] }
}
```

### 5. Facturas canceladas (cobros) SUCIVE

`GET /api/v1/utec/sucive/facturas/canceladas` (`obtenerFacturasCanceladasSucive`)

Ultimo cobro de cada padron de SUCIVE en el periodo. El importe incluye todas las lineas del cobro.

**Parametros (query, ambos obligatorios):** `fecha_desde` y `fecha_hasta`, con la misma semantica que el endpoint 2 (ejemplo del contrato: `2026-03-22` a `2026-03-29`).

**Respuestas:** `200`, `401`, `422`, `500`, `503`.

**Criterios de la consulta:**

- Para cada `CM` se elige el cobro mas reciente del intervalo; si hay varios el mismo dia, el de mayor numero. Orden: `FECHA_COBRO` descendente y luego `NUMERO_COBRO` descendente.
- **La consulta excluye el `CM` 80** (identificador interno, no un `NUMERO_PADRON`). No es un filtro configurable desde la solicitud y el motivo no esta documentado.
- Que un periodo tenga movimientos en los endpoints de GeoPagos no implica que los tenga en SUCIVE.

| Campo | Tipo | Nulo | Descripcion |
| :--- | :--- | :-: | :--- |
| `CM` | integer | no | Identificador interno del padron. |
| `NUMERO_PADRON` | integer o string | si | |
| `BLOCK` | string | si | |
| `UNIDAD` | string | si | |
| `LOCALIDAD` | string | si | |
| `PERSONA` | string | si | |
| `DOCUMENTO` | string | si | |
| `NUMERO_COBRO` | string numerico o integer (int64) | no | Identificador del cobro. Puede llegar como texto; conservar el valor completo. |
| `FECHA_COBRO` | date | no | **Solo fecha**: `AAAA-MM-DD` (sin hora). |
| `IMPORTE_TOTAL` | importe | si | Suma de todas las lineas del cobro. |

### 6. Facturas pendientes (deuda vencida) SUCIVE

`GET /api/v1/utec/sucive/facturas/pendientes` (`obtenerFacturasPendientesSucive`)

Igual que el endpoint 3, para SUCIVE: deuda vencida por padron, tributos y anios, primer y ultimo vencimiento y convenio activo. Los datos del titular y la direccion vienen en `null` si no estan cargados.

**Parametros:** ninguno (usa la fecha actual de la base). **Respuestas:** `200`, `401`, `422`, `500`, `503`.

Los criterios son los del endpoint 3 (agrupado por `CM`, orden `CM` descendente, signos conservados, importes negativos o `null` posibles). El Anexo advierte que **no debe sumarse la respuesta como total general**, porque la deuda de un convenio puede aparecer en el propio padron del convenio y en los padrones vinculados. Los campos son los del endpoint 3 con estas diferencias:

- `NUMERO_PADRON` es integer o string (nulo).
- `PERSONA` es nulo (en GeoPagos no lo es).
- Los datos de contacto, `DIRECCION` y `NUMERO_PUERTA` pueden ser todos `null`.

## Contrato para la ingesta (GM-14 y GM-15)

Lo que el resto del sistema da por cumplido cuando la cartera, la ficha del contribuyente y las acciones disponibles (`GET /api/deudas/{id}/acciones-disponibles`) muestran datos de la API. Lo redactó el equipo el 20/10/2026, al adaptar la integración a la versión 2.0.0.

- **Lectura:** con `ClienteInstitucional::paginas($endpoint, $filtros, 1000)`, nunca el volcado completo con `get()`. Cada página es un lote.
- **Fuente por endpoint:** `contribuyentes-geopagos` y `facturas/*` corresponden a la fuente `GeoPagos`; `sucive/*` a la fuente `SUCIVE`. Cada ejecución registra una fila en `sincronizaciones` por endpoint, con su `fuente_id`, cantidad de registros y errores.
- **Identidad:** el padrón se resuelve por `(fuente_id, CM)` (restricción `padrones_fuente_cm_unique`) y la deuda por `(padron_id, fuente_id)` (`deudas_padron_fuente_unique`). **Nunca se busca un `CM` de un origen en el otro.**
- **Deuda:** las filas de `facturas/pendientes` y `sucive/facturas/pendientes` cargan `importe_vencido` (`IMPORTE_DEUDA`), `fecha_primera_vencida` (`DEUDA_DESDE`) y `dias_mora`, con `tributo_id` en `NULL` (DOM-06). `PADTIPO` va a `padrones.pad_tipo`. Los códigos de `TRIBUTOS_DEUDA` se conservan sin repartir el importe.
- **Segmento:** `deudas.rango_mora_id` lo asigna la clasificación de mora (GM-23) sobre `rangos_mora`, que es la tabla de segmentos. Sin ese dato, las acciones disponibles responden «La deuda todavía no tiene un segmento de mora asignado.».
- **Errores:** un lote o un endpoint que falla no vacía ni da de baja la cartera existente (INT-04, INT-05). El error se registra sanitizado, sin el cuerpo de la respuesta (INT-09).

### Importadores (GM-44)

Desde el Sprint 5 la lectura, el registro y los errores los resuelve el orquestador `App\Services\Sincronizacion\EjecutorSincronizacion`. GM-14 y GM-15 se implementan como **un importador por endpoint**: una clase que implementa `App\Integrations\Institucional\Importacion\ImportadorInstitucional` y se agrega, en orden, a `importadores` en `back/config/sincronizacion.php`. Primero van los contribuyentes, después las pendientes y por último las canceladas.

| Método | Qué hace el importador | Qué hace el orquestador |
| :--- | :--- | :--- |
| `endpoint()`, `fuente()` | Devuelve la clave del catálogo y `GeoPagos` o `SUCIVE`. | Crea una fila de `sincronizaciones` por endpoint y corrida, con el mismo `ejecucion_id`. |
| `filtros()` | Devuelve los parámetros fijos, por ejemplo la ventana de fechas de canceladas. | Pide las páginas de a 1000. |
| `clave($fila)` | Devuelve la clave natural: el `CM`, o `CM\|NUMERO_COBRO` en canceladas. | Si la clave se repite en la corrida, lo registra como `duplicado` y aplica solo la primera aparición (DOM-03). |
| `normalizar($fila)` | Valida y devuelve un arreglo normalizado. Ante un dato inválido lanza `RegistroInvalido` con un mensaje en español y sin datos personales. | Calcula el sha256 del resultado. Si coincide con el de `registros_origen`, cuenta el registro como «sin cambios» y no lo reaplica. |
| `aplicar($normalizado)` | Crea o actualiza contribuyente, padrón, deuda, etc., y devuelve `ResultadoAplicacion::creado()` o `::actualizado()` con la entidad. | Lo ejecuta dentro de un savepoint de la transacción de la página: si falla, se revierte solo ese registro y se guarda el error «No se pudo procesar el registro.». |

Si una página falla, el endpoint queda `parcial`, o `error` si todavía no había aplicado nada. Lo aplicado no se revierte y no se borra nada. Si un endpoint terminó completo, los registros que no llegaron reciben `registros_origen.ausente_desde`, sin borrarse y sin que se infiera una causa (INT-05). Si el registro vuelve a aparecer, la marca se limpia. El importador **no** escribe en `sincronizaciones`, `registros_origen` ni `errores_sincronizacion`.

## Comparativa GeoPagos y SUCIVE

| Aspecto | GeoPagos | SUCIVE |
| :--- | :--- | :--- |
| `NUMERO_PADRON` | string (nulo) | integer o string (nulo) |
| `NUMERO_COBRO` | integer | string numerico o integer int64 |
| `FECHA_COBRO` | fecha y hora segun el spec; solo fecha segun el manual (ver discrepancias) | solo fecha |
| `PERSONA` en pendientes | siempre presente | puede ser `null` |
| Datos de contacto | Personas y GeoPagos (dos juegos) | Solo Personas, con muchos `null` |
| Exclusiones | ninguna documentada | `canceladas` excluye el `CM` 80 |
| Errores documentados | 401, 422, 503 (500 en el manual) | 401, 422, 500, 503 |
| Relacion entre bases | Base propia de GeoPagos | Sin conexion con GeoPagos; los movimientos de un origen no implican los del otro |

## Discrepancias a verificar

Diferencias entre el spec OpenAPI y los manuales. Verificarlas con una llamada real en Postman antes de fijar el contrato de integracion.

| Tema | Spec OpenAPI | Manual / Anexo | Criterio provisional |
| :--- | :--- | :--- | :--- |
| `FECHA_COBRO` (GeoPagos) | `AAAA-MM-DD HH:mm:ss` | `AAAA-MM-DD` | Parser que acepte ambas |
| `NUMERO_PADRON` (GeoPagos) | `string` | Ejemplo numerico; "puede representarse como numero o texto" | Guardar como texto |
| `meta.parameters` sin parametros | Ejemplo `[]` | `{}` | Tolerar ambas formas |
| `422` en `pendientes` | Documentado como validacion de parametros | Solo si se envia el parametro retirado `fecha_corte` | No enviar parametros |
| `500` en GeoPagos | No documentado | Listado en la tabla de errores | Manejarlo igual que en SUCIVE |

## Verificado contra la API real (24/09/2026, sin credenciales)

Solo se probaron respuestas que no requieren autenticacion. Las consultas con datos estan pendientes de credenciales.

| Prueba | Resultado |
| :--- | :--- |
| `GET /contribuyentes-geopagos` sin credenciales | `401`, cuerpo `{"message":"Credenciales inválidas o ausentes."}`, `Content-Type: application/json` y `WWW-Authenticate: Basic realm="UTEC GeoPagos API", charset="UTF-8"`. Coincide con el manual. |
| `GET /facturas/pendientes` con credenciales falsas | `401`. |
| `GET` a una ruta inexistente | `404`. El cuerpo **no** es el `{ "message" }` del manual: es el error de depuracion del framework (ver hallazgo). |
| `POST` a `/contribuyentes-geopagos` | `405`, con `Supported methods: GET, HEAD`. Mismo tipo de cuerpo detallado. Confirma que la API es de solo lectura. |

**Hallazgo de seguridad (a informar a la Intendencia):** los errores `404` y `405` devuelven la traza completa del framework (Laravel) con rutas del servidor (`C:\xampp2\htdocs\utec_geopagos_service\...`), es decir, el modo debug esta activo. Ademas, las cabeceras exponen `Server: Apache/2.4.53 (Win64) OpenSSL/1.1.1n PHP/7.4.29` y `X-Powered-By: PHP/8.2.12` (versiones distintas y antiguas) y se responde `Access-Control-Allow-Origin: *`. Es informacion util para un atacante y corresponde al riesgo de exposicion de datos por la integracion; no depende de nuestro sistema pero conviene comunicarlo, y nuestro cliente no debe mostrar ni registrar cuerpos de error crudos.

## Esquemas reutilizables

| Esquema | Definicion |
| :--- | :--- |
| `Importe` | `string` con patron `^-?[0-9]+(\.[0-9]+)?$` (nulo) **o** `number` (`double`). Ejemplo `"1250.50"`. |
| `Error` | `{ "message": string }` |
| `ValidationError` | `{ "message": string, "errors": { "<campo>": [string] } }` |
| `BaseSuccess` | `{ "data": [...], "meta": { "total": integer >= 0, "parameters": object } }` |

## Probar con Postman

1. Importar `openapi-utec-geopagos.json` (Import, File) o crear las peticiones a mano.
2. Definir una variable `baseUrl` = `https://servicios.sanjose.gub.uy/utec_geopagos_service`.
3. En **Authorization** elegir *Basic Auth* con el usuario y la contrasena entregados. Guardarlos como variables de entorno o de coleccion, **sin subirlos al repositorio**.
4. En **Headers** agregar `Accept: application/json`. Dejar **Body** vacio.
5. Para los endpoints 2 y 5 agregar los parametros `fecha_desde` y `fecha_hasta` en **Params**. Los demas no reciben parametros.
6. Empezar con intervalos de fechas chicos y ampliarlos de a poco para detectar el punto en que la respuesta se vuelve lenta.

Equivalente con `curl` (credenciales de ejemplo):

```bash
curl -u "$API_USER:$API_PASS" \
  "https://servicios.sanjose.gub.uy/utec_geopagos_service/api/v1/utec/facturas/canceladas?fecha_desde=2026-09-01&fecha_hasta=2026-10-01"
```

La sesion autenticada en el navegador (Swagger) no se comparte con Postman: hay que configurar Basic Auth en Postman por separado.

## Modelo de los datos que expone la API

Cada endpoint entrega una vista distinta del mismo padron. Este diagrama muestra lo que la API permite reconstruir, no el modelo interno del sistema.

```mermaid
erDiagram
    PADRON ||--o| CONTACTO_PERSONAS : "contribuyente en Personas"
    PADRON ||--o| REGISTRO_GEOPAGOS : "ultimo registro"
    PADRON ||--o| ULTIMO_COBRO : "ultimo cobro del periodo"
    PADRON ||--o| DEUDA_VENCIDA : "acumulado vencido"

    PADRON {
        int CM PK
        string NUMERO_PADRON
        string TIPO_PADRON
        string LOCALIDAD
        string BLOCK
        string UNIDAD
    }
    CONTACTO_PERSONAS {
        string NOMBRE_PERSONAS
        string TELEFONO_PERSONAS
        string EMAIL_PERSONAS
    }
    REGISTRO_GEOPAGOS {
        string NOMBRE_GEOPAGOS
        string TELEFONO_GEOPAGOS
        string EMAIL_GEOPAGOS
        datetime FECHA_ULTIMO_GEOPAGO
    }
    ULTIMO_COBRO {
        int NUMERO_COBRO
        date FECHA_COBRO
        decimal IMPORTE_TOTAL
        string PERSONA
        string DOCUMENTO
    }
    DEUDA_VENCIDA {
        string PADTIPO
        string CONVENIO
        string TRIBUTOS_DEUDA
        decimal IMPORTE_DEUDA
        date DEUDA_DESDE
        date ULTIMO_VENCIMIENTO
        string ANIOS_DEUDA
        string DIRECCION
        string NUMERO_PUERTA
    }
```

## Observaciones para el modelado

Interpretaciones a validar; ninguna esta confirmada por el cliente. Se relacionan con las preguntas abiertas de [preguntas-proxima-reunion.md](../reuniones/preguntas-proxima-reunion.md).

1. **No hay identificador de factura.** La deuda llega agregada por `CM` (el manual indica que se agrupa por `CM`), no factura por factura. Con esta API el sistema no puede modelar facturas individuales ni calcular la mora por factura; solo puede trabajar con `DEUDA_DESDE` (primer vencimiento adeudado) y `ULTIMO_VENCIMIENTO`.
2. **Se pierde el detalle por tributo.** `TRIBUTOS_DEUDA` y `ANIOS_DEUDA` son listas en texto separadas por coma y `IMPORTE_DEUDA` es un unico total. La politica define la clase de deudor por `PADTIPO` + tributo, pero la API no permite asignar importe ni antiguedad a cada tributo. Tampoco hay catalogo que traduzca los codigos de tributo.
3. **Los cobros son solo el ultimo de cada padron.** Los endpoints `canceladas` devuelven un cobro por padron y periodo, no la secuencia completa, y pueden repetir cobros compartidos entre padrones. Esto condiciona la logica de "marcar como pagadas tambien las facturas anteriores de la secuencia". Las ventanas consecutivas sin huecos evitan omitir dias, pero **no garantizan recuperar todos los cobros**: si hay varios para el mismo padron en una ventana, incluso de un dia, solo se devuelve el ultimo. La completitud y las correcciones tardias requieren otra garantia o ampliacion del contrato (`PAG-03`).
4. **`pendientes` es una foto del momento.** No admite fecha de corte (el parametro fue retirado) y no reconstruye el pasado. Para conservar historia de mora hay que guardar cada sincronizacion como snapshot con su fecha y hora, coherente con la trazabilidad exigida en el caso de uso de sincronizacion.
5. **El importe pendiente no se puede sumar sin mas.** La deuda de un convenio activo puede aparecer en el padron del convenio y en los padrones vinculados, asi que el total de la cartera calculado sumando `IMPORTE_DEUDA` puede duplicar deuda. Ademas hay importes negativos (ajustes) y `null`. Los indicadores de cartera deben definir como deduplicar o excluir la deuda de convenios.
6. **No existe endpoint de convenios.** Solo se informa `CONVENIO` (`SI`/`NO`) por padron. Los casos de uso de consulta y quiebre de convenios requieren datos que hoy no estan expuestos (convenio, deudas que lo integran, estado previo de cada deuda).
7. **No aparece el codigo unico de contribuyente.** El contribuyente se identifica solo por nombre (`PERSONA`, `NOMBRE_PERSONAS`) y `DOCUMENTO`, y `PERSONA` puede ser una empresa. Hay que confirmar si `DOCUMENTO` cumple ese rol o si se debe pedir el codigo.
8. **`CM` y unicidad.** La API lo describe como el ID interno del registro del padron y "la clave que utiliza el sistema para relacionar sus registros" (distinto de `NUMERO_PADRON`), mientras que la minuta del 04/09 lo llama Codigo Municipal. Como `meta.total` cuenta filas y "no necesariamente padrones distintos", **no esta garantizado que `CM` sea unico por respuesta** en `contribuyentes`. Falta confirmar la unicidad dentro de cada origen. Entre origenes quedo respondido el 20/10/2026: el `CM` de GeoPagos y el de SUCIVE **no** comparten espacio de identificadores. `BLOCK` y `UNIDAD` indican propiedad horizontal.
9. **Un solo contacto por origen.** Hay un telefono y un correo por padron y origen (Personas y GeoPagos), sin mecanismo de multiples contactos ni de contactos de terceros. Los contactos agregados desde la aplicacion deben modelarse localmente. SUCIVE carece de contactos de GeoPagos y muchos de Personas.
10. **Sin paginacion ni filtros incrementales (confirmado por los manuales).** Los tres endpoints devuelven el resultado completo, sin filtros por `CM` ni cantidad de filas; solo `canceladas` acota por fechas. `contribuyentes` y `pendientes` devuelven toda la cartera en cada llamada, y los manuales no prometen un tiempo maximo. Hay que medir el volumen real y el tiempo de respuesta antes de definir la estrategia de sincronizacion (comparacion contra lo almacenado, timeouts, reintentos).
11. **Tipos inconsistentes entre origenes.** `NUMERO_PADRON`, `NUMERO_COBRO`, `FECHA_COBRO` e importes varian de tipo o formato, y pueden aparecer cadenas vacias ademas de `null`. La capa de integracion debe normalizarlos (padron y cobro como texto, importe como decimal, `""` equivalente a dato ausente, fecha como fecha).
12. **Exclusion silenciosa en SUCIVE.** `canceladas` de SUCIVE no devuelve el `CM` 80 y no hay forma de incluirlo. Debe registrarse como limitacion conocida de la fuente.
13. **Datos personales.** Las respuestas incluyen nombre, documento, telefono, correo y direccion. Aplican los controles del [modelo de amenazas](../seguridad/modelo-amenazas.md): las credenciales viven solo en el backend, la copia local de respuestas para auditoria debe protegerse y los ejemplos de pruebas no deben usar datos reales.
14. **Trazabilidad.** Las respuestas no incluyen fecha de corte ni version del dato. La fecha y hora de la consulta y el origen (GeoPagos o SUCIVE) deben registrarlos el sistema en cada sincronizacion.

## Puntos a confirmar con la Intendencia

- Volumen esperado y frecuencia de actualizacion de cada endpoint; limites de uso y ventana horaria recomendada para consultas pesadas.
- Zona horaria de `FECHA_COBRO` y de las fechas de vencimiento; formato real de `FECHA_COBRO` en GeoPagos (ver discrepancias).
- Por que la consulta de cobros de SUCIVE excluye el `CM` 80 y si hay otras exclusiones.
- Si `CM` es unico por fila en cada endpoint y si `contribuyentes` puede repetir padrones.
- Como deduplicar la deuda de convenios para calcular totales de cartera.
- Si habra endpoints para convenios, facturas individuales y catalogo de tributos.
- Regla que determina el orden entre facturas (para la secuencia de deuda).
- ~~Si un padron puede estar en GeoPagos y SUCIVE a la vez y como se deduplica.~~ Respondido el 20/10/2026: el `CM` no se comparte entre origenes y no se cruza (ver [Version 2.0.0](#version-200-20102026)).
- Politica de rotacion y entrega de las credenciales Basic.
