# Cobros informados — Iteración 3: Sincronización y recuperación

## Operación desde la pantalla

En **Sincronización → Cobros informados**:

- Selección de GeoPagos, SUCIVE o ambos, fechas con calendario compartido y
  atajos de siete/treinta días completos. `Hasta` es exclusivo.
- **Importar cobros** consulta el rango elegido, en ventanas diarias.
- **Actualizar cobros** recupera huecos desde la primera fecha consultada,
  reconsulta el margen elegido (0–30 días, predeterminado 3) e incluye hoy.
  Para un origen sin consultas previas comienza treinta días atrás.
- El día actual queda provisional y se vuelve a consultar al actualizar.
- **Reintentar períodos pendientes** crea una ejecución nueva con los días no
  incorporados de la ejecución elegida; omite los que otra ejecución ya completó.
- Se muestran cobertura por origen, progreso, historial y detalle de cada día.
  Las incidencias se consultan al desplegarlas, paginadas de a cincuenta.
- Cada ejecución admite hasta 366 días por origen; intervalos mayores se dividen
  manualmente. El inicio duplicado se bloquea en la interfaz y en la base.

La actualización es una acción del operador. No se agregó una importación diaria
automática: el scheduler recupera ejecuciones interrumpidas, no inicia cargas.

## Qué significa cobertura

La cobertura se calcula por origen y día a partir del último intento de ese día.
Solo se consideran ventanas de un día sin filtros de personas/padrones.

Un período está incorporado cuando terminó `ok` o `con_incidencias`, tiene cero
filas rechazadas y no es provisional. Que falte vincular un padrón no bloquea la
cobertura: el cobro está guardado. Un rechazo, fallo o intento abierto sí impide
dar ese día por completo. Una reconsulta fallida vuelve a señalar el día pendiente.

La fecha «Cobertura continua hasta» es exclusiva y se detiene en el primer hueco;
no se salta un día fallido porque uno posterior haya terminado correctamente.
Las consultas realizadas por el comando de la iteración 2 también se consideran.
Cobertura significa respuesta del endpoint incorporada, no historial exhaustivo
de pagos ni conciliación de deuda.

## Backend y cola

- `ejecuciones_cobros` conserva solicitante, modo, tareas diarias, versiones,
  mensajes, vencimiento y fechas. Las importaciones se vinculan por `ejecucion_id`.
- Ejecución y primer trabajo se insertan en la misma transacción PostgreSQL,
  usando la conexión de cola `institucional`, que comparte la base de datos.
- Un trabajo `SincronizarDiaCobros` procesa un día de un origen. Al terminar,
  confirma su resultado y encola el siguiente en una misma transacción.
- Se reutilizan trabajador y cola institucionales. El timeout de cada trabajo
  es 600 segundos, menor que `retry_after=660`; el rango completo no depende de
  que un único trabajo de treinta días alcance a terminar en ese plazo.
- La ejecución admite una sola cadena activa. Entregas repetidas o tardías de
  un trabajo no vuelven a importar un día ya procesado.
- Se verifica autorización al comenzar cada día. Lectura y canal privado exigen
  usuario activo y `ver_sincronizacion`; iniciar exige también `sincronizar`.
- Inicio y cierre quedan registrados en auditoría.

## Recuperación y progreso

Cada página confirma sus observaciones, publica los contadores y renueva la
vigencia de la ejecución. Antes de proyectar cobros, el importador vuelve a
verificar bajo bloqueo que la ejecución sigue activa. Una respuesta HTTP tardía
de una ejecución recuperada no puede aplicar nuevos cobros.

`sincronizacion:recuperar`, ejecutado cada minuto por el scheduler existente,
cierra ejecuciones vencidas. Si el importador confirmó un día antes del corte,
se recupera su resultado persistido. Los días interrumpidos o no iniciados quedan
disponibles para reintentar. La recuperación es idempotente.

Los eventos `cobros.actualizados` usan el canal privado `sincronizacion`. Solo
transportan estados, períodos, contadores y mensajes sanitizados, no respuestas
originales ni documentos. Los snapshots largos se fragmentan en grupos de diez
tareas para respetar el tamaño de mensaje de Reverb. El navegador ensambla una
versión completa antes de mostrarla y descarta versiones anteriores.

No hay polling HTTP. Se lee el estado al abrir la pantalla y al suscribirse o
reconectarse; también existe actualización manual. Una respuesta HTTP tardía no
reemplaza una versión más reciente recibida por WebSocket. Si Reverb falla,
persistencia y cola siguen funcionando y la siguiente recuperación HTTP obtiene
el resultado.

## Rutas

- `GET /api/sincronizacion/cobros`: historial, cobertura, fechas sugeridas y clave
  pública de Reverb; respuesta `no-store`.
- `POST /api/sincronizacion/cobros`: modos `manual`, `actualizar` y `reintentar`;
  devuelve 202 o 409 si ya existe una ejecución activa.
- `GET /api/sincronizacion/cobros/{ejecucion}/incidencias?page=1`: incidencias
  paginadas, con origen/fecha/CM y mensajes, sin exponer datos del titular.

## Evidencia de validación

### Navegador y API real

Ejecución #1: siete días completos, `[2026-10-20, 2026-10-27)`, ambos orígenes:

1. Se detuvo temporalmente el trabajador y se inició desde el panel.
2. El POST devolvió 202 con catorce tareas y bloqueó nuevos inicios.
3. Se cerró la pestaña y se abrió otra; recuperó la ejecución en cola.
4. Al levantar el trabajador se recibieron las versiones 2–57 por WebSocket,
   en 112 fragmentos distintos, hasta completar los catorce períodos.
5. Hubo **cero GET de seguimiento** entre la suscripción y el resultado final.
6. Se consultaron incidencias, avanzando de la página 1 a la 2 de 19.
7. Se verificó la vista móvil a 390 px, sin desbordamiento horizontal de la página.

Cobertura mostrada: SUCIVE completo hasta 27/10 exclusivo; GeoPagos conserva seis
días pendientes por los rechazos de CM repetido ya identificados en la iteración 2.
El día 25 de GeoPagos está incorporado aunque sus cobros no tengan padrón local.

Ejecución #2: mismo rango de SUCIVE, con Reverb temporalmente detenido:

- Finalizó en el servidor mientras la pantalla estaba desconectada.
- Al reconectar automáticamente, se recibió **un único GET de recuperación**.
- La pantalla mostró el resultado completo y habilitó nuevamente el inicio.
- No recibió eventos de esa ejecución ni repitió la importación.

Trabajador, scheduler y Reverb quedaron nuevamente en funcionamiento.

### Comprobaciones automatizadas

- Backend completo: **177 pruebas, 1.284 aserciones aprobadas**.
- Frontend: **17 pruebas aprobadas**.
- Build frontend aprobado; lint sin errores y cuatro advertencias preexistentes.
- Pint aprobado en los archivos PHP nuevos y el importador modificado.

Las nuevas pruebas cubren cola real, autorización, fechas y límites, doble inicio,
versiones, auditoría, recuperación tras corte, respuestas tardías, reintento selectivo,
cobertura sin saltar huecos, margen de reconsulta, períodos provisionales, incidencias,
Reverb caído y ensamblado de fragmentos repetidos/desordenados.

## Siguiente iteración

La iteración 4 incorpora la consulta de cobros en los detalles de Cartera y
contribuyentes. La sincronización actual no descuenta importes ni cambia el estado
de las deudas.
