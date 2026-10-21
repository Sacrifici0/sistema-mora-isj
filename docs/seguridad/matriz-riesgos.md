# Matriz de riesgos de seguridad

## Estado del documento

- Version: 0.3
- Fecha: 28/09/2026
- Estado: evaluacion inicial cualitativa y cuantitativa

Los valores de esta matriz son preliminares. Se basan en el relevamiento actual y
la arquitectura prevista con Nginx, Reverb/Echo y colas PostgreSQL en Docker Compose.
Deberan validarse con la Intendencia al confirmar usuarios, volumen, autenticacion,
integraciones e infraestructura de despliegue.

Documentos relacionados:

- [Plan SSDLC](plan-ssdlc.md).
- [Modelo de amenazas](modelo-amenazas.md).
- [Arquitectura del sistema](../modelado/arquitectura.md).
- [Preguntas pendientes](../reuniones/preguntas-proxima-reunion.md).

## Metodo de evaluacion

Cada riesgo recibe una puntuacion de probabilidad y otra de impacto. El riesgo
inherente representa la exposicion antes de implementar controles.

### Probabilidad

| Valor | Descripcion |
| --- | --- |
| 1 | Rara: requeriria condiciones excepcionales. |
| 2 | Poco probable: existen barreras naturales o acceso muy limitado. |
| 3 | Posible: puede ocurrir durante la operacion normal o ante un ataque viable. |
| 4 | Probable: existen multiples oportunidades o antecedentes comparables. |
| 5 | Casi segura: se espera que ocurra repetidamente sin controles. |

### Impacto

| Valor | Descripcion |
| --- | --- |
| 1 | Menor: efecto local, reversible y sin datos sensibles. |
| 2 | Bajo: interrupcion o exposicion limitada. |
| 3 | Moderado: afecta un proceso o conjunto acotado de registros. |
| 4 | Alto: afecta numerosos registros, operacion institucional o reputacion. |
| 5 | Muy alto: afecta datos sensibles, integridad financiera o continuidad general. |

### Nivel

El nivel se calcula como `probabilidad x impacto`.

| Resultado | Nivel |
| --- | --- |
| 1 a 4 | Bajo |
| 5 a 9 | Medio |
| 10 a 16 | Alto |
| 17 a 25 | Critico |

La puntuacion orienta la prioridad, pero no sustituye el analisis del contexto ni
las obligaciones institucionales.

## Criterios de tratamiento

| Nivel | Tratamiento inicial |
| --- | --- |
| Critico | No iniciar o liberar la actividad afectada hasta reducir o aceptar formalmente el riesgo. |
| Alto | Definir controles, responsable y fecha antes de la entrega afectada. |
| Medio | Tratar dentro del incremento o aceptar con justificacion y seguimiento. |
| Bajo | Registrar y revisar periodicamente. |

Tratamientos posibles:

- Mitigar: reducir probabilidad o impacto mediante controles.
- Evitar: eliminar la actividad que origina el riesgo.
- Transferir: asignar contractualmente parte del riesgo a un tercero, sin eliminar la responsabilidad propia.
- Aceptar: asumirlo de manera explicita, temporal y aprobada.

## Registro inicial

`Residual` permanece pendiente hasta que los controles se implementen y prueben.

| ID | Riesgo | Prob. | Impacto | Inherente | Nivel | Tratamiento y controles previstos | Responsable inicial | Estado | Residual |
| --- | --- | ---: | ---: | ---: | --- | --- | --- | --- | --- |
| R-01 | Acceso o divulgacion no autorizada de datos personales y financieros. | 3 | 5 | 15 | Alto | Autenticacion de usuarios (integracion institucional pendiente), MFA para privilegios, HTTPS/WSS, minimo de datos en respuestas/eventos, redaccion de logs y pruebas de acceso. | Equipo y responsable funcional | Abierto | Pendiente |
| R-02 | Un usuario accede a recursos, funciones o canales WebSocket fuera de su rol o alcance. | 3 | 5 | 15 | Alto | Matriz de permisos, autorizacion server-side de REST y canales privados, revocacion de suscripciones activas, denegacion por defecto y pruebas IDOR horizontales y verticales. | Equipo y responsable funcional | Abierto | Pendiente |
| R-03 | Privilegios excesivos o falta de separacion permiten cambios sensibles sin control. | 3 | 4 | 12 | Alto | Separar administracion, operacion y aprobacion; auditar cambios y revisar cuentas privilegiadas. | Responsable funcional | Abierto | Pendiente |
| R-04 | Datos duplicados, incompletos o fuera de orden corrompen una sincronizacion. | 4 | 4 | 16 | Alto | Contrato de API, validacion de esquema, idempotencia, transacciones, reconciliacion, alertas y evidencia de origen. | Equipo de desarrollo | Abierto | Pendiente |
| R-05 | Pagos o convenios actualizan incorrectamente el estado de una deuda. | 3 | 5 | 15 | Alto | Definir secuencia y estados, probar parciales y reversiones, conservar historial y habilitar correccion autorizada. | Responsable funcional y equipo | Abierto | Pendiente |
| R-06 | La auditoria es insuficiente, alterada o eliminada y no permite atribuir acciones. | 3 | 4 | 12 | Alto | Eventos append-only, permisos restringidos, actor, fecha confiable, correlacion, retencion y monitoreo. | Equipo y responsable de seguridad | Abierto | Pendiente |
| R-07 | Entradas maliciosas explotan inyeccion, XSS u otras vulnerabilidades de aplicacion. | 3 | 4 | 12 | Alto | Validacion server-side, consultas parametrizadas, codificacion de salida, SAST, revision y DAST. | Equipo de desarrollo | Abierto | Pendiente |
| R-08 | Una notificacion se envia al destinatario incorrecto, revela datos o se repite masivamente. | 3 | 4 | 12 | Alto | Confirmar titularidad, minimizar contenido, autorizar plantillas, limitar frecuencia y deduplicar envios. | Responsable funcional y equipo | Abierto | Pendiente |
| R-09 | La indisponibilidad de integraciones, colas o tiempo real interrumpe procesos o deja informacion desactualizada sin advertencia. | 4 | 4 | 16 | Alto | Timeouts, reintentos limitados, limites de conexiones/eventos, monitoreo de worker/scheduler/Reverb, fecha de ultima sincronizacion, eventos despues del commit y recuperacion por REST tras reconectar. | Equipo de desarrollo y operacion | Abierto | Pendiente |
| R-10 | Secretos, dependencias o artefactos comprometidos permiten atacar el sistema. | 3 | 4 | 12 | Alto | Gestor de secretos, Gitleaks, SCA, SBOM, versiones fijadas y escaneo de artefactos e imagenes. | Equipo y responsable de despliegue | Abierto | Pendiente |
| R-11 | Una configuracion insegura de produccion expone servicios o funciones de diagnostico. | 3 | 5 | 15 | Alto | Nginx como unica entrada, PHP-FPM/Reverb/PostgreSQL sin puertos publicados al host, publicacion de eventos interna y firmada, origenes de Reverb restringidos, minimo privilegio y escaneo de configuracion. | Responsable de despliegue | Abierto | Pendiente |
| R-12 | Perdida de datos o respaldos inutilizables impiden recuperar la operacion y la auditoria. | 2 | 5 | 10 | Alto | Backups cifrados, acceso restringido, retencion acordada y pruebas periodicas de restauracion. | Responsable de despliegue | Abierto | Pendiente |
| R-13 | Una clasificacion incorrecta por `PADTIPO`, tributo o antiguedad dispara acciones de cobranza desproporcionadas. | 3 | 5 | 15 | Alto | Validar reglas y combinaciones, detener casos desconocidos, probar limites y auditar clasificacion y cambios. | Responsable funcional y equipo | Abierto | Pendiente |
| R-14 | Se reporta al Clearing una deuda incorrecta o no se procesa oportunamente su rectificacion. | 3 | 5 | 15 | Alto | Base juridica, datos minimos, aprobacion, idempotencia, evidencia, conciliacion y procedimiento de rectificacion. | Responsable funcional y juridico | Abierto | Pendiente |
| R-15 | Una derivacion judicial, embargo o medida cautelar se inicia sin condiciones o autorizacion suficientes. | 3 | 5 | 15 | Alto | Separacion de funciones, autorizacion reforzada, checklist documental, auditoria y correccion formal. | Responsable funcional y juridico | Abierto | Pendiente |
| R-16 | Una regla de prescripcion elimina evidencia, excluye deuda vigente o conserva deuda que debe depurarse. | 3 | 5 | 15 | Alto | Regla juridica versionada, cambio de estado sin eliminacion, doble control, evidencia y reversa autorizada. | Responsable funcional y juridico | Abierto | Pendiente |
| R-17 | Un enlace o destino de pago falso o alterado perjudica al contribuyente y a la Intendencia. | 3 | 5 | 15 | Alto | Destinos institucionales permitidos, TLS, configuracion protegida, referencias verificables y conciliacion autoritativa. | Equipo y responsable funcional | Abierto | Pendiente |
| R-18 | El analisis de voluntad o capacidad de pago utiliza datos no autorizados, sesgados o no explicables. | 3 | 5 | 15 | Alto | Finalidad y datos aprobados, minimizacion, calidad, explicabilidad, revision humana y mecanismo de correccion. | Responsable funcional y seguridad | Abierto | Pendiente |

## Priorizacion actual

Los siguientes riesgos bloquean decisiones de diseño y deben tratarse primero:

1. `R-01` y `R-02`: autenticacion, roles, permisos y alcance de acceso.
2. `R-04` y `R-05`: integridad de sincronizaciones, pagos y convenios.
3. `R-06`: diseño de auditoria y retencion.
4. `R-08`: titularidad de contactos y contenido de notificaciones.
5. `R-13`: exactitud de la clasificacion antes de automatizar acciones.
6. `R-14`, `R-15` y `R-16`: controles juridicos, autorizacion y rectificacion.
7. `R-17`: autenticidad de medios y enlaces de pago.
8. `R-09`: comportamiento ante indisponibilidad de la API institucional, colas y tiempo real.

### Avance de `R-06` (Sprint 4, GM-35 y GM-36)

Controles implementados y revisados por seguridad el 21/10/2026:

- `auditorias` es append-only: triggers rechazan `UPDATE`, `DELETE` y `TRUNCATE`
  sobre la tabla y cada partición, y la API solo expone lectura con el permiso
  `ver_auditoria`. Esto protege contra roles funcionales y contra el ORM.
- Se registra actor, fecha, operación, registro afectado, resultado, origen y
  valores antes/después (con nombres, no ids) sin claves sensibles. La IP no se
  guarda: con la infraestructura local es siempre la misma. En
  un ingreso fallido el actor queda vacío, la cuenta intentada va como registro
  afectado y no se guarda el email ni la contraseña. `/api/login` limita a 10
  intentos por minuto para que no se pueda llenar la auditoría sin sesión.
- La tabla está particionada por mes (`fecha_hora`). El comando
  `auditoria:particiones` corre mensualmente y crea los meses siguientes; lo que
  caiga fuera queda en `auditorias_default` y no se pierde. Si eso pasa, el
  comando falla al crear ese mes (Postgres no admite una partición cuyas filas ya
  están en la por defecto): es la señal para revisar el scheduler.

Pendiente:

- **Roles de base (HAL-20261021-01).** Hoy la API se conecta con el usuario
  `mora`, que es superusuario y dueño de `auditorias`: con él se pueden desactivar
  los triggers (`session_replication_role`, `DISABLE TRIGGER`) o quitar
  particiones. Hay que separar un rol dueño para migraciones y un rol de ejecución
  con solo `SELECT` e `INSERT` sobre `auditorias`. Hasta entonces `SEG-AUD-02` no
  se da por implementado y la probabilidad de `R-06` no baja.
- Identificador de correlación (`SEG-AUD-03`).
- Plazo de retención (`SEG-DAT-02`), a definir por el cliente. Cuando exista,
  archivar un período lo hace el rol dueño, no la aplicación:
  1. `ALTER TABLE auditorias DETACH PARTITION auditorias_AAAA_MM;`
  2. `pg_dump -t auditorias_AAAA_MM` a un respaldo cifrado y verificar la restauración.
  3. `DROP TABLE auditorias_AAAA_MM;`

Los riesgos `R-07`, `R-10`, `R-11` y `R-12` se concretaran sobre el stack decidido
al fijar versiones y confirmar la infraestructura. La incorporacion de Nginx,
WebSocket y colas amplia los escenarios y controles de riesgos existentes; no
reduce sus puntuaciones ni acredita mitigacion hasta implementar y verificar controles.

## Condiciones para aceptar un riesgo

Una aceptacion debera indicar:

- Riesgo y alcance exacto.
- Motivo por el que no se mitiga en ese momento.
- Consecuencias conocidas.
- Medidas compensatorias.
- Responsable que lo acepta.
- Fecha de vencimiento y condicion de revision.

Los riesgos altos o criticos no se consideraran aceptados por el solo hecho de
estar documentados.

## Seguimiento

La matriz se revisara:

- Cuando se confirme una respuesta relevante del cliente.
- Cuando se defina o cambie la arquitectura.
- Cuando se incorpore una funcionalidad, integracion o dato sensible.
- Al encontrar una vulnerabilidad o incidente.
- Antes de cada entrega relevante.

Al implementar y probar los controles se agregaran la probabilidad, el impacto y
el nivel residual. Un riesgo solo pasara a `Cerrado` cuando la causa haya dejado
de existir; si permanece controlado, su estado sera `Mitigado`.

## Historial de revisiones

| Fecha | Version | Cambio | Responsable |
| --- | --- | --- | --- |
| 10/09/2026 | 0.1 | Creacion de la matriz inicial a partir del relevamiento. | Equipo del proyecto |
| 10/09/2026 | 0.2 | Incorporacion de riesgos de clasificacion, Clearing, acciones judiciales, prescripcion, pagos y perfilado. | Equipo del proyecto |
| 28/09/2026 | 0.3 | Alineacion con Nginx, Reverb/Echo y colas PostgreSQL; acceso a canales, recuperacion de tiempo real y aislamiento de servicios. | Equipo del proyecto |
