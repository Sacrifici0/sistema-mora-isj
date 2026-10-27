# Sprint 2 — Iteración 3: ejecución y seguimiento por WebSocket

Fecha: 27/10/2026.

## Flujo

1. `POST /api/sincronizacion/importaciones` crea una ejecución y un trabajo en la
   cola de PostgreSQL dentro de la misma transacción. Responde 202 sin consultar
   la API institucional. Una ejecución activa devuelve 409 y su estado actual.
2. `SincronizarPendientes` consulta e importa los dos orígenes independientemente,
   con el límite de 100 pendientes por origen de la iteración 2.
3. Los cambios se guardan en `ejecuciones_sincronizacion` y se publican mediante
   `AvanceSincronizacion` (`ShouldBroadcastNow`). No esperan otra cola de broadcasting.
4. El navegador escucha `sincronizacion.actualizada` en `private-sincronizacion`.
   Se comunican inicio, consulta, procesamiento, resultado por origen y finalización.
5. Los contadores de persistencia se publican al confirmar la página del origen,
   no mientras la transacción todavía puede revertirse. No se inventa un porcentaje
   de avance por filas durante la solicitud institucional.

## Recuperación sin polling

`GET /api/sincronizacion/importaciones` devuelve las últimas 20 ejecuciones y la
clave pública Reverb. Se consulta al abrir la pantalla y después de suscribirse;
la segunda lectura cierra la ventana entre la primera respuesta y la suscripción.
Al reconectar se vuelve a recuperar una vez el estado persistido. Un botón permite
actualizar manualmente. El frontend no usa intervalos ni transportes HTTP de respaldo:
`enabledTransports` contiene únicamente `ws` y `wss`.

Cada ejecución incluye una versión creciente. Al combinar eventos y respuestas
HTTP se conserva la versión más reciente: una respuesta tardía no puede devolver
el estado visual de «Completada» a «En curso». Cerrar la pestaña no cancela el trabajo.

Si falla la publicación a Reverb, el resultado queda persistido; se registra un
mensaje técnico sin datos personales y puede recuperarse por lectura manual o al
reconectarse. La lectura manual no reinicia la importación.

## Permisos y datos publicados

- Lectura y suscripción: cuenta activa con `ver_sincronizacion`.
- Inicio: además requiere `sincronizar`; el trabajo vuelve a verificar permisos
  y estado de la cuenta antes de consultar al servicio.
- Sanctum autoriza el canal por `POST /api/broadcasting/auth`, con sesión y CSRF.
- Los eventos contienen estado, fechas, contadores y errores sanitizados, nunca
  cédulas, nombres, contactos, cuerpos institucionales ni secretos.
- Inicio y finalización quedan en auditoría con el usuario solicitante.

## Cola, exclusión y fallos

- Servicio `worker-institucional` en ambos archivos Compose, conexión y cola
  `institucional`. Sigue existiendo el trabajador de la cola general.
- La inserción de ejecución/trabajo es atómica porque ambos usan la misma conexión
  PostgreSQL. Un bloqueo de inicio y un índice único parcial impiden dos ejecuciones
  activas, incluso entre usuarios o pestañas diferentes.
- El trabajo reclama la ejecución mediante transición condicional de `en_cola`
  a `en_curso`; una entrega repetida no vuelve a importar una ejecución finalizada.
- Timeout: 600 s; `retry_after`: 660 s; un intento por tarea; `failOnTimeout=true`.
  La ventana contempla los reintentos HTTP de 120 s por origen. Un error de un origen
  permite procesar el otro; la ejecución global informa error y conserva ambos resultados.
- `failed()` cierra y libera la ejecución con un mensaje sanitizado.
- El comando `sincronizacion:recuperar`, programado cada minuto en el servidor,
  recupera trabajos interrumpidos que no llegaron a ejecutar `failed()`. No hace
  consultas a la API institucional ni polling desde el navegador.
- Espera máxima en cola: 30 minutos. Ventana de ejecución: 15 minutos desde la
  reclamación, mayor que el timeout y la reserva de cola. Un trabajo tardío cuya
  ejecución ya fue cerrada no vuelve a importar.
- La recuperación conserva resultados de origen ya confirmados y marca las
  importaciones de origen aún abiertas como error. Nunca cancela deudas por ausencia.

## Persistencia y pantalla

La migración `2026_10_27_130000_ejecuciones_sincronizacion` crea la ejecución global
y vincula las importaciones por origen mediante `ejecucion_id`. Las pruebas de
conexión siguen en su historial anterior, separado de las importaciones.

La pantalla muestra alcance parcial, disponibilidad del WebSocket, estado por
origen, contadores confirmados y últimas ejecuciones. Se aplicaron las migraciones
de las iteraciones 2 y 3 al entorno local. No se cambió el diseño de Cartera:
su adaptación funcional a los datos institucionales corresponde a la iteración 4.

## Verificación automatizada

- Backend completo: 146 pruebas, 881 aserciones aprobadas.
- Frontend: 13 pruebas aprobadas; incluye eventos duplicados/desordenados y
  respuestas HTTP tardías frente a una finalización recibida por WebSocket.
- Compilación frontend aprobada; lint sin errores, con cuatro advertencias previas.
- Pruebas nuevas: permisos de REST/canal, cola persistida real consumida por worker
  con HTTP simulado, doble inicio, fases, reentrega, fallo independiente por origen,
  recuperación de vencidas, permisos revocados y caída de Reverb.

```sh
docker compose exec api php artisan test
docker compose exec front npm test
docker compose exec front npm run build
docker compose exec front npm run lint
docker compose exec api php artisan sincronizacion:recuperar
```

Las pruebas de importación utilizan respuestas simuladas. La validación integrada
con registros institucionales reales sigue prevista para la iteración 5.

## Verificación en navegador

- Sesión real de Sanctum y suscripción privada a Reverb confirmadas.
- Evento sintético publicado desde Laravel y recibido en la pantalla sin solicitudes
  HTTP adicionales; el botón de inicio quedó deshabilitado durante la ejecución.
- Al reiniciar Reverb, el cliente volvió a autorizarse y realizó una única lectura
  de recuperación. Un snapshot simulado de versión superior actualizó la finalización.
- En la observación entre eventos no hubo polling HTTP. Se comprobó el panel a
  390 px con la barra lateral contraída, sin desbordamiento horizontal de la página.
- Se retiró la interceptación del snapshot y se recargó la pantalla: historial real
  vacío y conexión activa. Los eventos de prueba no se persistieron ni importaron deudas.
