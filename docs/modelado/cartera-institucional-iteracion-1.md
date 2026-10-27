# Sprint 2 — Iteración 1: pendientes, identidad y compatibilidad con Cartera

Fecha: 27/10/2026. Estado: relevamiento y diseño completados.
Los cambios de esquema y aplicación descritos aquí son propuestas para las
siguientes iteraciones; la importación todavía no está implementada.

Actualización posterior: [la iteración 2](cartera-institucional-iteracion-2.md)
implementó el esquema y el importador interno con pruebas simuladas. Este documento
conserva el relevamiento original y las tareas de compatibilidad pendientes.

## 1. Alcance y evidencia

- Hasta 100 filas de pendientes de GeoPagos y hasta 100 de SUCIVE por ejecución.
- Identidad de persona por cédula uruguaya; padrón por origen + CM.
- La API define los datos disponibles. El seed es una demostración, no un contrato.
- Se conserva el trabajo visual de Cartera y se coordinan sus ajustes antes de modificarlo.
- Esta iteración documenta el mapeo: no importa datos ni modifica el detalle actual.

Fuentes revisadas:

1. [OpenAPI local v2.0.0](openapi-utec-geopagos.json), esquemas `FacturaPendiente`
   y `FacturaPendienteSucive`, y [referencia institucional](api-institucional.md).
2. [Evidencia autenticada del 26/10](../reuniones/demo-api-institucional.md) y
   validadores/pruebas actuales del explorador. No se hicieron nuevas consultas
   reales ni se guardaron datos personales en el repositorio en esta iteración.
3. Definición de Matías en esta conversación: `DOCUMENTO` es la cédula uruguaya
   de la persona nombrada en ese registro. Se adopta para implementar; no equivale
   a una nueva confirmación documental del proveedor.
4. Migraciones, modelos, `CarteraService`, `CarteraResource`, tipos frontend,
   `TablaCartera`, `DetalleDeudaPanel` y controlador de Sincronización.

El contrato local no declara los campos de procedencia observados en SUCIVE:
`ORIGEN_DATOS_PERSONALES` y `CM_CONVENIO_DATOS_PERSONALES`. Se conservan si llegan;
su ausencia no invalida una respuesta.

## 2. Identidad

| Entidad | Clave | Tratamiento |
| --- | --- | --- |
| Contribuyente | ID local + cédula normalizada única cuando es válida | Una misma CI vincula la misma persona entre ambos orígenes. Nombre no es clave. |
| Padrón | `(fuente_id, cm)` | Ya existe `padrones_fuente_cm_unique`. CM no es número de padrón ni documento. |
| Deuda institucional | `(padron_id, fuente_id)` | Ya existe `deudas_padron_fuente_unique`. Una deuda agregada, no una por tributo. |
| Observación institucional | Fuente, endpoint, CM, fecha y ejecución | Conserva datos recibidos y resultado de vinculación, sin reemplazar la identidad local. |

### Cédula y discrepancias

- Conservar el documento original. Quitar solo puntos, guiones y espacios para
  comparar; no extraer dígitos de texto arbitrario con letras.
- Trabajar con texto. Admitir 7 u 8 dígitos con verificador incluido y completar
  a 8 con cero a la izquierda para comparar formatos antiguos.
- Validar el dígito final con pesos `2, 9, 8, 7, 6, 3, 4` sobre los primeros siete:
  `(10 - (suma % 10)) % 10`. Rechazar el valor formado solo por ceros.
- Documento ausente, vacío, inválido o ambiguo: observación e incidencia, sin
  persona ficticia. No sustituirlo por CM, nombre ni un documento generado.
- Cédula válida y nombre ausente: identificar a la persona sin inventar su nombre.
- Misma cédula con nombres distintos: una persona, observaciones separadas e
  incidencia; no sobrescribir silenciosamente un nombre existente diferente.
- Padrón ya vinculado que llega con otra cédula o sin documento: conservar el vínculo
  anterior y registrar conflicto; no actualizar su deuda ni trasladar su historial
  como si el destinatario estuviera confirmado. La fila queda pendiente de revisión.
- Validar un dígito no certifica titularidad: conservar siempre la procedencia.

## 3. Mapeo completo de pendientes

Los destinos nuevos son propuestas, no columnas creadas. La observación original
conserva los campos presentes, incluso desconocidos, y distingue ausencia, `null`
y cadena vacía. Las proyecciones pueden normalizar sin destruir el original.

| Campo | Destino / tratamiento propuesto | Regla |
| --- | --- | --- |
| `CM` | `padrones.cm` + fuente del endpoint | Identificador textual dentro del origen. |
| `NUMERO_PADRON` | Nuevo `padrones.numero_padron` | Texto; preservar ceros iniciales recibidos. |
| `MATRICULA` | Nuevo `padrones.matricula` | SUCIVE; no exigirla a GeoPagos. |
| `BLOCK` | Nuevo `padrones.bloque` | Texto nullable. |
| `UNIDAD` | Nuevo `padrones.unidad` | Texto nullable. |
| `LOCALIDAD` | Nuevo `padrones.localidad` | Sin asignar catálogos por similitud. |
| `PADTIPO` | `padrones.pad_tipo` | Código original; no traducir a los tipos del seed. |
| `PERSONA` | `contribuyentes.nombre` y observación | Nombre de la CI informada; nullable en SUCIVE. |
| `DOCUMENTO` | Original en observación; nueva `contribuyentes.cedula_normalizada` | Vincular solo después de validar; unicidad sobre normalizado, no sobre original. |
| `TELEFONO` | Observación de contacto por padrón/origen/persona informada | No asumir teléfono único, WhatsApp, principal ni verificado. |
| `EMAIL` | Observación de contacto con procedencia | No convertir posibles listas en un único contacto operativo. |
| `DIRECCION` | Observación de datos personales | No asumir dirección física del padrón. |
| `NUMERO_PUERTA` | Observación de datos personales | Texto, separado de la dirección original. |
| `CONVENIO` | Nuevo `deudas.convenio_informado` | `SI`/`NO`; nulo si falta. No crea convenios, cuotas ni condiciones. |
| `TRIBUTOS_DEUDA` | Nuevo `deudas.tributos_informados` | Texto de códigos; `tributo_id` nulo, sin repartir importes. |
| `IMPORTE_DEUDA` | `deudas.importe_vencido` nullable y original en observación | Decimal exacto; admite nulos y negativos. No es importe total de obligaciones. |
| `DEUDA_DESDE` | `deudas.fecha_primera_vencida` | Primer vencimiento; validar calendario, no sustituir por hoy. |
| `ULTIMO_VENCIMIENTO` | Nuevo `deudas.fecha_ultimo_vencimiento` | Fecha del último vencimiento, no de pago. |
| `ANIOS_DEUDA` | Nuevo `deudas.anios_informados` | Texto recibido; no generar facturas ni cuotas. |
| `ORIGEN_DATOS_PERSONALES` | Observación de procedencia SUCIVE | Conservar valor sin inventar categorías. |
| `CM_CONVENIO_DATOS_PERSONALES` | Observación de procedencia SUCIVE | Referencia informada; no crea un convenio ni otra persona. |

### Datos que no entrega pendientes

- `codigo_contribuyente`: hacerlo opcional para nuevos registros; el ID local sirve
  como identificador técnico. No fabricar un código institucional.
- `tipo_persona`: no copiar los valores del seed; mantener sin informar hasta acordar
  la derivación. La identidad adoptada es CI de Uruguay.
- `importe_total`: nulo, no cero ni copia de vencido. `IMPORTE_TOTAL` de canceladas
  es un cobro y tampoco representa el total de obligaciones.
- `dias_mora`, `rango_mora_id`, `clase_deudor_id`: derivados del sistema, no importados.
  Mantener sin calcular hasta implementar sus reglas; cero días sería información falsa.
- `estado`: distinguir situación operativa local de pertenencia a pendientes a la
  fecha de consulta; no atribuir al proveedor un estado que no envía.
- Facturas, gestiones y condiciones de convenios: no se generan. Las futuras gestiones
  de funcionarios serán datos propios del sistema, no institucionales importados.

### Precisión y valores desconocidos

Evitar `float` en transporte, persistencia, respuesta y presentación. Preservar cadenas
decimales; si llegan números JSON, la lectura debe conservar precisión antes de
construir el decimal. La columna actual `decimal(14,2)` no cubre todo el contrato:
este admite más decimales y no fija magnitud. Validar escala/rango antes de guardar;
si no es representable, registrar incidencia con el original, sin truncar ni redondear
silenciosamente. No convertir `null` en cero ni negativos en positivos. Conservar
fechas de vencimiento como fechas, sin conversiones de zona horaria.

## 4. Propuesta de cambios del modelo para la iteración 2

| Área | Situación actual | Cambio necesario |
| --- | --- | --- |
| Contribuyentes | Código/nombre obligatorios; documento sin unicidad | Código/nombre opcionales; nueva CI normalizada nullable y única. Revisar duplicados existentes antes de restringir; no fusionar ni borrar automáticamente. |
| Padrones | Persona obligatoria; clave fuente + CM ya implementada | Permitir vínculo pendiente y persona nullable; agregar atributos administrativos del mapeo. |
| Deudas | Tributo ya opcional; importes/días con cero predeterminado | Importes/días nullable sin cero artificial; campos de pendientes y fecha de actualización exitosa. |
| Observaciones | Sin almacenamiento específico | Proponer `observaciones_institucionales` con ejecución, fuente, endpoint, CM, fecha, datos originales, resultado y relaciones locales opcionales. |
| Incidencias | Solo contador/mensaje global | Motivo por observación: documento ausente/inválido, nombre discrepante, titular distinto, CM duplicado o valor no representable. |
| Contactos | Requiere persona, canal y valor | Conservar información en observaciones; promoverla a contactos operativos en iteración 4 con procedencia. No sobreescribir correcciones locales. |
| Sincronizaciones | La prueba de conexión también crea filas `ok` | Distinguir conexión/importación, alcance parcial, límite y contadores. Una conexión exitosa no representa cartera actualizada. |

Una fila con CM válido y documento inválido puede conservar padrón/deuda sin persona,
pendientes de vinculación. CM inválido: solo observación e incidencia. Conflicto en
padrón ya vinculado: no modificar datos operativos hasta revisión. Cada fila se
procesará atómicamente, sin duplicar entidades de negocio al repetirla.

Las observaciones contienen datos personales: quedan en backend con permisos de
la aplicación, no en logs, ejemplos versionados ni cuerpos de error. La política
de retención continúa pendiente en el registro central.

## 5. Incompatibilidades de Cartera y ajustes a coordinar

| Ubicación | Hallazgo | Ajuste posterior |
| --- | --- | --- |
| `CarteraService::filtrar()` | Busca código, nombre y CM, no documento | Agregar CI normalizada; admitir persona pendiente/nombre ausente. |
| `CarteraService::resumen()` | Suma importes por cartera y segmento | No presentarlos como deuda consolidada validada: convenios compartidos pueden duplicarla. Coordinar indicadores y advertencia de muestra parcial. |
| `CarteraResource` | Convierte importes a `float`, nulos a cero | Serializar decimal como texto o nulo y adaptar consumidores conjuntamente. |
| Tipos `FilaCartera` / `DetalleDeuda` | Asumen persona, código, nombre, importes y días | Nullable y estados explícitos de dato no informado. |
| `TablaCartera` | Enlace obligatorio a ficha de contribuyente | Estado pendiente sin enlace a una persona inexistente. |
| Tabla/detalle: tributo | Espera uno solo con nombre | Mostrar códigos informados sin inventar nombres ni repartir deuda. |
| Tabla: facturas | Cero locales parece cero institucionales | Distinguir «Desglose no disponible» de facturas locales registradas. |
| Tabla: convenio | Deriva de convenios locales vigentes | Separar indicador institucional de convenios gestionados localmente. |
| Detalle: importes/días | Usa `Number()` y espera total y días | Formateo decimal y datos no informados, sin completar desde el seed. |
| Detalle: padrón | Encabeza «Padrón» con CM | Diferenciar CM de número de padrón; mostrar fuente y matrícula disponibles. |
| Detalle: contactos | No muestra procedencia | Mostrar procedencia/nombre informado y preservar contactos locales. |
| Detalle: facturas, gestiones, convenios | API no entrega esos objetos | Preservar secciones y datos locales; aclarar qué desglose no entrega la fuente. |

Revisar también las fichas de contribuyentes/padrones y servicios de gestiones al
flexibilizar relaciones: una identidad pendiente no habilita gestiones como si
tuviera un destinatario confirmado. Los ajustes se coordinan con la compañera;
no se reemplaza su panel para ocultar incompatibilidades.

## 6. Contrato de importación acotada

- Primera página, `page=1`, `per_page=100`, `include_total=true`, sin otros filtros,
  en `facturas/pendientes` y `sucive/facturas/pendientes`.
- El orden documentado es CM descendente. No es una muestra aleatoria ni fija.
  No usar `paginas()` para recorrer todos los resultados.
- Límite sobre filas recibidas, no sobre cédulas válidas: no buscar otras páginas
  para reemplazar incidencias. Contabilizar recibidas, procesadas y con incidencias,
  distinguiendo entidades creadas, actualizadas y sin cambios.
- CM repetido en la misma respuesta: conflicto, nunca «última fila gana».
- Una nueva ejecución puede traer otros registros: máximo 200 filas por ejecución,
  no máximo 200 deudas acumuladas en la base.
- Resultado independiente por origen: un fallo no implica respuesta vacía ni revierte
  el procesamiento exitoso del otro origen.
- Ausencia en la muestra, respuesta vacía, error o `has_more=false` nunca autorizan
  bajas, cancelaciones ni desvinculaciones automáticas.
- Enriquecer después por origen + CM solo los padrones importados. No eliminar una
  deuda porque el padrón no aparezca en contribuyentes.

## 7. Casos de aceptación de las siguientes iteraciones

| Caso | Resultado esperado |
| --- | --- |
| Misma CI con/sin puntuación en ambos orígenes | Una persona, padrones independientes. |
| CI de siete dígitos con verificador correcto | Canonización a ocho conservando original. |
| CI ausente, vacía, ceros, letras o verificador inválido | Observación/incidencia; sin persona ficticia. |
| Misma CI y nombres diferentes | Una persona y discrepancia trazable. |
| CM igual entre fuentes | Dos padrones. |
| CM repetido dentro de la página | Conflicto, sin elección arbitraria. |
| Padrón existente con otra CI o sin documento | No reasignar historial; revisión pendiente. |
| Importe nulo, cero, negativo o fuera de escala/rango | Distinguir casos, sin redondeo ni cero artificial. |
| Varios tributos y convenio informado | Una deuda agregada; sin facturas o condiciones inventadas. |
| Segunda ejecución idéntica | Sin duplicados ni cambios en contactos locales. |
| Respuesta vacía, timeout, JSON inválido o fallo de un origen | Resultado explícito, sin bajas; independencia por origen. |
| Padrón que sale de los primeros 100 | Se conserva; no se marca pagado. |
| Seed y datos institucionales coexistentes | No mezclar por aproximaciones ni borrar demostración automáticamente. |

## 8. Cierre

Se documentaron los 21 campos conocidos (18 comunes y 3 adicionales de SUCIVE),
las claves existentes, las reglas de identidad y las incompatibilidades concretas.
No se ejecutaron migraciones, importaciones ni modificaciones de Cartera.

Próximo paso: iteración 2, esquema e importador con respuestas simuladas. Iteración 3:
ejecución y seguimiento. Iteración 4: enriquecimiento y ajustes coordinados de Cartera.
Iteración 5: validación real con hasta 100 pendientes por origen.

Siguen pendientes las reglas de cotitularidad/cambio de titular, catálogos de tributos
y tipos, moneda, totales sin duplicación, clasificación de mora y retención. No impiden
conservar observaciones y mostrar valores informados, pero no habilitan a inventar
clasificaciones, destinatarios ni totales definitivos.
