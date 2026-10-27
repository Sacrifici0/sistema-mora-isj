# Sprint 2 — Iteración 2: esquema e importador acotado

Fecha: 27/10/2026. Estado: implementado y verificado con respuestas simuladas.
Base: [mapeo e identidad de la iteración 1](cartera-institucional-iteracion-1.md).

## Implementación

- `CedulaUruguaya`: normalización de puntuación/espacios, formato de siete u ocho
  dígitos y validación del verificador. Conserva el original en la observación.
- `PendienteInstitucional`: validación de campos, fechas, importes y proyección
  al modelo local. No inventa facturas, tributos, convenios, códigos ni importes.
- `ClienteInstitucional::pendientesParaImportar()`: exclusivamente primera página
  de 100 filas, con total, por origen. No recorre páginas posteriores.
- `ImportadorPendientes::importar()`: procesa ambos orígenes independientemente.
  `importarOrigen()` permite procesar solo GeoPagos o SUCIVE desde código interno.
- Migración `2026_10_27_120000_preparar_importacion_parcial_institucional`:
  campos administrativos y de deuda, identidad CI opcional única, relaciones y
  valores desconocidos nullable, ejecuciones y observaciones institucionales.

La migración se probó en `mora_test`; no se aplicó a la base de demostración en esta
iteración. No se agregó una ruta HTTP ni un botón de importación. El diseño y el
detalle actual de Cartera se mantienen; aún necesitan los ajustes de la iteración 4
antes de presentar correctamente estos nuevos registros.

## Identidad y actualización

- Una cédula válida identifica una persona entre fuentes. Para documentos locales
  anteriores a esta migración se buscan coincidencias normalizadas; si hay varias,
  se registra incidencia, sin fusionarlas.
- Un documento inválido permite conservar padrón/deuda sin contribuyente vinculado.
  El estado pendiente de vinculación se representa por `contribuyente_id = null`
  y la incidencia en la observación, no por una persona ficticia.
- Si un padrón vinculado llega con otra CI o sin documento, la fila queda pendiente;
  no se actualizan su deuda, titular ni historial.
- Una CI con nombre distinto conserva el nombre local y registra la discrepancia.
- Los CM duplicados en una misma página no se procesan arbitrariamente.
- Las coincidencias con padrones locales o de demostración requieren revisión;
  no se convierten automáticamente en registros institucionales.
- Repetir una importación actualiza por las claves naturales existentes. Una fila
  idéntica conserva las entidades y renueva la fecha de consulta exitosa.
- Las ausencias en la muestra no producen bajas. Se pueden acumular más de 200
  deudas entre ejecuciones si cambia la primera página del servicio.

## Precisión y procedencia

El cliente interpreta los tokens numéricos JSON como texto antes de decodificar,
evitando una conversión intermedia a punto flotante. Las observaciones conservan
esos valores numéricos exactos como cadenas; no son una copia byte por byte de la
respuesta. Los booleanos, nulos, cadenas vacías y campos ausentes se distinguen.

Los importes que no caben exactamente en `decimal(14,2)`, incluidas escalas mayores
a dos y notación exponencial, quedan como incidencias con el valor recibido.
No se redondean silenciosamente. Se admiten nulos, cero y ajustes negativos.

Los datos de contacto, dirección y procedencia, además de campos nuevos desconocidos,
quedan en `observaciones_institucionales.datos`. Todavía no se promueven a contactos
operativos ni se sustituyen correcciones locales. Observaciones y documentos no se
exponen en respuestas del importador ni mensajes de error.

## Ejecuciones y consistencia

Se usa `importaciones_institucionales`, separada del historial existente de pruebas
de conexión, para no presentar una conexión exitosa como una importación completada.
Cada observación referencia su ejecución, que aporta fuente, endpoint y fecha.
La iteración 3 integrará este seguimiento con la pantalla de Sincronización.

Cada origen registra estado `en_curso`, `ok`, `con_incidencias` o `error`, alcance
parcial, límite 100, fechas y resumen:

| Contador | Significado |
| --- | --- |
| `recibidas` | Filas de una página estructuralmente válida. |
| `procesadas` | Filas proyectadas a padrón/deuda, aun con incidencia de identidad no bloqueante. |
| `creadas` | Filas que crearon una deuda institucional. |
| `actualizadas` | Filas de deuda existente que cambiaron datos de persona, padrón o deuda. |
| `sin_cambios` | Filas existentes sin cambios de negocio; solo se refresca la fecha. |
| `con_incidencias` | Filas con al menos una incidencia, se hayan procesado o no. |

`procesadas = creadas + actualizadas + sin_cambios`. Los contadores representan
filas, no el número de personas creadas. Las observaciones registran el resultado
por fila; las bloqueadas quedan con resultado `pendiente`.

Las escrituras de cada origen están en una transacción: un error inesperado de
persistencia revierte toda esa página, incluidas sus observaciones, y deja la
ejecución en error. Las incidencias de validación previstas sí se conservan por
fila y no impiden procesar las demás. Un bloqueo transaccional PostgreSQL compartido
serializa escrituras de ambos orígenes para proteger identidades comunes. La red se
consulta fuera de esa transacción. Una respuesta anterior a una actualización ya
guardada no la sobrescribe. La exclusión de ejecuciones completas desde la interfaz
y su recuperación ante interrupciones se abordarán en la iteración 3.

## Verificación

Se ejecutó la suite completa del backend: **137 pruebas, 790 aserciones, aprobadas**.
Incluye 17 pruebas del importador y regresiones de Cartera, contribuyentes/padrones,
gestiones, auditoría, explorador y conexión institucional.

Casos cubiertos: 100 filas por fuente, una persona en ambas fuentes, repetición,
ausencia sin bajas, documentos inválidos/antiguos, nombres ausentes/discrepantes,
cambio de titular, precisión decimal JSON, campos desconocidos, contactos locales,
fechas inválidas, CM repetidos, documentos locales duplicados, timeout, formato
inválido, redirecciones, fallo independiente por origen y rollback de persistencia.

```sh
docker compose run --rm --no-deps api php artisan test
```

No se realizaron consultas institucionales reales ni importaciones en la base local
de demostración. La siguiente iteración incorpora ejecución autorizada y seguimiento;
la validación real continúa prevista para la iteración 5.
