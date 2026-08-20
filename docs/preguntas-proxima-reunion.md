# Preguntas para la proxima reunion

## Objetivo

Validar el flujo operativo real, conocer la estructura de los datos y acordar un limite inicial para el proyecto. No es necesario cerrar todos los detalles en una sola reunion, pero si distinguir requisitos confirmados de interpretaciones del equipo.

## Prioridad 1: entender el proceso de trabajo

1. Cuando ingresa una nueva cartera de deudas, que pasos realizan actualmente hasta cerrar una gestion?
2. Quien decide que accion se debe realizar con cada deudor?
3. Las reglas generan una recomendacion, una tarea obligatoria o solo una prioridad?
4. Las acciones se asignan a funcionarios concretos o se toman desde una bandeja comun?
5. Que estados puede atravesar una accion desde que se propone hasta que se cierra?
6. Que significa que una gestion fue exitosa, fallida o quedo pendiente?
7. Existen plazos para realizar o volver a intentar una accion?

## Prioridad 2: aclarar el rol aprobador

Plantear un caso concreto: "Un funcionario envio un SMS y registro la gestion. Que ocurre despues?"

1. El aprobador interviene antes o despues de ejecutar la accion?
2. Revisa todas las acciones o solamente algunas?
3. Que aspectos controla: la decision, la ejecucion, el contenido, la evidencia o el registro?
4. Que decisiones puede tomar: validar, observar, solicitar correccion u otra?
5. Que sucede cuando considera que una accion estuvo mal realizada?
6. Puede modificar el registro o solo agregar una observacion?
7. Una observacion genera una nueva tarea para el notificador?
8. Quien puede resolver o cerrar una observacion?
9. Puede una misma persona ejecutar y revisar una accion?
10. Existen acciones que si requieren autorizacion previa?
11. "Aprobador" es el nombre correcto o representa mejor un rol de revisor o supervisor?

## Prioridad 3: conocer los datos de entrada

1. Pueden proporcionar un archivo Excel de ejemplo con datos anonimizados?
2. Que columnas tendra el archivo?
3. Cuales son obligatorias y que formato utiliza cada una?
4. Que identificador unico permite reconocer a una persona: cedula, RUT, numero de padron u otro?
5. Que identificador unico tiene una factura o deuda?
6. Una persona puede tener varios padrones, tributos, facturas y domicilios?
7. Como debe actuar el sistema cuando una nueva importacion contiene registros ya existentes?
8. Los archivos contienen la cartera completa o solamente altas y modificaciones?
9. Como se informan anulaciones, correcciones, pagos parciales o saldos actualizados?
10. Que volumen aproximado de personas, facturas y deudas maneja cada carga?
11. Con que frecuencia se actualiza cada fuente?
12. El archivo de SUCIVE se recibe separado de la informacion de la Intendencia?

## Prioridad 4: personas y datos de contacto

1. Padron y persona representan exactamente lo mismo?
2. Una persona puede tener mas de un padron?
3. Como se detectan personas duplicadas?
4. Una persona puede tener varios telefonos, correos y direcciones?
5. Se necesita identificar un dato de contacto como principal?
6. Como se marca un telefono, correo o domicilio incorrecto o desactualizado?
7. Que ocurre cuando dos sistemas proporcionan datos diferentes?
8. Existe una fuente que tenga prioridad sobre las demas?
9. Se deben conservar los valores anteriores y su procedencia?
10. Que condiciones determinan que un deudor esta "sin datos"?

## Prioridad 5: deudas, mora y reglas

1. La mora se calcula por factura, por tributo, por persona o sobre la deuda total?
2. Como deben incluirse exactamente los dias 90 y 365 en los rangos?
3. Se usa el anio calendario o una cantidad fija de dias?
4. Como influye el importe en la clasificacion o en la prioridad?
5. Se utilizaran matrices que combinen antiguedad e importe?
6. Las reglas seran iguales para todos los tributos y fuentes?
7. Las reglas deben poder configurarse desde la aplicacion o inicialmente pueden implementarse en el sistema?
8. Quien esta autorizado a crear y modificar reglas?
9. Que debe suceder con las gestiones pendientes cuando cambia una regla?
10. Existen montos minimos por debajo de los cuales no se realiza una gestion?
11. Como se manejan pagos parciales, convenios, refinanciaciones, exoneraciones, reclamos o deudas suspendidas?
12. Una factura puede volver a quedar impaga despues de haber sido marcada como pagada?

## Prioridad 6: notificaciones y canales

1. El sistema debe enviar las notificaciones o solo registrar envios realizados externamente?
2. Que canales deben estar disponibles en la primera version?
3. Se necesitan envios individuales, masivos o ambos?
4. Como se selecciona el dato de contacto que se utilizara?
5. Se necesita registrar o aprobar el contenido antes de enviarlo?
6. Existiran plantillas por tributo, nivel de mora o canal?
7. Que significa "hubo respuesta" en cada canal?
8. Deben registrarse estados como enviado, entregado, rechazado, respondido o devuelto?
9. Como se registra una carta, su entrega y una posible devolucion?
10. Se permiten reintentos y existe un limite o tiempo de espera entre ellos?
11. Que costos o limites de mensajeria deben contemplarse?

### Gateway de SMS

1. Pueden proporcionar documentacion tecnica del gateway?
2. Dispone de un ambiente de pruebas?
3. Como se autentica una aplicacion?
4. Permite consultar entrega, errores y respuestas?
5. Tiene limites de volumen o frecuencia?
6. Quien autoriza y administra las plantillas o textos enviados?

## Prioridad 7: pagos

1. Que usuario o rol puede marcar manualmente una deuda como pagada?
2. Que informacion debe registrar para respaldar la verificacion?
3. Se debe indicar la aplicacion consultada, fecha, importe y referencia del pago?
4. Puede haber pagos parciales?
5. Como se corrige un pago marcado por error?
6. La correccion requiere revision o autorizacion?
7. Que demora puede existir entre el pago y su aparicion en el otro sistema?
8. Que datos y mecanismo ofrecera la futura integracion de pagos?

## Prioridad 8: usuarios, seguridad y auditoria

1. Una persona puede tener varios roles?
2. Los permisos de cada rol seran fijos o configurables?
3. Como se autenticaran los usuarios: cuentas propias, directorio institucional u otro mecanismo?
4. Que datos sensibles puede consultar cada rol?
5. Se debe limitar el acceso por oficina, tributo, zona u otro criterio?
6. Que acciones deben quedar auditadas?
7. Durante cuanto tiempo debe conservarse la auditoria?
8. Quien puede consultar o exportar la auditoria?
9. Se debe registrar el acceso o la exportacion de informacion sensible?
10. Existen politicas institucionales de seguridad, respaldo y retencion de datos?

## Prioridad 9: reportes y medicion

1. Que reportes utilizan actualmente?
2. Pueden proporcionar ejemplos anonimizados?
3. Que indicadores consideran necesarios para medir la gestion?
4. Necesitan medir deuda recuperada, acciones realizadas, respuestas, tiempos y efectividad por canal?
5. Que filtros y agrupaciones deben tener los reportes?
6. Quienes pueden generar y exportar reportes?
7. Ademas de Excel, necesitan visualizaciones o paneles dentro de la aplicacion?
8. Los reportes deben reflejar el estado actual o permitir consultar historicos?

## Definicion del MVP

1. Cuales son las funcionalidades indispensables para considerar util la primera version?
2. La primera version debe conectarse a Replica o basta con importar Excel?
3. El envio real mediante el gateway de SMS forma parte del MVP?
4. La revision posterior por un aprobador forma parte del MVP?
5. Que canales, tributos y fuentes deben incluirse inicialmente?
6. Que funciones se aceptan de forma manual durante la primera etapa?
7. Cual es el volumen esperado y cuantos usuarios utilizaran la aplicacion?
8. Cuales son las fechas, hitos y criterios de aceptacion del proyecto?

## Insumos a solicitar

- Archivo Excel anonimizado que represente una carga real.
- Diccionario o descripcion de las columnas del archivo.
- Documento de reglas de cobranza que esta preparando la Intendencia.
- Ejemplos anonimizados de reportes actuales o esperados.
- Lista de tributos, fuentes y estados utilizados.
- Ejemplos completos de gestiones reales, desde la deuda hasta su cierre.
- Documentacion del gateway de SMS.
- Descripcion de Replica y de la futura forma de acceso, sin solicitar credenciales reales.
- Informacion sobre el sistema en el que actualmente se verifican los pagos.
- Politicas institucionales aplicables a datos sensibles, auditoria y retencion.

## Definiciones pendientes registradas

| Tema | Estado actual | Decision necesaria |
| --- | --- | --- |
| Rol aprobador | Hipotesis de revision posterior | Confirmar momento, alcance y consecuencias de la revision |
| Padron y persona | Terminos usados como equivalentes | Confirmar relacion e identificadores |
| Rangos de mora | Limites incompletos | Definir limites sin espacios ni solapamientos |
| Importe de la deuda | Se indico que influye en la mora | Definir si clasifica, prioriza o determina acciones |
| Reglas de cobranza | Documento en elaboracion | Recibir reglas y definir si seran configurables |
| Excel de entrada | Mecanismo inicial confirmado | Definir formato, volumen y estrategia de actualizacion |
| Origen de contactos | Pueden provenir de varios sistemas | Definir prioridad, vigencia e historial |
| Notificaciones | Canales identificados | Definir canales del MVP y si el envio sera automatico |
| Gateway de SMS | Disponible en la Intendencia | Definir alcance e integracion tecnica |
| Pagos | Verificacion manual inicial | Definir flujo, responsables, evidencia y correcciones |
| Integracion de pagos | Prevista a futuro | Definir sistema, datos y mecanismo |
| Replica | Acceso futuro previsto | Definir tecnologia, consultas y restricciones |
| Reportes | Exportacion a Excel confirmada | Definir contenido, indicadores y permisos |
| Auditoria | Requisito central | Definir detalle, acceso y conservacion |
| MVP | Propuesta preliminar | Acordar funciones, exclusiones y criterios de aceptacion |

## Registro de decisiones de reunion

Completar una fila por cada definicion acordada.

| Fecha | Tema | Decision | Responsable/validado por | Consecuencia o tarea |
| --- | --- | --- | --- | --- |
| | | | | |
