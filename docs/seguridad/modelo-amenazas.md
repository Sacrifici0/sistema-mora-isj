# Modelo de amenazas

## Estado del documento

- Version: 0.3
- Fecha: 28/09/2026
- Estado: modelo inicial alineado con la arquitectura tecnica decidida
- Metodo: identificacion de activos, limites de confianza y categorias STRIDE

La arquitectura tecnica prevista utiliza React, Nginx, Laravel, Reverb/Echo y
PostgreSQL, con API, worker, scheduler y Reverb en contenedores separados de Docker
Compose. Este modelo incorpora sus flujos y limites de confianza; debe completarse
al definir la autenticacion de usuarios y confirmar la infraestructura institucional.

Documentos relacionados:

- [Plan SSDLC](plan-ssdlc.md).
- [Matriz de riesgos](matriz-riesgos.md).
- [Arquitectura y diagrama tecnico de contenedores](../modelado/arquitectura.md).
- [Relevamiento inicial](../fuentes/relevamiento-inicial.md).
- [Politica de gestion de la morosidad](../fuentes/politica-gestion-morosidad-2026-09-10.md).

## Objetivo y alcance

El objetivo es identificar de forma temprana situaciones que puedan afectar la
confidencialidad, integridad, disponibilidad y trazabilidad del sistema.

El alcance inicial incluye:

- Acceso de funcionarios y administradores.
- Conexiones WebSocket, suscripciones privadas y publicacion de eventos internos.
- Procesamiento asincrono mediante colas PostgreSQL, worker y scheduler.
- Consulta y gestion de contribuyentes, contactos, deudas y convenios.
- Configuracion de mora y acciones de cobranza.
- Sincronizacion con la API institucional.
- Registro manual o automatico de notificaciones.
- Recordatorios automaticos mediante WhatsApp.
- Reportes al Clearing de Informes y su rectificacion.
- Derivaciones judiciales, embargos, medidas cautelares y prescripcion.
- Promocion o integracion de pagos en linea y debito automatico.
- Auditoria y futura generacion de reportes.

## Arquitectura conceptual

```mermaid
flowchart LR
    U[Funcionario / Administrador] --> W[React + Echo en navegador]
    W <-->|HTTPS / WSS| N[Nginx]
    N -->|FastCGI| B[Laravel / PHP-FPM]
    N <-->|WS interno| R[Reverb]
    B -->|Datos / auditoria / encolado| D[(PostgreSQL)]
    SC[Scheduler] -->|Encolado| D
    Q[Worker] -->|Colas / resultados| D
    Q -->|HTTP firmado: eventos| R
    Q -->|HTTPS GET + HTTP Basic| I[API institucional]
    Q -.->|Integracion pendiente| C[Fuentes de contactos]
    Q -.->|Recordatorios: proveedor pendiente| WA[WhatsApp institucional]
    Q -.->|Otros envios| S[Gateway SMS y otros canales]
    B -.->|Reporte autorizado| CL[Clearing de Informes]
    B -.->|Derivacion autorizada| J[Area o sistema juridico]
    B -.->|Enlace o integracion| P[Medios de pago]
```

El diagrama resume los flujos del diseño previsto, no una implementacion existente.
La vista tecnica enlazada detalla el limite del servidor, los contenedores y los
protocolos. Las lineas discontinuas representan integraciones o modalidades por
definir. La auditoria persistente se almacena en PostgreSQL; la recoleccion de logs
operativos se definira como parte del despliegue.

## Actores

| Actor | Acceso previsto | Aspectos pendientes |
| --- | --- | --- |
| Administrador | Usuarios, configuracion y datos del sistema. | Limites del acceso total y separacion de funciones. |
| Notificador | Ejecucion o registro de acciones de cobranza. | Alcance por oficina, tributo, zona o cartera. |
| Analista | Consulta, filtros y analisis de informacion. | Campos sensibles y posibilidad de exportar. |
| Aprobador | Posible revision de acciones realizadas. | Participacion, permisos y separacion del notificador. |
| API institucional | Proporciona cartera y pagos mediante HTTPS GET con HTTP Basic. | Validacion de respuestas reales, integridad y manejo de errores. |
| Fuente de contactos | Proporciona telefonos o correos. | Mecanismo, confianza, precedencia y calidad de datos. |
| Gateway de notificaciones | Recibe mensajes y destinatarios. | Autenticacion, limites, estados y datos permitidos. |
| Proveedor de WhatsApp | Recibe destinatarios, plantillas y mensajes automaticos. | Cuenta institucional, consentimiento, estados, retencion y respuestas. |
| Clearing de Informes | Recibe reportes de deudores autorizados. | Base juridica, datos minimos, evidencia y rectificacion. |
| Area o sistema juridico | Recibe casos para ejecucion y medidas cautelares. | Autorizacion, documentos, estados y devolucion de resultados. |
| Portal o proveedor de pagos | Permite pagar o adherirse al debito automatico. | Alcance, autenticidad de enlaces, conciliacion y datos compartidos. |
| Operador de infraestructura | Administra ambientes y secretos. | Plataforma, controles y registro de sus acciones. |

## Activos a proteger

| Activo | Confidencialidad | Integridad | Disponibilidad |
| --- | --- | --- | --- |
| Identidad y datos de contacto | Alta | Alta | Media |
| Deudas, facturas y pagos | Alta | Muy alta | Alta |
| Convenios y sus estados | Alta | Muy alta | Alta |
| Reglas de mora y cobranza | Media | Muy alta | Alta |
| Acciones y notificaciones | Alta | Alta | Media |
| Reportes al Clearing | Alta | Muy alta | Alta |
| Expedientes y actuaciones judiciales | Muy alta | Muy alta | Alta |
| Estados y fundamentos de prescripcion | Alta | Muy alta | Alta |
| Enlaces e instrucciones de pago | Alta | Muy alta | Alta |
| Credenciales, tokens y claves | Muy alta | Muy alta | Alta |
| Auditoria e historial | Alta | Muy alta | Alta |
| Configuracion y artefactos | Media | Muy alta | Alta |

La clasificacion es preliminar y debe validarse con las politicas de la
Intendencia.

## Limites de confianza

### Navegador y aplicacion

Las solicitudes provenientes del navegador no son confiables aunque la interfaz
oculte una funcion. El backend debera volver a validar identidad, autorizacion,
formato y reglas de negocio.

### Nginx y red interna del compose

Nginx es el unico punto de entrada y termina HTTPS/WSS. Deriva solicitudes a
PHP-FPM por FastCGI y conexiones WebSocket a Reverb por WS. La API de publicacion
`/apps` se utiliza internamente y exige solicitudes firmadas; no se publica hacia
el navegador. PHP-FPM, PostgreSQL y Reverb no exponen puertos al host. Estar en la
red interna no sustituye la autenticacion de usuarios ni la autorizacion de Laravel.

### Canales WebSocket y publicacion de eventos

Echo solicita autorizacion de canales privados a Laravel por HTTPS. El backend
verifica identidad, rol y acceso al recurso; Reverb valida la autorizacion firmada
en la suscripcion. Deben restringirse los origenes y el contenido de eventos, y
aplicarse la expiracion o revocacion a las conexiones ya activas. La clave publica
de aplicacion no otorga permisos; el secreto de publicacion permanece en el servidor.

### Colas, transacciones y recuperacion de la interfaz

El scheduler y la API encolan en PostgreSQL; el worker procesa trabajos y publica
eventos en Reverb. Los cambios se anuncian despues del commit. Las tareas requieren
idempotencia y reintentos limitados. Los eventos WebSocket pueden perderse o llegar
duplicados: tras reconectar, la interfaz consulta el estado persistido por REST.
Los limites de conexiones y mensajes y el monitoreo de colas deben evitar que el
trafico de tiempo real impida atender las operaciones del sistema.

### Aplicacion e integraciones institucionales

Una respuesta recibida mediante una conexion autenticada puede contener datos
incompletos, duplicados, antiguos o fuera de orden. Antes de modificar estados se
deberan validar contrato, identificadores, secuencia e idempotencia.

### Aplicacion y almacenamiento

La aplicacion no debera operar con una cuenta de base de datos administrativa.
La auditoria requiere permisos mas restrictivos que los registros operativos.

### Ambientes y proceso de entrega

Desarrollo, testing y produccion deberan utilizar configuraciones y secretos
separados. Un artefacto no debera incorporar credenciales ni datos reales de
prueba.

### Aplicacion y canales externos

Los datos enviados mediante SMS, correo o WhatsApp salen del control directo del
sistema. Deberan minimizarse, validarse y enviarse solamente a contactos y
canales autorizados.

### Aplicacion, Clearing y procesos juridicos

Una clasificacion incorrecta o una accion sin autorizacion puede afectar el credito,
el patrimonio y los derechos del contribuyente. Los reportes y derivaciones deberan
utilizar datos validados, aprobacion reforzada, evidencia completa y mecanismos de
rectificacion sin eliminar el historial.

### Aplicacion y medios de pago

Los enlaces y destinos de pago deberan provenir de una configuracion institucional
protegida. La aplicacion no debera aceptar destinos arbitrarios ni presentar como
confirmado un pago que el sistema autoritativo no haya informado.

## Catalogo inicial de amenazas

| ID | Categoria | Escenario | Activo afectado | Riesgo | Requisitos relacionados |
| --- | --- | --- | --- | --- | --- |
| AM-01 | Suplantacion | Un tercero utiliza credenciales o una sesion valida de un funcionario. | Datos y funciones del usuario | R-01 | SEG-AUT-01, SEG-AUT-02, SEG-AUT-03 |
| AM-02 | Elevacion de privilegios | Un usuario modifica identificadores o rutas para acceder a contribuyentes o funciones fuera de su rol. | Datos, configuracion y acciones | R-02 | SEG-AUTZ-01, SEG-AUTZ-02 |
| AM-03 | Elevacion de privilegios | Un usuario ejecuta y aprueba una operacion que requiere control independiente. | Acciones, pagos y convenios | R-03 | SEG-AUTZ-02, SEG-AUTZ-03, SEG-AUD-01 |
| AM-04 | Manipulacion | Una respuesta duplicada, incompleta o fuera de orden modifica incorrectamente la cartera. | Deudas, facturas y contactos | R-04 | SEG-VAL-01, SEG-INT-01, SEG-INT-02 |
| AM-05 | Manipulacion | Una regla incorrecta marca facturas anteriores como pagadas o restaura mal una deuda luego de un convenio. | Pagos, deudas y convenios | R-05 | SEG-AUD-01, SEG-INT-01, SEG-INT-03 |
| AM-06 | Repudio | No se puede determinar quien realizo o aprobo una modificacion sensible. | Auditoria e historial | R-06 | SEG-AUD-01, SEG-AUD-02, SEG-AUD-03 |
| AM-07 | Manipulacion | Una entrada maliciosa produce inyeccion o ejecuta contenido almacenado en observaciones o mensajes. | Aplicacion y base de datos | R-07 | SEG-VAL-01, SEG-VAL-02, SEG-VAL-03, SEG-SDL-01 |
| AM-08 | Divulgacion | Logs, errores, consultas o notificaciones revelan datos personales o financieros innecesarios. | Datos personales y financieros | R-01, R-08 | SEG-DAT-01, SEG-DAT-03, SEG-NOT-02 |
| AM-09 | Manipulacion y repudio | Un usuario modifica o elimina evidencia de auditoria. | Auditoria | R-06 | SEG-AUD-02, SEG-AUD-03 |
| AM-10 | Denegacion de servicio | Fallas o demoras de una API bloquean procesos o dejan informacion desactualizada sin advertencia. | Disponibilidad e integridad operativa | R-09 | SEG-DISP-01, SEG-INT-01 |
| AM-11 | Denegacion de servicio | Se generan notificaciones masivas, repetidas o fuera de los limites del gateway. | Canales, costos y reputacion | R-08 | SEG-NOT-01 |
| AM-12 | Divulgacion | Una credencial queda versionada, incluida en una imagen o expuesta en CI/CD. | Secretos e integraciones | R-10 | SEG-CIF-02, SEG-OPS-01 |
| AM-13 | Manipulacion | Una dependencia, imagen o proceso de construccion comprometido altera la aplicacion. | Codigo y artefactos | R-10 | SEG-SDL-01, SEG-SDL-02, SEG-OPS-01 |
| AM-14 | Divulgacion y manipulacion | Una configuracion de produccion expone servicios, diagnosticos o almacenamiento. | Sistema completo | R-11 | SEG-OPS-01 |
| AM-15 | Denegacion de servicio | Se pierden datos y los respaldos no existen, estan expuestos o no pueden restaurarse. | Datos operativos y auditoria | R-12 | SEG-CIF-03, SEG-OPS-02 |
| AM-16 | Manipulacion | Una combinacion incorrecta de `PADTIPO` y tributo asigna una clase equivocada, o una antiguedad incorrecta asigna un segmento equivocado, y se disparan acciones desproporcionadas. | Clasificacion, deudas y acciones | R-13 | SEG-CLA-01, SEG-AUD-01 |
| AM-17 | Manipulacion y divulgacion | Se reporta al Clearing una deuda incorrecta, prescripta o sin autorizacion, o no se procesa su rectificacion. | Datos personales, deuda y reputacion | R-14 | SEG-LEG-01, SEG-AUD-01 |
| AM-18 | Elevacion de privilegios y repudio | Se deriva una ejecucion, embargo o medida cautelar sin aprobacion suficiente. | Patrimonio, expedientes y auditoria | R-15 | SEG-AUTZ-03, SEG-LEG-02, SEG-AUD-01 |
| AM-19 | Manipulacion | Una regla de prescripcion elimina evidencia o excluye una deuda vigente. | Deudas y auditoria | R-16 | SEG-PRE-01, SEG-AUD-01 |
| AM-20 | Suplantacion y manipulacion | Un enlace de pago falso o alterado redirige al contribuyente o asocia el pago a una deuda incorrecta. | Pagos, datos financieros y reputacion | R-17 | SEG-PAG-01, SEG-CIF-01 |
| AM-21 | Divulgacion y manipulacion | Datos inadecuados o sesgados clasifican voluntad o capacidad de pago sin explicacion ni revision. | Datos personales y acciones | R-18 | SEG-DAT-01, SEG-PER-01 |
| AM-22 | Divulgacion y elevacion de privilegios | Un usuario se suscribe a un canal ajeno, conserva una suscripcion tras perder permisos o recibe datos excesivos por WebSocket. | Cartera, gestiones y avisos internos | R-01, R-02 | SEG-TR-01, SEG-AUTZ-01, SEG-DAT-01 |
| AM-23 | Denegacion de servicio y manipulacion | Un exceso de conexiones o eventos satura Reverb/colas, o una desconexion, rollback o reintento deja la interfaz con un estado incorrecto. | Disponibilidad y estado mostrado | R-04, R-09, R-11 | SEG-TR-02, SEG-DISP-01, SEG-OPS-01 |

## Casos de abuso prioritarios

### Consulta de informacion fuera del alcance

Un usuario autenticado cambia el identificador de un contribuyente, deuda o
convenio y obtiene informacion que la interfaz no le mostraba.

Verificaciones futuras:

- Pruebas de autorizacion por cada rol y recurso.
- Pruebas de acceso horizontal entre registros del mismo tipo.
- Pruebas de acceso vertical a operaciones administrativas.
- Verificacion de que listados, busquedas y exportaciones aplican el mismo alcance.

### Alteracion incorrecta de pagos

Una respuesta repetida o fuera de orden provoca que facturas se marquen como
pagadas sin evidencia suficiente.

Verificaciones futuras:

- Reprocesamiento del mismo lote.
- Datos incompletos, duplicados y fuera de orden.
- Pagos parciales, anulaciones y reversiones.
- Conflictos con convenios activos.
- Correccion autorizada sin eliminar el historial original.

### Exposicion mediante notificaciones

Se envia informacion de deuda a un telefono o correo perteneciente a un tercero,
o se repite un envio masivo accidentalmente.

Verificaciones futuras:

- Confirmacion del contacto y de su titular.
- Contenido minimo de las plantillas.
- Limites de frecuencia y volumen.
- Idempotencia y deduplicacion de envios.
- Registro del usuario, destinatario, plantilla, resultado y origen.

### Modificacion de configuracion sensible

Un cambio en rangos de mora o acciones habilitadas altera la cartera sin control
o sin posibilidad de reconstruir la configuracion anterior.

Verificaciones futuras:

- Permisos exclusivos para configuracion.
- Validacion de rangos sin huecos ni solapamientos.
- Auditoria de valores anteriores y posteriores.
- Tratamiento de gestiones abiertas ante un cambio.
- Revision o aprobacion adicional si el riesgo lo requiere.

### Accion legal o reporte incorrecto

Una clasificacion o deuda incorrecta provoca un reporte al Clearing, una derivacion
judicial o una medida cautelar sin cumplir las condiciones institucionales.

Verificaciones futuras:

- Validacion de `PADTIPO`, tributo, estado, saldo y antiguedad.
- Separacion entre preparacion, aprobacion y ejecucion.
- Evidencia de la base juridica y de las comunicaciones previas.
- Idempotencia para evitar reportes o derivaciones duplicados.
- Rectificacion y correccion autorizada con historial completo.

### Manipulacion de pagos y prescripcion

Un destino de pago alterado perjudica al contribuyente o una regla de prescripcion
elimina u oculta una deuda de forma incorrecta.

Verificaciones futuras:

- Lista cerrada y protegida de dominios y destinos institucionales de pago.
- Integridad del vinculo entre contribuyente, deuda y referencia de pago.
- Confirmacion de pagos exclusivamente desde la fuente autoritativa.
- Cambio de estado por prescripcion sin eliminacion fisica.
- Revision de fecha, norma, responsable y evidencia de la prescripcion.

## Supuestos actuales

- La cartera se obtendra mediante una API institucional.
- No habra acceso directo a Replica ni importacion mediante Excel en el alcance actual.
- La aplicacion sera web y tendra roles.
- El despliegue propio sera on-premise con Docker Compose y Nginx como entrada HTTPS/WSS; la infraestructura concreta debe confirmarse.
- Se utilizara una instancia de Reverb, Echo en React y colas Laravel persistidas en PostgreSQL, sin Redis.
- La segmentacion inicial utiliza antiguedad y las mismas lineas de accion para todas las clases dentro de cada segmento.
- Los rangos y las lineas de accion podran cambiar despues de analizar los resultados de las gestiones.
- La auditoria y la trazabilidad son requisitos centrales.
- Los recordatorios automaticos por WhatsApp forman parte de la politica vigente.

## Fuera del alcance actual

- Vulnerabilidades de versiones concretas del stack, todavia no fijadas.
- Configuraciones detalladas de contenedores, red y sistema operativo del servidor destino.
- Analisis de codigo, dependencias o aplicacion desplegada, porque todavia no existen.
- Pruebas contra servicios de la Intendencia sin autorizacion y ambiente acordados.

## Pendientes para completar el modelo

- Confirmacion de recursos y red del servidor para el despliegue tecnico documentado.
- Mecanismo de autenticacion de usuarios y revocacion de sesiones/conexiones activas.
- Catalogo de canales y eventos, alcance por recurso, origenes admitidos y limites de Reverb.
- Concurrencia, reintentos y monitoreo de worker y scheduler.
- Matriz de autorizacion y alcance por rol.
- Contrato OpenAPI y clasificacion de campos.
- Volumen de datos, frecuencia de sincronizacion y disponibilidad esperada.
- Almacenamiento, retencion y acceso a auditorias.
- Plataforma de secretos, backups, monitoreo y respuesta a incidentes.
- Flujo definitivo de notificaciones y aprobaciones.
- Integraciones y contratos de WhatsApp, Clearing, area juridica y medios de pago.
- Condiciones y autorizaciones para intimaciones, reportes, derivaciones y medidas cautelares.
- Regla de prescripcion y procedimiento de rectificacion.
- Datos y controles para el futuro analisis de voluntad y capacidad de pago.

## Revision

Este modelo se revisara cuando:

- Se defina o cambie la arquitectura.
- Se agregue una integracion, rol o categoria de datos.
- Una amenaza se materialice o una prueba encuentre una variante no contemplada.
- Se prepare una entrega relevante.

Cada nueva amenaza debera vincularse con un riesgo, uno o mas requisitos y una
verificacion futura.
