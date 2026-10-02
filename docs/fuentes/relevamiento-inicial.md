# Relevamiento inicial

## Proyecto

Sistema de Gestion de Morosidad para la Intendencia de San Jose, en el marco del Proyecto Fin de Carrera 2026 de Tecnologo en Informatica.

## Estado del documento

**Seguimiento desde el 02/10/2026:** las preguntas, verificaciones y criterios
provisionales se consolidan en el [registro central](../definiciones-pendientes.md).
Los pendientes de este relevamiento describen el contexto funcional; consultar el
registro para su estado actual. Ya existe contrato de API y autenticacion HTTP Basic
documentada en [la referencia institucional](../modelado/api-institucional.md);
quedan por verificar los datos reales, la suficiencia del contrato y su operacion.

Este documento consolida la informacion del documento inicial del proyecto, la primera reunion con el cliente, la [reunion del 04/09/2026](../reuniones/2026-09-04.md) y la [Politica de gestion de la morosidad](politica-gestion-morosidad-2026-09-10.md). La politica fue confirmada por el cliente, es la fuente funcional autoritativa y prevalece ante diferencias con documentos anteriores. El alcance tecnico todavia esta en etapa de descubrimiento.

Para evitar tomar interpretaciones como requisitos definitivos, se utilizan las siguientes categorias:

- **Confirmado:** necesidad expresada por el cliente o incluida en el documento del proyecto.
- **Hipotesis:** interpretacion que debe validarse con el cliente.
- **Pendiente:** aspecto que todavia no fue definido.
- **Futuro:** necesidad prevista para una etapa posterior.

La informacion confirmada por la politica no se mantiene como hipotesis ni como
alternativa a criterios anteriores.

## Problema a resolver

Actualmente, la gestion de morosidad tiene procesos dispersos y un componente manual importante. Esto dificulta:

- Centralizar la informacion de contribuyentes y deudas.
- Clasificar y segmentar a los deudores.
- Priorizar las acciones de cobranza.
- Registrar y seguir las gestiones realizadas.
- Evaluar la efectividad de las acciones.
- Utilizar los recursos de cobranza de forma eficiente.

El sistema debera ayudar a los funcionarios a determinar a quien gestionar, que accion realizar, registrar lo realizado y medir los resultados.

La politica establece como objetivos reducir la morosidad, mejorar la recaudacion,
regularizar la situacion de los contribuyentes y generar criterios claros y justos.

## Conceptos del dominio

- **Contribuyente:** persona o entidad con un codigo unico a la que se asocian padrones. La cardinalidad exacta entre contribuyente y padron esta pendiente de confirmacion.
- **Padron:** registro identificado por un CM y asociado a un contribuyente.
- **CM:** Codigo Municipal que identifica al padron del deudor.
- **Tipo de deuda o tributo:** concepto por el que se genera una obligacion.
- **PADTIPO:** codigo de la fuente que, combinado con el codigo de tributo, determina la clase de deudor.
- **Clase de deudor:** clasificacion de cartera definida por la combinacion de `PADTIPO` y tributo.
- **Factura:** documento con fecha de vencimiento que representa una obligacion.
- **Deuda vencida:** factura cuyo vencimiento ya ocurrio y que mantiene un importe pendiente.
- **Mora:** segmentacion de la deuda segun su antiguedad. Inicialmente utiliza rangos comunes para todas las clases de deudor.
- **Contacto:** telefono o correo asociado a un contribuyente. Puede pertenecer al contribuyente o a un tercero relacionado.
- **Tipo de accion:** gestion que puede realizarse sobre una deuda y que se administra desde el panel de configuracion.
- **Convenio:** acuerdo vinculado con deudas que modifica temporalmente su situacion de cumplimiento. Su cardinalidad esta pendiente de confirmacion.
- **SUCIVE:** fuente de algunas deudas, por ejemplo multas de transito. Su informacion se actualiza aproximadamente una vez al mes.
- **Intendencia:** fuente de otras deudas, con una frecuencia de actualizacion mayor que SUCIVE.

El cliente indico que aproximadamente el 95 % de las deudas corresponden a patente urbana y rural.

## Fuentes e ingreso de datos

**Confirmado:** la Intendencia no proporcionara archivos Excel ni acceso directo a Replica. La aplicacion consumira una API institucional para obtener la informacion. Si los endpoints disponibles no cubren una necesidad, se podra solicitar la creacion de endpoints adicionales.

La integracion debera conservar la trazabilidad de la fuente y de cada sincronizacion. Estan pendientes de definicion:

- Documentacion y contrato de la API.
- Autenticacion y ambientes disponibles.
- Endpoints, campos e identificadores.
- Frecuencia y estrategia de sincronizacion.
- Volumen de datos y paginacion.
- Manejo de altas, modificaciones, anulaciones y errores.
- Resolucion de conflictos entre datos remotos y cambios realizados en la aplicacion.

Los contactos podran obtenerse desde distintas aplicaciones a las que tendra acceso el equipo. El mecanismo concreto de carga o integracion esta pendiente. Cada contacto debera conservar como minimo:

- Aplicacion de origen.
- Fecha en la que fue obtenido.
- Valor recibido.
- Estado de validez, si corresponde.

**Pendiente:** definir que dato prevalece cuando distintas fuentes entregan valores diferentes y si deben conservarse las versiones anteriores.

## Personas y datos de contacto

No todas las personas cuentan con direccion, telefono o correo electronico. La aplicacion debera permitir identificar y filtrar a los deudores que no tengan informacion de contacto suficiente.

Un contribuyente puede tener varios telefonos y correos electronicos provenientes de diferentes aplicaciones. Para cada contacto se debera registrar y mostrar su procedencia.

Se debera poder seleccionar un contacto principal, modificar los contactos y realizar su baja logica. Un contacto puede pertenecer a un tercero, por ejemplo a una persona que pago la deuda, y no necesariamente al contribuyente.

Estan pendientes de definir:

- Las cardinalidades entre contribuyentes y padrones.
- El formato y alcance de unicidad del codigo de contribuyente y del CM.
- Las reglas para detectar contribuyentes duplicados.
- Si existe un contacto principal global o uno por canal.
- Como se identifica y relaciona al titular de un contacto cuando es un tercero.
- La prioridad entre fuentes y la conservacion de versiones anteriores.
- La forma de marcar datos incorrectos o desactualizados, ademas de la baja logica.

## Deudas y clasificacion de mora

El alcance inicial se concentra en facturas vencidas. La notificacion previa al vencimiento no forma parte del alcance actual, principalmente por los costos asociados a los canales de mensajeria.

**Confirmado:** la clase de deudor se determina mediante las siguientes reglas:

| Clase | PADTIPO | Tributos o regla |
| --- | --- | --- |
| CIU | `CIU` | `201`, `301`, `2401`, `3101`, `3801` |
| CIR | `CIR` | `101`, `3802` |
| Convenios | `CNV` | Consulta separada pendiente de recibir. |
| Impuesto Ley 12.700 | `SEM` | `35701`, `801`, `802` |
| Concesiones | `FAC` | Todos los codigos devueltos excepto `10206`, `7502` y `7503`. |
| Instituciones Piscina Fraternidad | `FAC` | `10206` |
| Hogar estudiantil | `FAC` | `7502`, `7503` |

La segmentacion inicial se basa exclusivamente en la antiguedad y utiliza los
mismos rangos para todas las clases:

| Segmento | Antiguedad indicada por la politica |
| --- | --- |
| Mora temprana | 0 a 90 dias |
| Mora inicial | 90 dias a 1 anio |
| Mora tardia | Mas de 1 anio |

Los rangos podran modificarse despues de analizar los resultados de las primeras
gestiones. La configuracion debera conservar el historial de los valores aplicados.

**Pendiente:** el documento declara cuatro segmentos, pero desarrolla tres. Tambien
deben precisarse la pertenencia del dia 90, el limite exacto de un anio, la fecha
desde la que se calcula la antiguedad y las validaciones que eviten espacios o
solapamientos.

La aplicacion debera permitir filtrar al menos por:

- Tributo.
- Fuente de la deuda, como SUCIVE o Intendencia.
- Antiguedad o categoria de mora.
- Estado de la deuda.
- Disponibilidad de datos de contacto.

Tambien debera poder filtrarse por rango de importe. Los demas filtros y sus combinaciones estan pendientes de validacion.

## Reglas y priorizacion de cobranza

Las lineas de accion dependen del segmento de mora y se aplican de igual manera a
todas las clases de deudor dentro de ese segmento.

| Segmento | Lineas de accion confirmadas |
| --- | --- |
| Mora temprana | Recordatorios automaticos por WhatsApp; promocion de pagos en linea y debito automatico. |
| Mora inicial | Intimaciones formales; convenios de refinanciacion; contacto telefonico o personalizado; campanias por tributo; alertas administrativas y judiciales; priorizacion de grandes deudores recurrentes. |
| Mora tardia | Clearing de Informes; derivacion a ejecucion judicial; embargos y medidas cautelares; depuracion por prescripcion; estrategias diferenciadas para grandes deudores. |

La segmentacion inicial utiliza solamente la antiguedad. La definicion de gran
deudor recurrente y la forma de ordenar o separar esos casos estan pendientes.
Luego de las primeras gestiones se evaluaran la voluntad y la capacidad de pago
para decidir ajustes a las lineas de accion.

Tambien debe definirse si cada linea genera una recomendacion, una tarea o un flujo
operativo, y que ocurre con las gestiones abiertas cuando cambia una configuracion.

## Acciones de cobranza y notificaciones

Los canales mencionados incluyen:

- SMS.
- WhatsApp.
- Correo electronico.
- Carta.
- Otros medios que se definan.

La Intendencia cuenta con un gateway para el envio de SMS.

**Confirmado:** el sistema realizara recordatorios automaticos por WhatsApp para
la mora temprana. Las plantillas, frecuencia, proveedor, consentimiento, estados
de entrega, respuestas y reintentos estan pendientes de definicion.

**Confirmado:** los tipos de accion aplicables a las deudas tendran operaciones de alta, consulta, modificacion y baja desde el panel de configuracion. La configuracion respetara las lineas de accion establecidas para cada segmento de mora.

Por cada accion realizada debera registrarse, como minimo:

- Deuda gestionada.
- Tipo de accion y medio utilizado.
- Fecha y hora.
- Usuario responsable.
- Si hubo respuesta.
- Texto descriptivo de lo ocurrido.

Una misma accion podra ejecutarse varias veces sobre una deuda. Cada ejecucion se conservara como un registro independiente dentro de su historial.

**Pendiente:** diferenciar formalmente tipo de accion y canal; definir la baja de tipos ya utilizados; determinar cuales acciones, ademas de WhatsApp, ejecutara el sistema y cuales registrara como externas; y definir estados, resultados, evidencias, reintentos y limites por canal.

## Convenios

Los convenios forman una clase propia identificada mediante `PADTIPO=CNV`. La
Intendencia proporcionara una consulta separada para obtenerlos.

Las deudas pueden estar relacionadas con convenios. La aplicacion tendra una seccion especifica para gestionarlos y permitira navegar desde una deuda a su convenio y desde un convenio a sus deudas.

Mientras el convenio se encuentre al dia, la deuda se considerara al dia. Si el convenio se incumple, la deuda volvera al estado que tenia antes del convenio.

Estan pendientes de definir las cardinalidades, los estados del convenio, las condiciones de incumplimiento, el tratamiento de pagos parciales y la forma de restaurar el estado anterior sin perder los cambios ocurridos durante su vigencia.

## Roles y permisos

Los roles mencionados son:

- **Administrador:** puede crear usuarios y tributos, configurar el sistema y acceder a toda la informacion y funcionalidades.
- **Notificador:** se encarga de realizar los envios o registrar las notificaciones.
- **Analista de informacion:** consulta, filtra y analiza la cartera y los resultados.
- **Aprobador:** su responsabilidad exacta no esta confirmada.

### Hipotesis sobre el aprobador

La interpretacion actual es que el aprobador no autoriza una accion antes de que se realice. Posiblemente realiza un control posterior para determinar si la accion fue ejecutada y registrada correctamente.

Un flujo posible, aun no confirmado, seria:

1. Se recomienda o asigna una accion.
2. El notificador realiza y registra la accion.
3. La accion queda pendiente de revision.
4. El aprobador la valida o la observa.
5. Una observacion puede requerir una correccion documental o una nueva gestion.

Aunque una accion sea observada, su registro original no deberia eliminarse ni modificarse de forma que se pierda la historia.

Las intimaciones formales, el reporte al Clearing, la derivacion judicial, los
embargos, las medidas cautelares y la depuracion por prescripcion requeriran roles,
autorizaciones y evidencias acordes con su impacto. El flujo exacto esta pendiente.

## Pagos

La mora temprana incluye la promocion de medios de pago en linea y del debito
automatico. Esta necesidad no implica que el sistema procese pagos o adhesiones:
debe definirse si mostrara informacion o enlaces institucionales, o si se integrara
con un proveedor.

**Confirmado:** la API dispondra de una consulta que informa las facturas pagadas dentro de un intervalo de fechas. En la etapa actual se consumira ese endpoint, pero todavia no se definio como procesara la aplicacion los datos recibidos.

La Intendencia establecio la siguiente regla de negocio: cuando la consulta informe como pagada una factura posterior dentro de una secuencia de deuda, se consideraran pagadas tambien las facturas anteriores de esa secuencia.

El ejemplo utilizado fue que, si la tercera factura aparece pagada, tambien se consideran pagadas la primera y la segunda. La numeracion fue solamente ilustrativa: no se conoce todavia que dato determina el orden entre facturas.

Estan pendientes de definir:

- El campo o criterio que establece el orden entre facturas.
- Si el sistema actualizara estados automaticamente o requerira intervencion de un usuario.
- La frecuencia y el intervalo de consulta.
- El tratamiento de pagos parciales, reversiones, anulaciones y conflictos con convenios.
- Los datos de respaldo y auditoria que deberan conservarse.

## Reportes y analisis

**Futuro:** los reportes exportables a Excel se implementaran cuando la aplicacion tenga mayor definicion. La Intendencia todavia no determino que datos, indicadores, agrupaciones o formatos necesitara.

El objetivo general es medir la reduccion de la mora, la regularizacion, la
recaudacion y la efectividad de las gestiones. Los indicadores y el alcance
analitico de la etapa inicial estan pendientes de definicion.

## Auditoria y trazabilidad

La trazabilidad es un requisito central. Toda accion realizada en la aplicacion debera permitir conocer:

- Que ocurrio.
- Quien lo hizo.
- Cuando ocurrio.
- Sobre que registro se actuo.
- Cuales eran los valores relevantes antes y despues del cambio.
- De que fuente provino la informacion, cuando corresponda.

La auditoria deberia cubrir como minimo:

- Consultas y sincronizaciones con la API.
- Altas y cambios de personas, contactos, tributos, facturas y deudas.
- Cambios de contacto principal y bajas logicas de contactos.
- Cambios de configuracion y reglas.
- Altas, cambios y bajas de tipos de accion.
- Cambios de rangos de mora y acciones aplicables por segmento.
- Acciones de cobranza repetidas y notificaciones.
- Reportes al Clearing y sus correcciones.
- Derivaciones judiciales, embargos y medidas cautelares.
- Cambios de estado por prescripcion, sin eliminar el historial de la deuda.
- Cambios de estado de convenios y de las deudas relacionadas.
- Revisiones del aprobador.
- Cambios de estado y pagos identificados mediante la API.
- Exportaciones de informacion sensible, si la institucion lo requiere.

El periodo de conservacion, acceso y nivel de detalle de la auditoria estan pendientes de definicion.

## Caracteristicas generales

- Aplicacion web responsive, utilizable en escritorio y dispositivos moviles.
- Control de acceso basado en roles.
- Panel de configuracion para administradores.
- Manejo de datos sensibles de una institucion publica.
- Capacidad de incorporar nuevas fuentes de informacion e integraciones.

## Alcance inicial tentativo

La siguiente lista incorpora los requisitos confirmados, pero todavia requiere validar el limite completo del MVP:

- Consumo de la API institucional para obtener la cartera.
- Registro y trazabilidad de las consultas y sincronizaciones.
- Gestion de contribuyentes, padrones, contactos, tributos, facturas y deudas.
- Identificacion de deudores sin datos de contacto.
- Registro de la procedencia, seleccion del principal, modificacion y baja logica de contactos.
- Filtros, busquedas y ordenamiento de la cartera.
- Clasificacion por `PADTIPO` y tributo.
- Segmentacion inicial comun basada en antiguedad.
- Aplicacion de las lineas de accion confirmadas para cada segmento.
- Configuracion de rangos y acciones aplicables por segmento.
- CRUD de tipos de accion.
- Registro e historial de acciones por deuda.
- Gestion y consulta de convenios relacionados con deudas.
- Consulta de facturas pagadas mediante API.
- Revision posterior de acciones, si se confirma ese flujo.
- Recordatorios automaticos por WhatsApp para la mora temprana.
- Registro manual o integrado de las demas acciones de cobranza.
- Roles y permisos.
- Auditoria completa.
- Interfaz web responsive.

## Funcionalidades previstas para etapas posteriores

- Procesamiento automatico de los datos del endpoint de pagos, si no se incluye en el MVP.
- Automatizacion de otros canales distintos de WhatsApp.
- Recordatorios previos al vencimiento.
- Reportes exportables a Excel.

La inclusion del gateway de SMS en el MVP esta pendiente de confirmacion.
