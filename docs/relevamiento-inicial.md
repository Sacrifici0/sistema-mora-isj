# Relevamiento inicial

## Proyecto

Sistema de Gestion de Morosidad para la Intendencia de San Jose, en el marco del Proyecto Fin de Carrera 2026 de Tecnologo en Informatica.

## Estado del documento

Este documento consolida la informacion del documento inicial del proyecto, la primera reunion con el cliente y la [reunion del 04/09/2026](reuniones/2026-09-04.md). El alcance todavia esta en etapa de descubrimiento.

Para evitar tomar interpretaciones como requisitos definitivos, se utilizan las siguientes categorias:

- **Confirmado:** necesidad expresada por el cliente o incluida en el documento del proyecto.
- **Hipotesis:** interpretacion que debe validarse con el cliente.
- **Pendiente:** aspecto que todavia no fue definido.
- **Futuro:** necesidad prevista para una etapa posterior.

## Problema a resolver

Actualmente, la gestion de morosidad tiene procesos dispersos y un componente manual importante. Esto dificulta:

- Centralizar la informacion de contribuyentes y deudas.
- Clasificar y segmentar a los deudores.
- Priorizar las acciones de cobranza.
- Registrar y seguir las gestiones realizadas.
- Evaluar la efectividad de las acciones.
- Utilizar los recursos de cobranza de forma eficiente.

El sistema debera ayudar a los funcionarios a determinar a quien gestionar, que accion realizar, registrar lo realizado y medir los resultados.

## Conceptos del dominio

- **Contribuyente:** persona o entidad con un codigo unico a la que se asocian padrones. La cardinalidad exacta entre contribuyente y padron esta pendiente de confirmacion.
- **Padron:** registro identificado por un CM y asociado a un contribuyente.
- **CM:** Codigo Municipal que identifica al padron del deudor.
- **Tipo de deuda o tributo:** concepto por el que se genera una obligacion. Durante la reunion del 04/09/2026 tambien se utilizo la expresion "tipo de deudor" con este significado.
- **Factura:** documento con fecha de vencimiento que representa una obligacion.
- **Deuda vencida:** factura cuyo vencimiento ya ocurrio y que mantiene un importe pendiente.
- **Mora:** clasificacion de la deuda segun su antiguedad, con rangos configurables por tipo de deuda o tributo.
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

**Confirmado:** cada tipo de deuda o tributo tendra sus propios rangos de mora configurables desde el panel de configuracion.

Durante la reunion del 04/09/2026 se utilizaron valores diferentes para multas y contribucion con el unico fin de explicar la configuracion. Los valores mencionados no constituyen rangos definitivos.

**Pendiente:** definir las categorias, sus limites inclusivos, el significado del dia 0, el ultimo rango abierto, la unidad sobre la que se calcula la mora y las validaciones que eviten espacios o solapamientos.

La aplicacion debera permitir filtrar al menos por:

- Tributo.
- Fuente de la deuda, como SUCIVE o Intendencia.
- Antiguedad o categoria de mora.
- Estado de la deuda.
- Disponibilidad de datos de contacto.

Tambien debera poder filtrarse por rango de importe. Los demas filtros y sus combinaciones estan pendientes de validacion.

## Reglas y priorizacion de cobranza

Para cada tipo de deuda o tributo se configuraran los rangos de mora y las acciones o canales que se pueden utilizar. Esta configuracion delimitara las gestiones disponibles para cada deuda.

Al ingresar a la aplicacion se mostrara una lista de deudores con este orden predeterminado:

1. Mayor antiguedad de mora.
2. Mayor monto de deuda, para deudas con igual antiguedad.

El usuario podra aplicar filtros y cambiar el criterio de orden.

Estan pendientes de definir las reglas concretas de cobranza, si generan recomendaciones o tareas, como se resuelven resultados contradictorios y que ocurre con las gestiones abiertas cuando cambia una configuracion.

## Acciones de cobranza y notificaciones

Los canales mencionados incluyen:

- SMS.
- WhatsApp.
- Correo electronico.
- Carta.
- Otros medios que se definan.

La Intendencia cuenta con un gateway para el envio de SMS.

**Confirmado:** los tipos de accion aplicables a las deudas tendran operaciones de alta, consulta, modificacion y baja desde el panel de configuracion. Cada tipo de deuda o tributo tendra configuradas las acciones o canales habilitados.

Por cada accion realizada debera registrarse, como minimo:

- Deuda gestionada.
- Tipo de accion y medio utilizado.
- Fecha y hora.
- Usuario responsable.
- Si hubo respuesta.
- Texto descriptivo de lo ocurrido.

Una misma accion podra ejecutarse varias veces sobre una deuda. Cada ejecucion se conservara como un registro independiente dentro de su historial.

**Pendiente:** diferenciar formalmente tipo de accion y canal; definir la baja de tipos ya utilizados; determinar si el sistema enviara las notificaciones o registrara acciones externas; y definir estados, resultados, evidencias, reintentos y limites por canal.

## Convenios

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

## Pagos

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

El objetivo general de medir la cartera, las gestiones y la eficiencia de la recaudacion se mantiene, pero el alcance analitico de la etapa inicial esta pendiente de definicion.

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
- Cambios de rangos de mora y acciones habilitadas por tipo de deuda o tributo.
- Acciones de cobranza repetidas y notificaciones.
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
- Lista inicial ordenada por antiguedad de mora y luego por monto.
- Filtros, busquedas y ordenamiento de la cartera.
- Rangos de mora configurables por tipo de deuda o tributo.
- Aplicacion de las reglas iniciales de cobranza.
- Configuracion de acciones habilitadas por tipo de deuda o tributo.
- CRUD de tipos de accion.
- Registro e historial de acciones por deuda.
- Gestion y consulta de convenios relacionados con deudas.
- Consulta de facturas pagadas mediante API.
- Revision posterior de acciones, si se confirma ese flujo.
- Registro manual de notificaciones.
- Roles y permisos.
- Auditoria completa.
- Interfaz web responsive.

## Funcionalidades previstas para etapas posteriores

- Procesamiento automatico de los datos del endpoint de pagos, si no se incluye en el MVP.
- Envio automatico por diferentes canales.
- Recordatorios previos al vencimiento.
- Reportes exportables a Excel.

La inclusion del gateway de SMS en el MVP esta pendiente de confirmacion.
