# Plan de implementación: sincronización mensual de pendientes

## Estado y alcance

Plan acordado para evolucionar la sincronización de pendientes de GeoPagos y SUCIVE. Las iteraciones 1 a 6 están implementadas en el código; su entrega y verificación se detallan debajo. La iteración 7 incorpora la validación integral de pendientes; por acuerdo posterior, la validación de canceladas queda para otra entrega.

Objetivos:

- Aprovechar los campos informados por la API en el modelo y en la interfaz.
- Mantener evidencia histórica sin duplicar el mismo JSON en cada consulta.
- Detectar pendientes ausentes y facilitar su revisión mediante consultas automáticas de canceladas.
- Ejecutar la carga completa automáticamente cada mes, con configuración administrable.
- Mantener las herramientas de prueba de diez registros exclusivamente en desarrollo.

## Decisiones acordadas

1. La programación inicial será el **día 1 de cada mes a las 02:00**, en `America/Montevideo`.
2. El administrador podrá activar, desactivar y modificar la programación desde un panel.
3. Se conservará el JSON recibido como evidencia, creando una nueva versión solo cuando cambie su contenido.
4. Cada sincronización conservará su registro de consulta y resultado, aunque reutilice una versión del JSON.
5. Los datos de uso funcional también se guardarán en columnas o relaciones del modelo: el JSON no sustituye esas tablas.
6. Una deuda ausente de una carga completa requiere revisión; su ausencia no equivale a un pago ni a saldo cero.
7. Se adopta la **opción B: consulta automática de canceladas y confirmación del usuario**.
8. Inicialmente se contempla el motivo `PAGO`. Un valor distinto o desconocido no debe interpretarse automáticamente como pago.
9. La carga de hasta diez pendientes por origen y la consulta de sus canceladas son exclusivamente de desarrollo. No estarán disponibles en producción, ni desde la interfaz ni invocando directamente la API.

## Situación actual de referencia

El flujo completo iniciado desde «Sincronizar pendientes»:

- Se ejecuta en segundo plano, primero para GeoPagos y luego para SUCIVE.
- Consulta todos los pendientes en páginas de hasta 1.000 registros. Un origen con 120.000 registros necesita aproximadamente 120 peticiones, salvo reintentos u otras variaciones.
- Identifica padrones por origen y CM, y crea o actualiza su deuda asociada.
- Clasifica resultados e incidencias y confirma la persistencia por página. Una falla posterior conserva las páginas previamente confirmadas.
- Al iniciar otra ejecución, vuelve a consultar desde el principio; no existe una reanudación automática por página en este flujo.
- Guarda una observación por cada registro recibido. Desde la iteración 2, referencia una versión del JSON y reutiliza el contenido idéntico dentro del mismo origen, endpoint y CM.
- Conserva la última deuda conocida si deja de aparecer. Desde la iteración 3, una descarga completa válida abre una revisión por ausencia sin modificar saldo ni estado local.
- Importa cobros por un circuito separado; estos no descuentan automáticamente el saldo de la deuda.

El respaldo JSON se incorporó en el commit `6181d2a` («Iteracion 2», 27/10/2026), mediante `observaciones_institucionales.datos`. Se conserva la información recibida, las incidencias y el resultado de procesamiento.

La infraestructura incluye Laravel Scheduler (`scheduler`), una cola y `worker-institucional`, además de PostgreSQL. Desde la iteración 5, habilitar la programación mensual del importador completo inhibe la programación genérica diaria anterior.

## Iteración 1 — Aprovechar los datos de pendientes

### Entrega implementada

- Migración `2026_11_13_120000_ampliar_datos_pendientes_y_contactos.php`: agrega los campos de deuda, dirección por padrón, estado de los campos de la última consulta y contactos sin contribuyente identificado, conservando los registros existentes.
- Los importes nuevos usan `decimal(14,2)` y se exponen como cadenas decimales. No modifican `importe_total` ni recalculan `IMPORTE_DEUDA`.
- Cada campo opcional distingue información válida, no informada e inválida. Los dos últimos estados conservan el último valor válido y se muestran en las fichas; los errores de campos opcionales no bloquean los demás datos válidos.
- Los contactos se pueden consultar, agregar, editar y eliminar desde las fichas de deuda y contribuyente, incluyendo los contactos del padrón sin titular identificado. Se reutiliza el permiso `editar_contactos`, junto con `ver_cartera`, y las escrituras quedan auditadas. Eliminar da de baja el registro.
- `contactos_institucionales` conserva referencias por origen y padrón mediante una clave normalizada inmutable del dato recibido. Esto evita recrear contactos corregidos o eliminados, incluso cuando la API coincide con un contacto local preexistente. La procedencia se muestra sin sobrescribir el contacto local. La deduplicación se realiza dentro del ámbito del padrón y, con identidad segura, frente a contactos locales del contribuyente.
- Se muestran el origen y la persona informada sin atribuir contactos de identidad discrepante al titular. Se mantienen las reglas anteriores que dejan pendiente la actualización de una deuda ante un conflicto de identidad.
- Las cantidades, años, importes y dirección se consultan desde sus columnas. `COD_CONTRIBUYENTE` continúa exclusivamente en el JSON.
- Verificación: 59 pruebas de backend y 447 aserciones aprobadas en importación de pendientes, iteración 1, cartera, contribuyentes/padrones, circuito institucional y gestiones. Compilación TypeScript/Vite correcta; lint del frontend sin errores, con advertencias preexistentes.

**Activación:** aplicar las migraciones con `php artisan migrate` en el contenedor del backend y reiniciar los workers para cargar el código actualizado. La migración se verificó en la base de pruebas; no se aplicó a la base de uso de la aplicación durante esta implementación. No requiere completar datos desde JSON históricos.

### Trabajo

- Revisar la semántica de los campos por origen y definir su destino en el modelo.
- Agregar las columnas y relaciones necesarias, con migraciones que conserven los datos existentes.
- Actualizar validación, importación, consultas y fichas para utilizar los campos nuevos.
- Preservar decimales exactos y distinguir valores nulos, vacíos y cero.
- Incluir el CRUD de teléfonos y correos, también para contactos importados, con baja lógica y protección de modificaciones manuales frente a nuevas sincronizaciones.

| Campos de la API | Destino propuesto / tratamiento |
| --- | --- |
| `CANT_FACT_VENC`, `CANT_FACT_CON_DEUDA` | Cantidades informadas en la deuda. |
| `ANIO_DESDE`, `ANIO_HASTA`, `CANT_ANIOS_DEUDA` | Resumen de años informado en la deuda. |
| `DEUDA_FACTURAS`, `SALDO_A_FAVOR`, `CREDITO_DESCONTADO` | Desglose monetario de la deuda, en columnas decimales. |
| `COD_CONTRIBUYENTE` | Confirmado en el ejemplo de facturas pendientes de SUCIVE, incluidos valores nulos. Se conserva en el JSON; no se asume equivalencia entre orígenes ni se usa para identificar personas. |
| `TELEFONO`, `EMAIL` | Incorporar y mostrar como contactos informados por la API, identificando el origen, evitando duplicados y sin sobrescribir contactos cargados o verificados por usuarios. Los valores vacíos no borran contactos existentes. |
| `DIRECCION`, `NUMERO_PUERTA` | Guardar en `padrones` y mostrar como «Dirección del padrón», indicando que es información proveniente de la API. |

Ya se aprovechan identidad, datos básicos del padrón, `IMPORTE_DEUDA`, `DEUDA_DESDE`, `ULTIMO_VENCIMIENTO`, `TRIBUTOS_DEUDA`, `ANIOS_DEUDA` y `CONVENIO`, sujetos a las validaciones actuales.

No se asumirá que `DEUDA_FACTURAS` equivale al campo local `importe_total` sin confirmar su significado. Tampoco se recalculará el importe informado restando nuevamente créditos o saldos sin conocer las reglas de la API.

### Aclaraciones acordadas para esta iteración

- **Dirección:** cada padrón conserva su propia dirección y número de puerta. Las deudas acceden a esos datos mediante su relación con el padrón; no se repiten en cada deuda ni se asignan como domicilio único del contribuyente. Asociarlos al padrón es una decisión del proyecto; el significado exacto de los campos todavía no fue confirmado por el proveedor.
- **Contactos y procedencia:** los teléfonos y correos informados se guardarán y mostrarán vinculados al padrón, incluso cuando no sea posible identificar con seguridad a la persona o su identidad difiera de la del titular. Se mostrarán como «Contacto informado por GeoPagos/SUCIVE para este padrón», indicando el origen concreto y la persona informada cuando esté disponible. No se atribuirán automáticamente al titular; también podrán vincularse al contribuyente cuando la identidad coincida de forma segura.
- **CRUD de contactos:** el usuario podrá agregar, consultar, editar y eliminar teléfonos y correos, incluidos los importados. La eliminación será una baja lógica para conservar trazabilidad. Una sincronización posterior no restaurará contactos eliminados ni sobrescribirá correcciones manuales. Estas operaciones forman parte del alcance de la iteración 1.
- **Cambios de contactos en la API:** un teléfono o correo nuevo se incorporará sin duplicados, conservando los anteriores y su procedencia y respetando las bajas y correcciones manuales. Los contactos importados no se marcarán automáticamente como principales ni verificados. Los valores vacíos no borrarán contactos existentes.
- **Campos nuevos ausentes, vacíos o inválidos:** cero es un valor válido y se distingue de «sin información». Si una consulta posterior omite un campo o lo informa nulo o vacío, se conservará el último valor válido y se indicará que no fue informado en la última consulta. Si informa un valor inválido, se registrará la incidencia sin sobrescribir el valor válido. Sin un valor válido anterior, no se inventará uno ni se sustituirá por cero. El JSON conservará la diferencia exacta entre campo ausente, nulo y vacío.
- **Base de datos actual:** el usuario informó que todavía no realizó ninguna sincronización y no tiene datos importados. No se requiere completar los nuevos campos desde JSON históricos para esta instalación; se cargarán desde la primera sincronización. Las migraciones deben conservar cualquier dato existente.
- **Código de contribuyente:** el ejemplo aportado por el usuario el 16/11/2026 confirma `COD_CONTRIBUYENTE` en `/sucive/facturas/pendientes`, con números y valores nulos. El usuario confirmó que no se debe equiparar el código entre peticiones de distintos orígenes. Su estabilidad, unicidad y destino estructurado siguen pendientes; se conserva en el JSON y no se utiliza para identificar o fusionar personas.
- **Alcance confirmado:** el ejemplo inicial de `/sucive/convenios/pendientes` fue corregido por el usuario. Esa petición y sus campos específicos no se integran en estas iteraciones. El ejemplo correcto de facturas pendientes no requiere agregar nuevos campos funcionales a la iteración 1.

### Criterios de aceptación

- Los nuevos campos acordados se guardan y pueden consultarse desde sus tablas, además de conservarse en el JSON.
- La reimportación no duplica personas, padrones, deudas o contactos.
- Se preservan los datos locales según reglas explícitas de actualización y procedencia.
- Las fichas muestran los datos incorporados y los importes mantienen precisión decimal.
- El usuario puede crear, consultar, editar y dar de baja teléfonos y correos locales o importados; una reimportación respeta las correcciones manuales y no reactiva los eliminados.
- Los contactos informados para un padrón son visibles aunque la identidad sea desconocida o discrepante, sin atribuirlos indebidamente al titular.
- Los campos nuevos conservan el último valor válido ante respuestas ausentes, nulas, vacías o inválidas, con el estado o la incidencia correspondiente visible y sin confundir cero con falta de información.
- `COD_CONTRIBUYENTE` permanece en el JSON y no interviene en las reglas de identidad de esta iteración.

## Iteración 2 — Versionar el JSON sin repetirlo

### Entrega implementada

- `versiones_pendientes_institucionales` conserva el JSON canónico y su SHA-256, separado por fuente, endpoint y CM. `observaciones_institucionales.version_id` referencia esa evidencia y mantiene importación, posición, resultado, incidencias y vínculos a padrón/deuda. Se elimina la copia de `datos` de cada observación.
- Una consulta idéntica reutiliza la versión; A → B → A conserva tres consultas y dos contenidos. La fecha de consulta procede de la importación, y los registros procesados siguen actualizando su fecha institucional aunque no cambien.
- Se comparan todos los campos: se ordenan las claves de objetos de forma estable y se normalizan sus escapes y espacios de formato. Se conservan el orden de las listas, objetos vacíos frente a listas vacías, tipos, nulos, vacíos, campos ausentes y claves repetidas. La representación numérica recibida se conserva sin pasar por `float`: `1`, `1.0` y `1e0` se consideran representaciones distintas.
- El cliente mantiene la proyección numérica textual para importar con precisión, pero obtiene la evidencia desde la respuesta original. Por tanto, número y cadena numérica generan versiones distintas. Los metadatos de paginación no forman parte de la versión de una fila.
- Sin CM válido se crea evidencia independiente por observación; no se agrupan registros bajo una identidad desconocida. Los rechazos con CM válido también conservan su JSON y resultado, sin depender de que exista un padrón.
- La ficha de deuda ofrece historial paginado mediante `/api/padrones/{padron}/historial-pendientes`, con permiso `ver_cartera`. Las incidencias de sincronización permiten consultar el JSON incluso para registros sin identidad. El JSON histórico se entrega como texto para evitar redondeos en PHP/JavaScript.
- Las lecturas de última observación y la selección de canceladas de una carga de prueba utilizan la versión referenciada.
- La migración `2026_11_16_120000_versionar_json_de_pendientes.php` recorre el historial en lotes de 500, conserva las consultas y permite restaurar su JSON con `down()`. No elimina historial. Los números que el importador anterior ya había convertido a cadenas se conservan así: sus tipos originales no pueden recuperarse; una primera reconsulta puede generar una nueva versión por esta diferencia.
- Verificación: pruebas de importación, iteraciones 1 y 2, circuito institucional, cartera, padrones/contribuyentes y cobros; incluye repetición, reaparición, rechazo, tipos, precisión, permisos, paginación y migración/reversión con más de 500 observaciones. Compilación TypeScript/Vite correcta y lint del frontend sin errores (advertencias preexistentes).

**Activación:** detener los procesos que importan pendientes antes de cambiar el esquema, aplicar las migraciones con `docker compose exec -T api php artisan migrate` y reiniciar los workers con el código actualizado. La migración se verificó en la base de pruebas; no se aplicó a la base de uso de la aplicación durante esta implementación.

### Trabajo

- Separar las versiones de la respuesta de los registros de consulta de cada sincronización.
- Conservar una versión inicial y crear otra cuando cambien los datos recibidos.
- Comparar todos los campos, incluidos los que todavía no se proyectan al modelo.
- Definir una representación estable para comparar: el orden de las claves no debe producir versiones falsas. Las reglas para tipos, nulos, vacíos y campos ausentes deben ser explícitas.
- Vincular cada consulta con su versión, resultado, incidencias y entidades afectadas.
- Actualizar la última consulta aunque no existan cambios.
- Adaptar las lecturas del historial y de las cargas de prueba a esta estructura.
- Preparar la migración del historial existente sin perder consultas, versiones ni incidencias; definir cómo tratar registros sin identificador válido.

### Criterios de aceptación

- Dos consultas idénticas generan dos registros de consulta, pero reutilizan el JSON almacenado.
- Un cambio real genera una versión nueva y deja consultable la anterior.
- Se conserva la pertenencia de cada registro a su ejecución.
- Los registros rechazados siguen siendo investigables.
- La migración del historial preserva los vínculos y los resultados anteriores.

## Iteración 3 — Detectar pendientes que dejaron de aparecer

### Entrega implementada

- `AusenciasPendientes` evalúa cada origen al finalizar la descarga, dentro de la misma transacción que confirma su estado final y bajo el bloqueo de escritura del importador. Se vuelve a comprobar la cancelación antes de evaluar. Un error revierte las marcas y casos de esa evaluación, conservando las páginas previamente importadas.
- `deudas` conserva `ultima_presencia_en`, `ultima_presencia_importacion_id` y `ausencia_detectada_en`. La presencia se identifica por fuente y CM, aunque el registro tenga incidencias o no se haya podido actualizar la deuda.
- Una fila sin CM válido bloquea las nuevas ausencias únicamente de su origen. Los CM duplicados también bloquean la inferencia de ausencias, ya que pueden ocultar registros omitidos por la paginación. Las presencias identificables se conservan en ambos casos.
- Las cargas limitadas, canceladas, fallidas o incompletas no evalúan ausencias ni reapariciones. Si existe una importación posterior del mismo origen y endpoint, se omite la evaluación anterior para no aplicar una foto desactualizada.
- Solo participan deudas institucionales vistas en alguna carga completa. Una deuda conocida únicamente por una carga de prueba no se marca ausente. La migración recupera las últimas presencias de cargas completas históricas, sin generar casos retrospectivos; las ausencias se detectan a partir de la próxima carga completa válida.
- `revisiones_pendientes` conserva la importación que detectó el caso, última presencia previa, importe informado, estado, motivo y caso anterior. Un índice único impide más de una revisión abierta por deuda. La ausencia persistente conserva el mismo caso y la fecha inicial.
- Una reaparición finaliza una revisión abierta por ausencia como «Finalizada por reaparición», registra fecha/importación y conserva el historial. Una desaparición posterior abre otro caso vinculado. Si el caso anterior está resuelto, se conserva y se abre una revisión por reaparición tras resolución; no se modifica el estado local de la deuda. La resolución humana y sus permisos siguen siendo parte de la iteración 4.
- Cartera muestra una marca de revisión y ofrece filtros «Requiere revisión» y «Con reapariciones registradas». La ficha muestra fechas y los últimos 20 casos, indicando el total conservado. Listado, resumen y detalle usan el permiso existente `ver_cartera`.
- `evaluacion_ausencias` registra si se aplicó la evaluación o si fue bloqueada/omitida. El resultado se muestra en el resumen de cada origen en sincronización.
- Pruebas con respuestas simuladas: ausencias persistentes, reapariciones con datos inválidos, nuevos ciclos, separación por origen, CM desconocidos y duplicados, cargas limitadas/canceladas/fallidas/incompletas, importaciones desactualizadas, conservación de resoluciones, permisos/filtros, recuperación de presencia histórica y reversión transaccional ante fallos.

**Activación:** aplicar `2026_11_16_130000_detectar_ausencias_de_pendientes.php` con los procesos de importación detenidos y reiniciar los workers después. La migración se probó en la base de pruebas; no se aplicó a la base de uso durante esta implementación. La consulta automática de canceladas corresponde a la iteración 4.

### Trabajo

- Registrar la presencia de cada padrón en una ejecución completa, por origen.
- Marcar los ausentes como **«Requiere revisión: no informado en la última sincronización»** solo después de confirmar la integridad de la descarga del origen.
- Conservar el saldo anterior y las fechas de última presencia y detección de ausencia.
- Incorporar filtros y detalle de los casos que requieren revisión.
- Registrar la reaparición del pendiente y definir el tratamiento de revisiones abiertas o resueltas.
- Evitar abrir casos duplicados cada mes por la misma ausencia persistente.

### Criterios de aceptación

- Las cargas de prueba, canceladas, fallidas o incompletas no generan ausencias.
- Una falla en un origen no permite inferir ausencias en ese origen.
- La detección no marca la deuda como pagada ni pone su importe en cero.
- Una fila recibida con incidencias no se confunde automáticamente con un registro ausente; se define el tratamiento de identidades no reconocibles antes de confirmar ausencias.
- Las ausencias y reapariciones quedan trazables y filtrables.

## Iteración 4 — Consultar canceladas automáticamente y confirmar la resolución

### Entrega implementada

- La migración `2026_11_16_140000_resolver_pendientes_con_cobros.php` agrega consultas, intentos, confirmaciones, referencias de ausencia y el motivo informado del cobro. Conserva la evidencia y recupera el motivo desde la última observación válida histórica.
- Cada nueva ausencia encola una consulta por origen, CM y padrón, desde `DEUDA_DESDE` hasta mañana como límite exclusivo en `America/Montevideo`. `revisiones:encolar-cobros`, programado cada minuto, incorpora los casos ausentes abiertos anteriores que todavía no tienen consultas.
- Las consultas de revisión se ejecutan secuencialmente mediante un bloqueo global de PostgreSQL. Los errores transitorios tienen hasta tres intentos persistidos, separados por un minuto; los permanentes no se reintentan automáticamente. Se puede volver a consultar manualmente y se conservan todos los resultados.
- Una coincidencia válida con `MOTIVO_ANULACION = PAGO` habilita la confirmación humana. Se exige verificar explícitamente en el sistema institucional que toda la deuda esté saldada y registrar observaciones. Una nueva consulta en cola, fallida o sin coincidencias impide reutilizar evidencia anterior.
- El permiso `confirmar_pagos`, junto con `ver_cartera`, protege consulta manual, confirmación y reversión. Se asigna inicialmente a Administrador y Aprobador, conservando los cuatro roles existentes.
- Cartera ofrece **Activas** y **Pagadas**. La confirmación excluye la deuda de los totales activos y de nuevas gestiones, conserva los importes institucionales y muestra usuario, fecha y evidencia. Los importes de Pagadas se identifican como históricos.
- La reversión exige motivo, restaura el estado anterior y reabre la revisión. Si una deuda pagada reaparece, vuelve a Activas con estado `en_revision`, manteniendo la confirmación anterior y su vínculo con la importación de reaparición. Las decisiones quedan auditadas.
- La ficha permite actualizar el estado de las consultas y consultar sus intentos, incidencias, cobros y confirmaciones históricas. Ningún cobro parcial o histórico cierra automáticamente una deuda.
- Verificación: **109 pruebas de backend y 5.471 aserciones aprobadas**, incluidas 15 pruebas específicas de resolución, cola real, exclusión concurrente, permisos, reversión, reaparición y evidencia desactualizada. Compilación del frontend correcta; lint sin errores y con siete advertencias preexistentes. Las respuestas institucionales utilizadas en pruebas fueron simuladas.

**Activación:** detener los procesos de importación y el scheduler antes de modificar el esquema, aplicar `docker compose exec -T api php artisan migrate` y reiniciar los workers y el scheduler con el código actualizado. La migración se verificó en la base de pruebas; no se aplicó a la base de uso durante esta implementación. El scheduler encolará los casos anteriores sin consulta; también puede ejecutarse `php artisan revisiones:encolar-cobros` manualmente. La programación mensual corresponde a la iteración 5.

### Flujo acordado: opción B

1. Una carga completa válida detecta un pendiente ausente.
2. Se abre o actualiza su caso de revisión.
3. Se encola una consulta de canceladas por **origen, CM y padrón**.
4. Se utiliza como fecha inicial `DEUDA_DESDE` y como fecha final hoy incluido. Si el límite final de la API es exclusivo, se envía el día siguiente.
5. Se guarda la evidencia y se clasifica el resultado:
   - **Pago informado:** existe una coincidencia válida con motivo `PAGO`.
   - **Sin coincidencias:** la consulta completa no encontró canceladas correspondientes.
   - **Consulta fallida:** no se pudo completar y requiere reintento.
6. El usuario revisa la evidencia y confirma la resolución de la deuda.
7. Se registra usuario, fecha, decisión, observaciones y evidencia utilizada.

### Trabajo

- Incorporar `MOTIVO_ANULACION` al modelo de cobros y a la interfaz.
- Mostrar número de cobro, fecha, importe, motivo y vínculo al padrón.
- Tratar valores distintos de `PAGO` como información pendiente de interpretación, sin descartarlos ni atribuirles automáticamente un pago.
- Mantener paginación, prevención de duplicados, control de concurrencia y reintentos acotados.
- Realizar las consultas individuales únicamente para los casos de revisión, no para toda la cartera mensual.
- Permitir volver a consultar un caso y conservar los intentos y resultados.
- Definir las resoluciones disponibles, sus permisos y efectos antes de implementarlas. La confirmación por lote se evaluará después de establecer esas reglas.

### Límites de interpretación

Un cobro puede ser anterior o parcial. Que un pendiente desaparezca y exista un `PAGO` no demuestra por sí solo que toda la deuda esté saldada. Además, el contrato documentado informa el último cobro por padrón del período; no debe presentarse como un historial exhaustivo de pagos sin confirmar un cambio de contrato.

Hasta la confirmación del usuario se conserva el saldo anterior y no se cancela automáticamente la deuda. La confirmación cambia el estado a `pagada` y la visibilidad a Pagadas, conservando el último importe institucional como información histórica.

### Criterios de aceptación

- Un pago encontrado genera evidencia para revisión, no un cierre automático.
- Una respuesta vacía se distingue de una consulta fallida.
- Una coincidencia de otro origen o CM no resuelve el caso.
- Los reintentos no duplican cobros ni casos de revisión.
- Toda resolución es atribuible a un usuario y consultable en el historial.

## Iteración 5 — Sincronización mensual automática

### Entrega implementada

- `sincronizacion:mensual` comprueba cada minuto el mes actual en `America/Montevideo`, con fecha prevista el día 1 a las 02:00. Se habilita mediante `SINCRONIZACION_MENSUAL=true`; por defecto permanece desactivada hasta aplicar la migración y preparar los servicios.
- Si el servicio estuvo apagado, recupera únicamente el mes actual una vez alcanzado su horario. No genera ejecuciones retrospectivas por meses anteriores. Una sincronización manual no acredita el período mensual.
- La ejecución automática importa todos los pendientes de GeoPagos y después SUCIVE mediante el mismo job, controles de integridad, ausencias y consultas de revisión del circuito manual. No depende de una cuenta ni de una sesión.
- Un bloqueo transaccional compartido con las solicitudes manuales y un índice único del período evitan duplicados y superposición. Si hay otra ejecución activa, el período todavía no se registra y se vuelve a comprobar en el próximo minuto.
- La migración `2026_11_16_150000_programacion_mensual_pendientes.php` conserva el historial existente y agrega tipo de disparo, período, fecha prevista, inicio efectivo del procesamiento y vínculo al intento anterior. Las ejecuciones mensuales tienen usuario nulo y se auditan como **Sistema — programación mensual**.
- Los fallos, vencimientos o cancelaciones no disparan otra carga mensual automática. Se conservan los lotes y el resultado por origen. El inicio efectivo permite distinguir un trabajo encolado que no llegó a ejecutarse de uno interrumpido durante el procesamiento. Se mantienen los límites de cola existentes: 30 minutos para comenzar, 15 minutos sin avance y seis horas de timeout del worker.
- Desde el detalle del historial, un usuario con `ver_sincronizacion` y `sincronizar` puede reintentar solamente los orígenes fallidos o pendientes. Los orígenes correctos, incluidos los terminados con incidencias, no se repiten. El reintento comienza por la primera página, conserva período y vínculo anterior, y no puede duplicarse mediante una solicitud repetida. Si vuelve a fallar, se puede reintentar esa nueva ejecución.
- La programación diaria anterior, su comando y sus trabajos automáticos todavía en cola se omiten cuando está habilitada la mensual. Un proceso que ya estaba ejecutándose debe detenerse durante la activación.
- La configuración desde la interfaz sigue correspondiendo a la iteración 6. En esta entrega los errores se comunican en el historial y el detalle de ejecución.
- Verificación: suite completa de backend aprobada, **295 pruebas y 6.738 aserciones**, incluidas 11 pruebas específicas de la programación mensual, zona horaria, recuperación, exclusión, reintentos, permisos, cola real y migración. Compilación TypeScript/Vite correcta, lint sin errores (siete advertencias preexistentes) y formato PHP verificado. Se utilizaron respuestas institucionales simuladas.

**Activación:** con importadores y scheduler detenidos, aplicar `docker compose exec -T api php artisan migrate`, habilitar `SINCRONIZACION_MENSUAL=true` en el entorno del backend, actualizar la caché de configuración si corresponde y reiniciar `worker-institucional` y `scheduler`. La primera comprobación puede recuperar inmediatamente el mes actual si ya pasó su horario. La migración no se aplicó a la base de uso durante esta implementación.

### Trabajo

- Conectar Laravel Scheduler con el flujo completo de pendientes y su cola institucional.
- Establecer inicialmente **día 1, 02:00, `America/Montevideo`**.
- Identificar el disparo automático sin depender de una sesión de usuario activa.
- Registrar el período programado, inicio, avance, finalización y fallos.
- Evitar tanto la simultaneidad entre ejecuciones manuales y automáticas como la duplicación de un período mensual.
- Recuperar una ejecución programada que no inició porque el servicio estaba apagado.
- Definir reintentos acotados, tiempos de ejecución, recuperación de interrupciones y comunicación de fallos.
- Revisar la programación genérica existente para evitar duplicar responsabilidades.

### Criterios de aceptación

- El período mensual genera una única ejecución efectiva, incluso ante múltiples comprobaciones del programador.
- Una ejecución en curso no se superpone con otra carga de pendientes.
- La recuperación diferencia una ejecución omitida de una que inició y falló.
- Las ejecuciones automáticas son visibles en el historial y aplican las mismas reglas de integridad que las manuales.

## Iteración 6 — Panel de configuración para administradores

### Entrega implementada

- Nueva pestaña **Configuración → Sincronización**, visible únicamente para usuarios con rol Administrador. Los endpoints GET/PUT `/api/configuracion/sincronizacion` también exigen ese rol; disponer de permisos de sincronización o administración nominales sin el rol no concede acceso.
- La migración `2026_11_16_160000_configurar_programacion_mensual.php` crea una configuración única en la base, con activación, día, hora, versión y autor/fecha del último cambio. Copia una sola vez la activación anterior de `SINCRONIZACION_MENSUAL` y utiliza día 1 a las 02:00 inicialmente. Después el entorno no sobrescribe la configuración guardada.
- La misma función calcula el horario del scheduler y la próxima ejecución mostrada. La zona es `America/Montevideo`; los días 29, 30 o 31 inexistentes se ajustan al último día del mes, incluidos años bisiestos. El panel muestra explícitamente los períodos pendientes cuyo horario ya pasó y la espera por otra carga activa.
- El panel informa la última ejecución mensual (incluidos reintentos), resultado, fechas, último cambio de configuración y acceso a la pantalla de sincronización e historial. El estado puede actualizarse manualmente; los datos mostrados corresponden a la configuración guardada.
- Desactivar impide nuevas ejecuciones automáticas sin cancelar las encoladas o iniciadas. Un cambio de horario no vuelve a ejecutar un período ya registrado. Si el nuevo horario del mes actual ya pasó y el período no fue registrado, se encola en la siguiente comprobación, cuando no haya otra carga activa.
- Lectura de configuración y encolado comparten el bloqueo transaccional con su edición y con las cargas manuales. Los cambios tienen control de versión para evitar que dos administradores sobrescriban sus ediciones y se auditan con valores anteriores/nuevos, usuario y fecha.
- La programación diaria anterior queda inhibida mientras exista el panel mensual, aun cuando el administrador desactive la mensual, evitando que esa acción active otro circuito automático.
- Verificación: suite completa de backend aprobada (**302 pruebas y 6.808 aserciones**), siete pruebas específicas del panel y 26 pruebas de frontend aprobadas. Compilación correcta, lint sin errores (siete advertencias preexistentes) y formato PHP verificado. Se comprobó el formulario y su guardado en navegador con respuestas simuladas, incluida la vista móvil. Las pruebas específicas se repitieron tras ajustar el orden de bloqueos de guardado.

**Activación:** aplicar la nueva migración con importadores y scheduler detenidos y reiniciarlos con el código actualizado. Luego administrar la programación desde la aplicación, sin reinicios por cada cambio. La migración se verificó en la base de pruebas; no se aplicó a la base de uso durante esta implementación.

Ubicación implementada: **Configuración → Sincronización**.

### Funcionalidad

- Activar o desactivar la sincronización automática.
- Configurar día del mes y hora de ejecución.
- Mostrar explícitamente la zona horaria de Uruguay.
- Mostrar próxima ejecución, última ejecución, resultado y acceso al historial.
- Guardar la configuración en la base de datos y aplicarla sin editar archivos ni redesplegar.
- Auditar quién cambió la configuración, cuándo y cuáles fueron los valores anteriores y nuevos.
- Validar días inexistentes en algunos meses y definir su comportamiento antes de habilitarlos.

### Criterios de aceptación

- Solo administradores pueden modificar la programación, también mediante llamadas directas al backend.
- Los cambios se reflejan en la próxima ejecución mostrada y en la planificación real.
- Desactivar impide nuevas ejecuciones programadas; se define por separado el comportamiento de una ejecución ya iniciada.
- Los textos y errores son claros, en español, y la interfaz sigue los componentes compartidos del proyecto.

## Iteración 7 — Validación integral durante el desarrollo

### Entrega de pendientes

- Se incorporan un generador sintético por página, pruebas de regresión multipágina y un ejecutor de volumen/recuperación con API HTTP local, PostgreSQL y workers en procesos independientes.
- La referencia de volumen adoptada es 120.000 pendientes por origen, configurable. El ciclo comprende carga inicial, repetición mensual, cambios en el 1 %, ausencias y reapariciones, con comprobaciones de versiones, observaciones, entidades y saldos.
- La recuperación utiliza interrupciones reales mediante `SIGKILL` tras confirmar páginas, errores HTTP, JSON inválido y reintentos desde la primera página. Incluye exclusión de trabajadores y programación mensual concurrente.
- Se conserva evidencia de tiempos, memoria, sentencias SQL, peticiones HTTP y crecimiento físico del historial. Los escenarios se ejecutan en bases exclusivas de validación; las consultas de canceladas encoladas no se consumen.
- Las herramientas temporales permanecen disponibles. La validación integral de canceladas se posterga por decisión del usuario; no se modifica su circuito operativo.
- Instrucciones, alcance y resultados: [Validación de pendientes — Iteración 7](validacion-pendientes-iteracion-7.md).
- Verificación: **304 pruebas de backend y 6.838 aserciones**, 26 pruebas de frontend, compilación y formato PHP correctos; lint sin errores (siete advertencias preexistentes). La corrida real con 120.000 registros por origen aprobó las cinco etapas en 75 minutos y 22 segundos, conservando 242.400 versiones y 1.197.600 observaciones. Las interrupciones con workers independientes también fueron aprobadas.
- El pico de memoria PHP de 196 MiB motivó configurar el worker institucional con un límite de 512 MiB y reciclado entre trabajos a partir de 256 MiB en ambos archivos Compose.

**Activación:** no hay migraciones nuevas. Con las importaciones detenidas, recrear `worker-institucional` para aplicar su nuevo límite de memoria (`docker compose up -d --force-recreate worker-institucional` en desarrollo). Las mediciones se realizaron en bases exclusivas; no se recreó el worker de uso de la aplicación durante esta implementación.

### Acuerdo actualizado sobre las herramientas de prueba

- Conservar durante el desarrollo los botones «Traer 10» / «Traer 10 c/u» y «Consultar cobros de la carga de prueba». Permiten probar desde la aplicación sin esperar una sincronización completa de aproximadamente 120.000 registros.
- La iteración 7 no retira estas herramientas: su alcance inmediato es validar volumen, interrupciones, recuperación y el circuito completo con datos simulados.
- Mantener la consulta de prueba vinculada únicamente a sus registros: hasta diez por origen, veinte si se cargaron ambos.
- Impedir que esas ejecuciones generen ausencias o acrediten la sincronización mensual completa.
- Las restricciones de entorno que ya existen se mantienen durante el desarrollo. La estrategia final para producción será retirar las herramientas temporales, no conservarlas indefinidamente detrás de `APP_ENV=local`.

### Cierre de desarrollo — Requisito previo a producción

- Retirar los botones, endpoints y lógica exclusivos de las cargas limitadas y de la consulta de cobros de prueba. Esta tarea se realizará al cerrar el desarrollo, no en la implementación inmediata de la iteración 7.
- Revisar trabajos encolados, reintentos y accesos indirectos para que no permitan ejecutar las herramientas retiradas.
- Conservar el historial existente y las pruebas automatizadas; retirar las herramientas no implica borrar los datos históricos.
- Mantener la sincronización completa manual con selección de origen, la programación mensual, el progreso, el historial y los reintentos operativos.
- No incorporar por ahora un botón de «probar sincronización» en producción.

La consulta automática de canceladas para casos ausentes sí será una función de producción. Su finalidad y selección de registros son distintas de la herramienta de prueba.

### Validación integral

- Probar con un volumen representativo de 120.000 pendientes y medir tiempos, memoria, escrituras y crecimiento del historial.
- Verificar una primera carga, una repetición sin cambios, una carga con cambios, ausencias y reapariciones.
- Simular interrupciones, fallos por origen, respuestas inválidas y recuperación del servicio.
- Verificar límites de concurrencia en las consultas de canceladas y el cumplimiento del contrato de la API.
- Comprobar permisos, configuración y registro de decisiones. La verificación de la retirada efectiva de las herramientas temporales corresponde al cierre de desarrollo previo a producción.

## Dependencias y forma de entrega

Orden propuesto: **1 → 2 → 3 → 4 → 5 → 6 → 7**.

Cada iteración incluirá migraciones cuando correspondan, pruebas de comportamiento y revisión del resultado antes de avanzar. Los botones de prueba permanecen disponibles durante la iteración 7 y el resto del desarrollo. Su retirada es una tarea explícita de cierre y un requisito previo a cualquier publicación en producción.

## Definiciones pendientes antes de implementar cada parte

- Definir estabilidad, unicidad, significado y eventual destino estructurado de `COD_CONTRIBUYENTE` por origen. Su presencia con valores nulos está confirmada en el ejemplo de facturas pendientes de SUCIVE; no bloquea el versionado.
- Política definitiva de conservación histórica. La iteración 2 resuelve versiones, referencias y registros inválidos sin eliminar historial.
- Las reglas de identificación y ausencia quedaron adoptadas en la iteración 3; la iteración 4 conecta confirmaciones, reversión y reapariciones con ese historial.
- Resoluciones, permisos y efectos adoptados en la iteración 4: confirmación humana, importes conservados y separación Activas/Pagadas.
- Límites adoptados en la iteración 4: consultas de revisión secuenciales y hasta tres intentos por error transitorio.
- La iteración 5 adopta identidad de sistema, recuperación solo del mes actual y errores visibles en el historial. Cualquier notificación externa adicional queda pendiente de definición.
- La iteración 6 adopta último día del mes cuando el día elegido no existe, cambios sin repetir períodos registrados y desactivación sin cancelar trabajos encolados o iniciados.

Estas decisiones no cambian los acuerdos principales: importación mensual automática, evidencia versionada, revisión asistida con confirmación humana y herramientas de prueba excluidas de producción.
