# Plan de Desarrollo Seguro (SSDLC)

## Estado del documento

- Version: 0.3
- Fecha: 28/09/2026
- Estado: diseño inicial alineado con la arquitectura tecnica decidida
- Alcance: Sistema de Gestion de Morosidad de la Intendencia de San Jose

Este documento define como se incorporara la seguridad durante el ciclo de vida
del sistema. El stack y el despliegue previsto estan definidos en la
[arquitectura del sistema](../modelado/arquitectura.md): React, Nginx, Laravel,
Reverb/Echo y PostgreSQL, con procesos separados en Docker Compose. La confirmacion
de infraestructura institucional y el mecanismo de autenticacion de usuarios
siguen pendientes. Los controles se registran como requisitos o propuestas;
todavia no son controles implementados.

Este plan se complementa con:

- [Relevamiento inicial](../fuentes/relevamiento-inicial.md).
- [Politica de gestion de la morosidad](../fuentes/politica-gestion-morosidad-2026-09-10.md).
- [Preguntas pendientes](../reuniones/preguntas-proxima-reunion.md).
- [Modelo de amenazas](modelo-amenazas.md).
- [Matriz de riesgos](matriz-riesgos.md).

## Objetivo

Aplicar un proceso de desarrollo seguro basado en riesgos que permita:

- Proteger los datos personales, de contacto y financieros tratados por el sistema.
- Evitar accesos y modificaciones no autorizados.
- Preservar la integridad de pagos, deudas, convenios y sincronizaciones.
- Mantener trazabilidad suficiente para investigar errores o acciones indebidas.
- Detectar vulnerabilidades de codigo, dependencias y configuracion antes de una entrega.
- Conservar evidencia verificable de las actividades de seguridad realizadas.

## Alcance

El plan alcanza a:

- Aplicacion web y backend que se desarrollen.
- Entrada HTTPS/WSS mediante Nginx, canales privados de Reverb y cliente Echo.
- Colas PostgreSQL y procesos Laravel de worker y scheduler.
- Base de datos y registros de auditoria.
- Integracion con la API institucional.
- Integraciones con fuentes de contactos.
- Gateway de SMS y otros canales que se incorporen.
- Integracion institucional con WhatsApp.
- Clearing de Informes y procesos de rectificacion asociados.
- Derivaciones al area o sistema juridico, ejecuciones y medidas cautelares.
- Informacion o integraciones de pagos en linea y debito automatico.
- Infraestructura, imagenes, configuracion y proceso de despliegue.
- Dependencias de terceros y herramientas utilizadas para construir el sistema.

## Clasificacion de estados

Cada requisito o control utilizara uno de los siguientes estados:

| Estado | Significado |
| --- | --- |
| Confirmado | Surge de una necesidad expresada por el cliente o del documento del proyecto. |
| Propuesto | El equipo lo considera necesario, pero requiere validacion o una decision tecnica. |
| Pendiente | Falta informacion para definirlo. |
| Implementado | Existe en el sistema y cuenta con evidencia de verificacion. |
| No aplica | Se justifico por escrito por que no corresponde al alcance. |

La existencia de un requisito en este documento no significa que ya este
implementado. El estado solamente pasara a `Implementado` cuando exista evidencia
de su desarrollo y verificacion.

## Principios de seguridad

- Denegar el acceso por defecto.
- Aplicar minimo privilegio y separacion de funciones.
- Validar todos los datos en el limite donde ingresan al sistema.
- No confiar en controles aplicados solamente en el frontend.
- Minimizar la recoleccion, exposicion y conservacion de datos sensibles.
- No almacenar secretos en el repositorio.
- Mantener trazabilidad sin incluir secretos ni datos personales innecesarios en logs.
- Diseñar sincronizaciones y cambios de estado para que sean trazables e idempotentes.
- Corregir la causa de una vulnerabilidad y volver a verificarla.
- No realizar pruebas ofensivas fuera de ambientes expresamente autorizados.

## Responsabilidades

Los nombres concretos se asignaran cuando se definan los integrantes responsables.

| Rol | Responsabilidad de seguridad |
| --- | --- |
| Responsable funcional | Valida sensibilidad de datos, roles, reglas de negocio y riesgos aceptables. |
| Equipo de desarrollo | Implementa controles, pruebas y correcciones. |
| Revisor | Verifica cambios de codigo y cumplimiento de criterios de aceptacion. |
| Responsable de despliegue | Aplica hardening, protege secretos y conserva evidencias de la entrega. |
| Responsable de seguridad | Revisa riesgos, excepciones y resultados de las herramientas. |

Una misma persona podra asumir mas de una responsabilidad durante el proyecto,
pero las excepciones de seguridad y los riesgos altos no deberian ser aprobados
unicamente por quien implemento el cambio.

## Requisitos de seguridad

La columna `Riesgos` referencia la [matriz de riesgos](matriz-riesgos.md).

| ID | Requisito | Criterio de aceptacion inicial | Estado | Riesgos |
| --- | --- | --- | --- | --- |
| SEG-AUT-01 | Los usuarios deberan autenticarse mediante el mecanismo que se defina; inicialmente se administran usuarios locales, con integracion institucional pendiente. | No existiran funciones protegidas accesibles sin una identidad valida. | Pendiente | R-01, R-02 |
| SEG-AUT-02 | Las funciones administrativas deberan utilizar autenticacion reforzada o MFA cuando la infraestructura lo permita. | Se documenta y prueba el mecanismo aplicado a cuentas privilegiadas. | Propuesto | R-01, R-02 |
| SEG-AUT-03 | Las sesiones deberan expirar y poder revocarse. | Se prueban expiracion, cierre de sesion, revocacion y cookies seguras, si corresponden. | Propuesto | R-01 |
| SEG-AUTZ-01 | La autorizacion se aplicara en el backend y denegara por defecto. | Cada endpoint y operacion protegida verifica identidad, rol y alcance. | Propuesto | R-01, R-02 |
| SEG-AUTZ-02 | Se definira una matriz de permisos por rol, recurso y accion. | La matriz es aprobada y posee pruebas positivas y negativas. | Pendiente | R-02, R-03 |
| SEG-AUTZ-03 | Las operaciones incompatibles deberan separarse cuando el proceso de aprobacion lo requiera. | Se impide que una misma identidad ejecute y apruebe cuando la regla lo prohiba. | Pendiente | R-03, R-05, R-15 |
| SEG-VAL-01 | Toda entrada de usuario o integracion debera validarse en el servidor. | Se rechazan tipos, formatos, longitudes y valores fuera de las reglas definidas. | Propuesto | R-04, R-07 |
| SEG-VAL-02 | El acceso a datos utilizara consultas parametrizadas o mecanismos equivalentes. | Las pruebas y la revision no detectan concatenacion insegura de entradas en consultas. | Propuesto | R-07 |
| SEG-VAL-03 | El contenido mostrado o enviado se codificara para su contexto. | Las pruebas no permiten ejecutar contenido ingresado en observaciones, contactos o mensajes. | Propuesto | R-07 |
| SEG-CIF-01 | El acceso publicado utilizara HTTPS/WSS y las integraciones HTTPS validaran certificados. FastCGI, WS y HTTP internos quedaran restringidos a la red del compose. | Nginx termina TLS; HTTP solo redirige a HTTPS si se habilita. Los servicios internos no publican puertos al host. | Propuesto | R-01, R-04, R-11, R-17 |
| SEG-CIF-02 | Los secretos no se almacenaran en el repositorio ni dentro de las imagenes. | El escaneo de secretos no encuentra credenciales validas versionadas. | Implementado | R-01, R-10 |
| SEG-CIF-03 | Se definira el cifrado en reposo de datos y respaldos segun la plataforma elegida. | La configuracion y una prueba de restauracion demuestran la proteccion aplicada. | Pendiente | R-01, R-12 |
| SEG-DAT-01 | Los datos personales y financieros se limitaran a los necesarios para cada funcion. | La respuesta de cada operacion contiene solamente los campos autorizados para el rol. | Propuesto | R-01, R-08, R-18 |
| SEG-DAT-02 | Se definiran retencion, baja y eliminacion de datos y auditorias. | Existe una politica aprobada y verificable para cada categoria de datos. | Pendiente | R-01, R-06 |
| SEG-DAT-03 | Logs y mensajes de error no expondran secretos ni datos personales innecesarios. | Las pruebas y revisiones verifican redaccion y mensajes genericos hacia el usuario. | Propuesto | R-01 |
| SEG-AUD-01 | Las operaciones sensibles generaran eventos de auditoria. | Se registra actor, fecha, operacion, registro, origen y valores relevantes antes y despues. | Confirmado | R-03, R-05, R-06, R-13, R-14, R-15, R-16 |
| SEG-AUD-02 | Los usuarios operativos no podran modificar ni eliminar la auditoria. | Los permisos y pruebas impiden la alteracion por roles funcionales. | Propuesto | R-06 |
| SEG-AUD-03 | Los eventos tendran fecha confiable e identificador de correlacion. | Una operacion puede seguirse entre solicitud, cambios e integraciones. | Propuesto | R-04, R-05, R-06 |
| SEG-INT-01 | Las sincronizaciones deberan ser idempotentes y trazables. | Repetir el mismo lote no duplica registros ni produce estados diferentes. | Propuesto | R-04, R-05, R-09 |
| SEG-INT-02 | Los datos recibidos de APIs se validaran antes de aplicarse. | Respuestas incompletas, invalidas o fuera de rango no modifican datos validos. | Propuesto | R-04, R-05 |
| SEG-INT-03 | Los cambios de pago y convenio conservaran origen e historial. | Se puede explicar y, mediante un proceso autorizado, corregir cada cambio de estado. | Propuesto | R-05 |
| SEG-NOT-01 | Las notificaciones tendran autorizacion, limites y prevencion de duplicados. | No se pueden realizar envios no autorizados, ilimitados o repetidos accidentalmente. | Pendiente | R-08 |
| SEG-NOT-02 | El contenido de notificaciones minimizara informacion sensible. | Las plantillas aprobadas no revelan detalles innecesarios de deuda a terceros. | Pendiente | R-01, R-08 |
| SEG-CLA-01 | La clasificacion validara `PADTIPO` y tributo antes de asignar la clase, y la antiguedad antes de asignar el segmento. | Combinaciones desconocidas, datos incompletos o antiguedades invalidas quedan observados y no disparan acciones automaticas. | Propuesto | R-04, R-13 |
| SEG-LEG-01 | Los reportes al Clearing requeriran autorizacion, evidencia y un procedimiento de rectificacion. | Ningun reporte se envia sin cumplir las condiciones aprobadas y toda correccion conserva el historial. | Pendiente | R-06, R-14 |
| SEG-LEG-02 | Las derivaciones judiciales, embargos y medidas cautelares requeriran control reforzado y separacion de funciones. | Se prueba que solamente roles autorizados pueden preparar, aprobar y registrar cada actuacion. | Pendiente | R-03, R-15 |
| SEG-PRE-01 | La prescripcion cambiara el estado o la visibilidad operativa sin eliminar la deuda ni su auditoria. | Una deuda prescripta conserva fundamento, fecha, responsable, valores previos y posibilidad de correccion autorizada. | Propuesto | R-06, R-16 |
| SEG-PAG-01 | Los enlaces o integraciones de pago utilizaran destinos institucionales verificados. | El sistema no permite redirecciones arbitrarias y registra el origen del enlace mostrado o enviado. | Pendiente | R-01, R-17 |
| SEG-PER-01 | El futuro analisis de voluntad y capacidad de pago utilizara datos autorizados, criterios explicables y revision humana. | Puede justificarse cada clasificacion, corregir sus datos y demostrar que no dispara automaticamente una accion legal. | Pendiente | R-01, R-13, R-18 |
| SEG-DISP-01 | Las integraciones utilizaran timeout, reintentos controlados y monitoreo. | Una falla externa no bloquea indefinidamente ni se interpreta como una operacion exitosa. | Propuesto | R-09 |
| SEG-TR-01 | Los eventos de negocio usaran canales privados autorizados por Laravel, con alcance por usuario/recurso y contenido minimo. | Se prueban suscripciones permitidas y denegadas, origenes admitidos, expiracion/revocacion de acceso activo y ausencia de secretos en el cliente. La publicacion en Reverb requiere firma del servidor. | Propuesto | R-01, R-02, R-11 |
| SEG-TR-02 | El tiempo real tendra limites de conexiones y mensajes, recuperacion por REST y publicacion de cambios despues del commit. | Se prueban desconexion/reconexion, duplicados, eventos desactualizados, rollback y fallas de worker/Reverb; la interfaz recupera el estado persistido sin depender de recibir todos los eventos. | Propuesto | R-04, R-09 |
| SEG-OPS-01 | Produccion utilizara configuracion segura y minimo privilegio. | Se completa y revisa el checklist de hardening previo a cada entrega. | Propuesto | R-01, R-10, R-11 |
| SEG-OPS-02 | Los respaldos deberan estar protegidos y su restauracion se probara. | Existe evidencia de una restauracion exitosa con los permisos requeridos. | Pendiente | R-12 |
| SEG-SDL-01 | Los cambios de codigo pasaran analisis estatico y revision. | No quedan hallazgos criticos o altos sin corregir o aceptar formalmente. | Implementado | R-07, R-10 |
| SEG-SDL-02 | Las dependencias y artefactos se analizaran mediante SCA. | Se conserva inventario y reporte sin hallazgos criticos o altos no tratados. | Implementado | R-10 |
| SEG-SDL-03 | La aplicacion desplegada se analizara mediante DAST en un ambiente autorizado. | Los hallazgos se registran, corrigen y vuelven a probar antes de produccion. | Implementado | R-01, R-02, R-07 |

## Actividades por fase

### Planificacion, analisis y diseño

Actividades:

- Identificar activos, actores, flujos de datos y limites de confianza.
- Clasificar datos personales, financieros, credenciales y auditoria.
- Mantener el modelo de amenazas y la matriz de riesgos.
- Definir requisitos de autenticacion, autorizacion, auditoria y retencion.
- Solicitar contrato y ejemplos anonimizados de la API institucional.
- Documentar la base juridica y el flujo de autorizacion de Clearing, ejecuciones y prescripcion.
- Definir los datos permitidos para WhatsApp, pagos y el futuro perfilado de contribuyentes.
- Registrar decisiones de arquitectura que afecten la seguridad.
- Definir criterios de aceptacion de seguridad para las funcionalidades del MVP.

Evidencias:

- Plan SSDLC actualizado.
- Modelo de amenazas revisado.
- Matriz de riesgos con responsables.
- Matriz de roles y permisos, cuando sea acordada.
- Diagramas de arquitectura y flujos de datos actualizados con el stack decidido.
- Registro de decisiones y preguntas pendientes.

Criterio para comenzar desarrollo:

- Los riesgos altos del incremento fueron identificados.
- Cada funcionalidad sensible tiene requisitos de seguridad.
- Las decisiones faltantes estan registradas y no se presentan como confirmadas.

### Desarrollo

Actividades previstas:

- Aplicar validacion de entradas y codificacion de salidas.
- Implementar autenticacion y autorizacion en el servidor.
- Utilizar mecanismos seguros de acceso a datos.
- Proteger secretos y separar configuraciones por ambiente.
- Agregar pruebas automatizadas de controles y reglas de integridad.
- Revisar cambios mediante pull request.
- Ejecutar SAST, deteccion de secretos y pruebas del proyecto.

Evidencias:

- Pull requests revisados.
- Resultados de tests.
- Reportes SAST y de secretos.
- Tickets asociados a hallazgos.
- Evidencia de nueva verificacion despues de cada correccion.

Criterio para integrar cambios:

- Los criterios de aceptacion funcionales y de seguridad estan cubiertos.
- No hay secretos conocidos en el repositorio.
- No hay hallazgos criticos o altos sin tratamiento aprobado.

### Testing y despliegue

Actividades previstas:

- Ejecutar SCA sobre dependencias y artefactos.
- Generar un inventario o SBOM para cada entrega.
- Escanear imagenes e infraestructura, si existen.
- Ejecutar DAST sobre un ambiente de pruebas autorizado.
- Verificar autorizacion horizontal y vertical.
- Completar el checklist de hardening.
- Probar respaldo, restauracion, monitoreo y manejo de errores.
- Confirmar la correccion de los hallazgos detectados durante el desarrollo.

Evidencias:

- Reportes SCA, DAST y de configuracion.
- SBOM de la version liberada.
- Checklist de hardening firmado o aprobado.
- Registro de hallazgos, responsables, correcciones y nuevas pruebas.
- Resultado de restauracion y pruebas operativas.

Criterio para desplegar:

- No hay vulnerabilidades criticas o altas abiertas, salvo aceptacion documentada.
- La configuracion del ambiente fue revisada.
- Los secretos se encuentran fuera del codigo y del artefacto.
- Se puede identificar la version exacta desplegada.
- Existe un procedimiento probado de restauracion o recuperacion.

### Operacion y mantenimiento

Actividades previstas:

- Monitorear accesos, fallas de integracion y acciones administrativas.
- Monitorear envios de WhatsApp, reportes al Clearing y actuaciones judiciales.
- Revisar periodicamente dependencias y configuraciones.
- Revocar accesos que ya no sean necesarios.
- Mantener respaldos y probar restauraciones.
- Registrar, contener y analizar incidentes.
- Actualizar riesgos y amenazas ante cambios del sistema.

## Herramientas previstas

La seleccion final debe ajustarse al stack decidido, a la plataforma de CI/CD y
al servidor destino que se confirme.
Las siguientes opciones no implican que ya se hayan ejecutado.

| Objetivo | Opciones | Momento | Evidencia esperada |
| --- | --- | --- | --- |
| SAST | SonarQube o Semgrep | Pull requests y rama principal | Reporte asociado a la revision |
| SCA | Trivy, Grype, OSV-Scanner o herramienta nativa del stack | Pull requests y releases | Dependencias y vulnerabilidades detectadas |
| Secretos | Gitleaks | Commits y pull requests | Reporte sin credenciales validas |
| SBOM | Syft u otra herramienta compatible con CycloneDX | Cada release | Archivo versionado junto al artefacto |
| Imagenes | Trivy o Grype | Antes del despliegue | Reporte de la imagen exacta |
| Infraestructura | Trivy o Checkov | Cambios de infraestructura | Reporte de configuraciones inseguras |
| DAST web | OWASP ZAP | Ambiente de testing o staging | Reporte, tickets y resultado de la nueva prueba |
| Pruebas especificas | sqlmap, Nikto u otra herramienta autorizada | Segun alcance y riesgo | Alcance autorizado y resultados revisados |

### Herramientas adoptadas

Desde el 2026-11-21 corren en `.github/workflows/seguridad.yml` en cada push y
pull request a `main` y `development`. Un hallazgo High o Critical sin tratar
hace fallar el workflow.

| Objetivo | Herramienta | Configuracion |
| --- | --- | --- |
| SAST | SonarQube Community (instancia efimera en el job) | `sonar-project.properties`; falla si el quality gate da ERROR |
| SCA, infraestructura y SBOM | Trivy `fs` (CycloneDX como artefacto) | Severidad HIGH/CRITICAL con arreglo disponible |
| Secretos | Gitleaks sobre el historial completo | `.gitleaks.toml` |
| Imagenes | Trivy `image` sobre `api` y `web` | Severidad HIGH/CRITICAL con arreglo disponible |
| DAST web | OWASP ZAP baseline sobre el stack de produccion levantado en el runner | `.zap/rules.tsv` |
| Puertos | Nmap: el stack solo puede agregar el 8080 | Paso `Nmap` del job `dast` |

La auditoria inicial y la posterior a las correcciones, con sus evidencias,
estan en `docs/seguridad/evidencias/2026-11-21/`.

`sqlmap`, Nikto y herramientas equivalentes solamente se utilizaran sobre
ambientes y endpoints expresamente autorizados. No reemplazan las pruebas
funcionales de autorizacion ni la revision de reglas de negocio.

## Gestion de vulnerabilidades

Todo hallazgo debera registrar:

- Identificador y herramienta o persona que lo encontro.
- Version y ambiente afectados.
- Descripcion y evidencia reproducible sin exponer secretos.
- Severidad y riesgo relacionado.
- Responsable y fecha objetivo.
- Correccion aplicada o justificacion de aceptacion.
- Evidencia de la nueva prueba.

Criterio inicial de tratamiento:

| Severidad | Tratamiento antes de una entrega |
| --- | --- |
| Critica | Corregir. Una excepcion requiere aceptacion formal y medidas compensatorias. |
| Alta | Corregir. Una excepcion requiere aceptacion formal y fecha comprometida. |
| Media | Corregir o asignar responsable y fecha segun el riesgo. |
| Baja | Registrar y priorizar junto con el mantenimiento. |

La severidad automatica de una herramienta no sustituye el analisis del contexto
del sistema.

## Baseline de hardening

La configuracion concreta se completara para Docker Compose sobre el servidor
institucional que se confirme. Como minimo se verificara:

- HTTPS obligatorio y certificados validos.
- Nginx como unica entrada; WSS publicado y puertos internos de PHP-FPM, Reverb y PostgreSQL sin exposicion al host.
- Upgrade WebSocket y timeouts coherentes con el heartbeat; `/apps` reservado a publicacion interna firmada.
- Origenes permitidos de Reverb, autorizacion de canales privados y revocacion de suscripciones activas.
- Limites de conexiones/eventos y reintentos de colas; monitoreo de worker, scheduler y Reverb.
- Modo de desarrollo y paginas de diagnostico deshabilitados.
- Cabeceras HTTP seguras y politica de origenes explicita.
- Cookies de sesion seguras, si la autenticacion las utiliza.
- Puertos, servicios y accesos de red reducidos a los necesarios.
- Procesos y cuentas de servicio sin privilegios administrativos.
- Credenciales diferentes por ambiente y almacenadas en un gestor de secretos.
- Base de datos no expuesta publicamente y con permisos minimos.
- Logs centralizados, protegidos y sin secretos.
- Limites de tamaño, frecuencia y tiempo de ejecucion.
- Dependencias, sistema operativo e imagenes con parches vigentes.
- Backups cifrados y restauracion probada.
- Monitoreo de errores, accesos denegados y operaciones sensibles.
- Versionado y posibilidad de identificar o retirar el artefacto desplegado.

## Trazabilidad y evidencias

Se utilizara la siguiente relacion:

```text
Requisito -> Riesgo -> Amenaza -> Control -> Prueba -> Evidencia
```

Ejemplo:

```text
SEG-AUTZ-01 -> R-02 -> AM-02 -> autorizacion server-side
-> pruebas por rol e IDOR -> resultado del pipeline y caso de prueba
```

Las evidencias no deberan contener contraseñas, tokens, datos reales de
contribuyentes ni informacion que facilite un ataque.

## Definicion de terminado para una funcionalidad

Una funcionalidad que procese datos o cambie estados no se considerara terminada
hasta que:

- Sus requisitos y riesgos relevantes esten identificados.
- Valide entradas y aplique autorizacion en el servidor.
- Registre la auditoria que corresponda.
- Incluya pruebas positivas, negativas y de permisos.
- Haya pasado los controles automaticos disponibles.
- Los hallazgos esten corregidos, asignados o aceptados formalmente.
- La documentacion afectada este actualizada.

## Decisiones pendientes que afectan la seguridad

Su seguimiento operativo se centraliza en el
[registro de definiciones pendientes](../definiciones-pendientes.md): `USR-01` a
`USR-03`, `SEG-01` a `SEG-04`, `OPS-01` a `OPS-05`, `INT-01`, `INT-09`,
`NOT-01` a `NOT-03`, `LEG-01` a `LEG-04`, `MED-01` y `MOR-08`.
Los IDs `SEG-xx` del registro identifican preguntas; los IDs completos
`SEG-AUT-01`, `SEG-AUD-01`, etc. de este plan identifican requisitos de seguridad.
Resolver una pregunta no significa que el control ya este implementado.

- Versiones soportadas del stack decidido.
- Confirmacion de Docker, sistema operativo y recursos del servidor institucional.
- Mecanismo de autenticacion de usuarios, autorizacion de canales y revocacion de conexiones activas.
- Matriz detallada de roles, permisos y alcances.
- Validacion del contrato documentado de la API institucional con datos reales y ambientes disponibles; HTTP Basic ya esta documentado.
- Clasificacion, retencion y eliminacion de datos.
- Almacenamiento y proteccion de auditoria.
- Estrategia de secretos, cifrado, backup y recuperacion.
- Alcance del gateway de SMS y demas canales.
- Proveedor, plantillas, consentimiento y limites de WhatsApp.
- Base juridica, autorizaciones, evidencias y rectificacion para Clearing y acciones judiciales.
- Regla de prescripcion y tratamiento operativo de las deudas prescriptas.
- Alcance y proveedor de pagos en linea y debito automatico.
- Datos, finalidad y controles del futuro analisis de voluntad y capacidad de pago.

Estas decisiones deberan registrarse con evidencia en el registro central cuando
sean adoptadas o confirmadas. La [agenda de reuniones](../reuniones/preguntas-proxima-reunion.md)
selecciona los IDs a tratar; no mantiene un segundo estado de cada pregunta.

## Revision del plan

El plan se revisara:

- Al cambiar el stack o confirmar la infraestructura de despliegue.
- Al incorporar una integracion o categoria de datos.
- Antes de cada entrega relevante.
- Despues de una vulnerabilidad o incidente.
- Cuando cambien roles, permisos o reglas de negocio sensibles.
