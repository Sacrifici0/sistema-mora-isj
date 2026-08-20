# Relevamiento inicial

## Proyecto

Sistema de Gestion de Morosidad para la Intendencia de San Jose, en el marco del Proyecto Fin de Carrera 2026 de Tecnologo en Informatica.

## Estado del documento

Este documento reune la informacion del documento inicial del proyecto y de la primera reunion con el cliente. El alcance todavia esta en etapa de descubrimiento.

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

- **Padron/persona:** el cliente utilizo el termino "padron" para referirse a la persona o contribuyente. La relacion exacta entre padron y persona esta pendiente de confirmacion.
- **Tributo:** concepto por el que se genera una obligacion. El administrador podra gestionar los tributos disponibles.
- **Factura:** documento con fecha de vencimiento que representa una obligacion.
- **Deuda vencida:** factura cuyo vencimiento ya ocurrio y que mantiene un importe pendiente.
- **Mora:** clasificacion de la deuda segun su antiguedad y, posiblemente, su importe.
- **SUCIVE:** fuente de algunas deudas, por ejemplo multas de transito. Su informacion se actualiza aproximadamente una vez al mes.
- **Intendencia:** fuente de otras deudas, con una frecuencia de actualizacion mayor que SUCIVE.
- **Replica:** base de datos transaccional que contiene informacion de las deudas y a la cual se preve acceder en una etapa posterior.

El cliente indico que aproximadamente el 95 % de las deudas corresponden a patente urbana y rural.

## Fuentes e ingreso de datos

### Etapa inicial

**Confirmado:** la informacion de las deudas se recibira mediante archivos Excel exportados desde otro sistema.

El proceso de importacion deberia permitir:

- Identificar el archivo y la fecha de cada carga.
- Validar su estructura y contenido.
- Informar registros aceptados, rechazados o con advertencias.
- Evitar duplicaciones al volver a procesar informacion.
- Conservar trazabilidad del origen de los datos.

El formato, las columnas, los identificadores y las reglas de actualizacion del archivo estan pendientes de definicion.

### Integracion futura

**Futuro:** la Intendencia proporcionaria un `connectionString` y las consultas necesarias para obtener la informacion desde Replica. Las consultas serian preparadas por la institucion debido a la sensibilidad de los datos.

Tambien se preve obtener o complementar datos de contacto desde otros sistemas. Cada direccion, telefono o correo deberia conservar como minimo:

- Sistema o archivo de origen.
- Fecha en la que fue obtenido.
- Valor recibido.
- Estado de validez, si corresponde.

**Pendiente:** definir que dato prevalece cuando distintas fuentes entregan valores diferentes y si deben conservarse las versiones anteriores.

## Personas y datos de contacto

No todas las personas cuentan con direccion, telefono o correo electronico. La aplicacion debera permitir identificar y filtrar a los deudores que no tengan informacion de contacto suficiente.

Una persona podria tener informacion proveniente de diferentes sistemas. Por este motivo, la procedencia de cada dato es parte fundamental de la trazabilidad.

Estan pendientes de definir:

- El identificador unico de una persona.
- La relacion entre persona, contribuyente y padron.
- Las reglas para detectar personas duplicadas.
- La posibilidad de tener varios domicilios, telefonos o correos.
- La forma de marcar datos incorrectos o desactualizados.

## Deudas y clasificacion de mora

El alcance inicial se concentra en facturas vencidas. La notificacion previa al vencimiento no forma parte del alcance actual, principalmente por los costos asociados a los canales de mensajeria.

La clasificacion mencionada por el cliente es:

- Mora temprana: menos de 90 dias.
- Mora intermedia: mas de 90 dias y menos de un anio.
- Mora tardia: mas de un anio.

**Confirmado:** los rangos deberan ser configurables por un administrador desde un panel de configuracion.

**Pendiente:** los rangos expresados dejan sin resolver exactamente el dia 90 y exactamente el anio. Tambien debe definirse como participa el importe de la deuda, ya que el cliente indico que en la mora cuentan tanto los dias como el importe.

La aplicacion debera permitir filtrar al menos por:

- Tributo.
- Fuente de la deuda, como SUCIVE o Intendencia.
- Antiguedad o categoria de mora.
- Estado de la deuda.
- Disponibilidad de datos de contacto.

Otros filtros, como rango de importe, estan pendientes de validacion.

## Reglas y priorizacion de cobranza

La Intendencia esta elaborando un documento con las reglas que indican como actuar segun el estado de una deuda.

El sistema debera utilizar esas reglas para identificar y priorizar la gestion a realizar con cada deudor.

Estan pendientes de definir:

- Las reglas concretas.
- Si las reglas se aplican por factura, deuda, tributo, persona o una combinacion.
- Si seran configurables desde la aplicacion.
- Como intervienen la antiguedad y el importe.
- Como se resuelven reglas que producen resultados contradictorios.
- Si una recomendacion genera automaticamente una tarea para un usuario.

## Acciones de cobranza y notificaciones

Los medios posibles incluyen:

- SMS.
- WhatsApp.
- Correo electronico.
- Carta.
- Otros medios que se definan.

La Intendencia cuenta con un gateway para el envio de SMS.

Por cada accion realizada debera registrarse, como minimo:

- Persona o deuda gestionada.
- Tipo de accion y medio utilizado.
- Fecha y hora.
- Usuario responsable.
- Si hubo respuesta.
- Observaciones.

**Pendiente:** definir si el sistema enviara efectivamente las notificaciones o si inicialmente solo registrara acciones realizadas por fuera de la aplicacion. Tambien debe definirse el ciclo de vida de cada canal, por ejemplo entrega, error, respuesta o devolucion de una carta.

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

### Etapa inicial

La verificacion del pago sera manual:

1. Un usuario consulta otra aplicacion.
2. Verifica si el deudor pago.
3. Registra en este sistema el cambio al estado correspondiente.

Esta operacion debe quedar auditada. Esta pendiente definir quien puede realizarla, que evidencia debe registrar y como se corrigen errores.

### Integracion futura

Se espera integrar el sistema con la aplicacion que informa los pagos para actualizar las deudas automaticamente y reducir errores humanos.

## Reportes y analisis

**Confirmado:** la aplicacion debera generar reportes exportables a Excel.

Los reportes, indicadores, agrupaciones y formatos concretos estan pendientes de definicion. El objetivo general es medir la cartera, las gestiones realizadas, sus resultados y la eficiencia de la recaudacion.

## Auditoria y trazabilidad

La trazabilidad es un requisito central. Toda accion realizada en la aplicacion debera permitir conocer:

- Que ocurrio.
- Quien lo hizo.
- Cuando ocurrio.
- Sobre que registro se actuo.
- Cuales eran los valores relevantes antes y despues del cambio.
- De que fuente provino la informacion, cuando corresponda.

La auditoria deberia cubrir como minimo:

- Importaciones y sincronizaciones.
- Altas y cambios de personas, contactos, tributos, facturas y deudas.
- Cambios de configuracion y reglas.
- Acciones de cobranza y notificaciones.
- Revisiones del aprobador.
- Cambios manuales de estado y registro de pagos.
- Exportaciones de informacion sensible, si la institucion lo requiere.

El periodo de conservacion, acceso y nivel de detalle de la auditoria estan pendientes de definicion.

## Caracteristicas generales

- Aplicacion web responsive, utilizable en escritorio y dispositivos moviles.
- Control de acceso basado en roles.
- Panel de configuracion para administradores.
- Manejo de datos sensibles de una institucion publica.
- Capacidad de incorporar nuevas fuentes de informacion e integraciones.

## Alcance inicial tentativo

La siguiente lista es una propuesta de MVP y requiere validacion:

- Importacion de cartera mediante Excel.
- Registro y validacion de importaciones.
- Gestion de personas, contactos, tributos, facturas y deudas.
- Identificacion de deudores sin datos de contacto.
- Filtros y busquedas de cartera.
- Clasificacion configurable de mora.
- Aplicacion de las reglas iniciales de cobranza.
- Asignacion y registro de acciones.
- Revision posterior de acciones, si se confirma ese flujo.
- Registro manual de notificaciones.
- Verificacion y registro manual de pagos.
- Roles y permisos.
- Auditoria completa.
- Reportes exportables a Excel.
- Interfaz web responsive.

## Funcionalidades previstas para etapas posteriores

- Conexion directa con Replica.
- Integracion automatica con el sistema de pagos.
- Obtencion de contactos desde otros sistemas.
- Envio automatico por diferentes canales.
- Recordatorios previos al vencimiento.

La inclusion del gateway de SMS en el MVP esta pendiente de confirmacion.
