# Modelo de amenazas

## Estado del documento

- Version: 0.1
- Fecha: 10/09/2026
- Estado: modelo inicial basado en el relevamiento funcional
- Metodo: identificacion de activos, limites de confianza y categorias STRIDE

El sistema todavia no posee una arquitectura tecnica definida. Este modelo
representa componentes conceptuales y debera revisarse cuando se seleccionen el
stack, el mecanismo de autenticacion y la plataforma de despliegue.

Documentos relacionados:

- [Plan SSDLC](plan-ssdlc.md).
- [Matriz de riesgos](matriz-riesgos.md).
- [Relevamiento inicial](../relevamiento-inicial.md).

## Objetivo y alcance

El objetivo es identificar de forma temprana situaciones que puedan afectar la
confidencialidad, integridad, disponibilidad y trazabilidad del sistema.

El alcance inicial incluye:

- Acceso de funcionarios y administradores.
- Consulta y gestion de contribuyentes, contactos, deudas y convenios.
- Configuracion de mora y acciones de cobranza.
- Sincronizacion con la API institucional.
- Registro manual o automatico de notificaciones.
- Auditoria y futura generacion de reportes.

## Arquitectura conceptual

```mermaid
flowchart LR
    U[Funcionario] -->|HTTPS| W[Aplicacion web]
    A[Administrador] -->|HTTPS| W
    W --> B[Backend]
    B --> D[(Base de datos)]
    B --> L[(Auditoria y logs)]
    B -->|API autenticada| I[API institucional]
    B -->|Integracion pendiente| C[Fuentes de contactos]
    B -.->|Envio futuro| S[Gateway SMS y otros canales]
```

El diagrama no define tecnologias ni indica que las integraciones ya esten
implementadas.

## Actores

| Actor | Acceso previsto | Aspectos pendientes |
| --- | --- | --- |
| Administrador | Usuarios, configuracion y datos del sistema. | Limites del acceso total y separacion de funciones. |
| Notificador | Ejecucion o registro de acciones de cobranza. | Alcance por oficina, tributo, zona o cartera. |
| Analista | Consulta, filtros y analisis de informacion. | Campos sensibles y posibilidad de exportar. |
| Aprobador | Posible revision de acciones realizadas. | Participacion, permisos y separacion del notificador. |
| API institucional | Proporciona cartera y pagos. | Autenticacion, contrato, integridad y manejo de errores. |
| Fuente de contactos | Proporciona telefonos o correos. | Mecanismo, confianza, precedencia y calidad de datos. |
| Gateway de notificaciones | Recibe mensajes y destinatarios. | Autenticacion, limites, estados y datos permitidos. |
| Operador de infraestructura | Administra ambientes y secretos. | Plataforma, controles y registro de sus acciones. |

## Activos a proteger

| Activo | Confidencialidad | Integridad | Disponibilidad |
| --- | --- | --- | --- |
| Identidad y datos de contacto | Alta | Alta | Media |
| Deudas, facturas y pagos | Alta | Muy alta | Alta |
| Convenios y sus estados | Alta | Muy alta | Alta |
| Reglas de mora y cobranza | Media | Muy alta | Alta |
| Acciones y notificaciones | Alta | Alta | Media |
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

## Supuestos actuales

- La cartera se obtendra mediante una API institucional.
- No habra acceso directo a Replica ni importacion mediante Excel en el alcance actual.
- La aplicacion sera web y tendra roles.
- Los tipos de accion, rangos de mora y reglas podran cambiar durante la operacion.
- La auditoria y la trazabilidad son requisitos centrales.
- El envio automatico mediante canales puede quedar fuera del MVP.

## Fuera del alcance actual

- Amenazas especificas de un framework o proveedor aun no seleccionado.
- Configuraciones concretas de red, nube, contenedores o sistema operativo.
- Analisis de codigo, dependencias o aplicacion desplegada, porque todavia no existen.
- Pruebas contra servicios de la Intendencia sin autorizacion y ambiente acordados.

## Pendientes para completar el modelo

- Diagrama de despliegue y componentes tecnicos.
- Protocolo de autenticacion de usuarios y servicios.
- Matriz de autorizacion y alcance por rol.
- Contrato OpenAPI y clasificacion de campos.
- Volumen de datos, frecuencia de sincronizacion y disponibilidad esperada.
- Almacenamiento, retencion y acceso a auditorias.
- Plataforma de secretos, backups, monitoreo y respuesta a incidentes.
- Flujo definitivo de notificaciones y aprobaciones.

## Revision

Este modelo se revisara cuando:

- Se defina o cambie la arquitectura.
- Se agregue una integracion, rol o categoria de datos.
- Una amenaza se materialice o una prueba encuentre una variante no contemplada.
- Se prepare una entrega relevante.

Cada nueva amenaza debera vincularse con un riesgo, uno o mas requisitos y una
verificacion futura.
