# Preguntas pendientes para proximas reuniones

## Objetivo

Mantener una lista viva de las definiciones que todavia necesita el proyecto. Las decisiones confirmadas se consolidan en el [relevamiento inicial](../fuentes/relevamiento-inicial.md). La [Politica de gestion de la morosidad](../fuentes/politica-gestion-morosidad-2026-09-10.md) es la fuente funcional autoritativa.

## Definiciones confirmadas

- La cartera se obtendra mediante una API institucional; no se recibiran archivos Excel ni se accedera directamente a Replica.
- La clase de deudor se determina mediante la combinacion de `PADTIPO` y tributo establecida en la politica.
- La segmentacion inicial utiliza solamente la antiguedad y aplica los mismos rangos y lineas de accion a todas las clases de deudor.
- Los segmentos desarrollados son mora temprana de 0 a 90 dias, mora inicial de 90 dias a 1 anio y mora tardia de mas de 1 anio.
- Mora temprana incluye recordatorios automaticos por WhatsApp y promocion de pagos en linea y debito automatico.
- Mora inicial incluye intimaciones, refinanciacion, contacto directo, campanias por tributo, alertas y priorizacion de grandes deudores recurrentes.
- Mora tardia incluye Clearing de Informes, derivacion judicial, embargos, medidas cautelares, prescripcion y estrategias para grandes deudores.
- Los tipos de accion tendran CRUD desde el panel de configuracion.
- El CM identifica al padron, que esta asociado a un contribuyente con codigo unico.
- Un contribuyente puede tener varios telefonos y correos, con seleccion de un contacto principal.
- Los contactos conservaran su procedencia y permitiran modificacion y baja logica.
- Las deudas podran relacionarse con convenios.
- La API informara facturas pagadas dentro de un intervalo de fechas.
- Si se informa una factura posterior pagada, se consideran pagadas las anteriores de la misma secuencia. Falta conocer que dato determina ese orden.
- Cada deuda conservara el historial de todas sus acciones, incluidas las repeticiones.
- Los reportes Excel se implementaran en una etapa posterior.

Fuentes: [Politica de gestion de la morosidad](../fuentes/politica-gestion-morosidad-2026-09-10.md) y [minuta compatible del 04/09/2026](../reuniones/2026-09-04.md).

## Prioridad 1: API y sincronizacion

1. Que endpoints estaran disponibles inicialmente?
2. Que datos, identificadores y relaciones devuelve cada endpoint?
3. Como se autentica la aplicacion y que ambientes estaran disponibles?
4. La API admite filtros, paginacion y consultas incrementales?
5. Con que frecuencia debe sincronizarse la cartera?
6. Como se informan altas, modificaciones, anulaciones y errores?
7. Que sistema se considera autoritativo cuando existe un conflicto?
8. Que proceso y plazo tendra la solicitud de endpoints adicionales?
9. Que volumen aproximado de contribuyentes, padrones, facturas y deudas debe soportarse?
10. Que tipos, formatos y valores nulos pueden tener `PADTIPO` y el codigo de tributo?
11. Cual sera el endpoint o consulta separada para `PADTIPO=CNV` y como se relacionara con la cartera principal?
12. La consulta de `FAC` devuelve siempre el universo completo necesario para aplicar la regla residual de concesiones?
13. Que ocurre con combinaciones de `PADTIPO` y tributo que no aparecen en la politica?

## Prioridad 2: modelo de deuda

1. Cual es el formato y alcance de unicidad del codigo de contribuyente?
2. Cual es el formato y alcance de unicidad del CM?
3. Un contribuyente puede estar asociado con varios padrones?
4. Un padron puede cambiar de contribuyente y debe conservarse ese historial?
5. Que identificador unico tiene una factura y que identificador tiene una deuda?
6. Una deuda representa una factura, un saldo, un conjunto de facturas u otro concepto?
7. Como se manejan pagos parciales, anulaciones, refinanciaciones, exoneraciones, reclamos o deudas suspendidas?
8. Como se detectan y resuelven contribuyentes o padrones duplicados?

## Prioridad 3: contactos

1. El contacto principal es unico para el contribuyente o se elige uno por canal?
2. Como se identifica al titular del contacto cuando no es el contribuyente?
3. Que relacion se registra entre el titular del contacto, el contribuyente y la deuda?
4. Que aplicaciones proporcionaran los contactos y mediante que mecanismo?
5. Que fuente prevalece cuando existen valores diferentes?
6. Se deben conservar todas las versiones anteriores de un contacto?
7. La baja logica debe registrar motivo, fecha y usuario?
8. Un contacto dado de baja puede reactivarse?
9. Como se marca un contacto incorrecto o desactualizado?
10. Que condiciones determinan que un deudor esta "sin datos de contacto"?

## Prioridad 4: mora, acciones y prioridad

1. Cual es el cuarto segmento mencionado pero no desarrollado en la politica?
2. El dia 90 pertenece a mora temprana o a mora inicial?
3. El limite de un anio se calcula por dias, meses o aniversario y a que segmento pertenece exactamente?
4. Desde que fecha se calcula la antiguedad de la deuda?
5. La mora se calcula por factura, deuda, padron, tributo o contribuyente?
6. Que validaciones deben impedir rangos vacios o solapados?
7. Quien puede modificar los rangos despues de analizar los primeros resultados?
8. Tipo de accion y canal son conceptos diferentes?
9. Como se da de baja un tipo de accion que ya tiene registros historicos?
10. Cada linea de accion genera una recomendacion, una tarea o un flujo obligatorio?
11. Que ocurre con gestiones pendientes cuando cambia una configuracion?
12. Que criterios definen a un gran deudor y a un deudor recurrente?
13. Como se priorizan los grandes deudores respecto de la antiguedad?
14. Que otros filtros y criterios de orden debe ofrecer la lista inicial?
15. Que datos se utilizaran para evaluar voluntad y capacidad de pago y quien podra consultarlos?

## Prioridad 5: convenios

1. Una deuda puede tener varios convenios historicos?
2. Un convenio puede incluir varias deudas o facturas?
3. Puede haber mas de un convenio activo para la misma deuda?
4. Que estados atraviesa un convenio?
5. Que condicion determina que un convenio esta al dia o incumplido?
6. Como se registran las cuotas y pagos parciales del convenio?
7. Que significa restaurar el estado anterior si durante el convenio cambiaron la antiguedad, el saldo u otros datos?
8. Que datos deben mostrarse en la seccion de convenios y en la navegacion desde una deuda?

## Prioridad 6: facturas pagadas

1. Que campo o regla de la API determina cual factura es posterior a otra?
2. La API devuelve la secuencia completa o solo las facturas pagadas?
3. Como se aplica la regla de considerar pagadas las facturas anteriores?
4. El sistema actualizara los estados automaticamente o un usuario debera confirmarlos?
5. Con que frecuencia y para que intervalo se consultara el endpoint?
6. Que ocurre ante pagos parciales, reversiones o anulaciones?
7. Como interactua esta regla con deudas incluidas en convenios?
8. Que evidencia de la respuesta de la API debe conservarse para auditoria?
9. Como se corrige un estado actualizado de forma equivocada?

## Prioridad 7: acciones y notificaciones

1. Las acciones se asignan a funcionarios o se toman desde una bandeja comun?
2. Que estados atraviesa una accion desde su creacion hasta el cierre?
3. Que significa que una gestion fue exitosa, fallida o quedo pendiente?
4. Existen limites o tiempos de espera para repetir una accion?
5. Cuales acciones, ademas de WhatsApp, ejecutara el sistema y cuales registrara como externas?
6. Se necesitan envios individuales, masivos o ambos?
7. Como se selecciona el contacto que se utilizara?
8. Deben registrarse contenido, plantillas, respuesta, entrega y errores?
9. Que evidencia debe conservarse para cada canal?
10. Que proveedor, cuenta institucional y ambiente de pruebas se utilizaran para WhatsApp?
11. Como se administraran las plantillas, el consentimiento, las respuestas y las bajas del canal WhatsApp?

### Pagos en linea y debito automatico

1. La promocion de pagos en linea mostrara informacion, generara un enlace institucional o se integrara con una pasarela?
2. Como se verificara que un enlace de pago sea autentico y corresponda al contribuyente correcto?
3. La promocion del debito automatico sera solamente informativa o permitira iniciar la adhesion?
4. Que evidencia debe conservarse de estas promociones y de las acciones iniciadas por el contribuyente?

### Acciones administrativas y judiciales

1. Las alertas sobre consecuencias administrativas y judiciales son comunicaciones al contribuyente o escalaciones internas?
2. Que condiciones y autorizaciones requiere una intimacion formal?
3. Que base juridica, umbral, aviso previo y proceso de rectificacion requiere un reporte al Clearing de Informes?
4. El sistema derivara casos al area juridica o tambien gestionara expedientes y actuaciones?
5. Quien autoriza la ejecucion judicial, los embargos y las medidas cautelares?
6. Que documentos y evidencias deben adjuntarse antes y despues de una derivacion?
7. Que norma y fecha determinan la prescripcion?
8. La depuracion por prescripcion cambia el estado o excluye la deuda de la cartera operativa?
9. Como se corrige una clasificacion o accion legal equivocada sin eliminar su historial?

### Gateway de SMS

1. Pueden proporcionar documentacion tecnica y un ambiente de pruebas?
2. Como se autentica la aplicacion?
3. Permite consultar entrega, errores y respuestas?
4. Tiene limites de volumen o frecuencia?
5. Quien autoriza y administra las plantillas o textos enviados?

## Prioridad 8: roles y aprobacion

1. El rol aprobador sigue siendo necesario?
2. Interviene antes o despues de ejecutar una accion?
3. Revisa todas las acciones o solamente algunas?
4. Puede validar, observar, solicitar una correccion o modificar el registro?
5. Una observacion genera una nueva tarea?
6. Puede una misma persona ejecutar y revisar una accion?
7. Una persona puede tener varios roles?
8. Los permisos seran fijos o configurables?
9. Como se autenticaran los usuarios?
10. Se limitara el acceso por oficina, tributo, zona u otro criterio?

## Prioridad 9: seguridad y auditoria

1. Que datos sensibles puede consultar cada rol?
2. Que eventos y valores deben quedar auditados?
3. Durante cuanto tiempo debe conservarse la auditoria?
4. Quien puede consultarla o exportarla?
5. Se debe registrar el acceso o la exportacion de informacion sensible?
6. Existen politicas institucionales de seguridad, respaldo y retencion?

## Reportes y analisis futuros

Estas preguntas no bloquean el MVP y deberan retomarse cuando la Intendencia defina sus necesidades:

1. Que reportes e indicadores necesita la Intendencia?
2. Que filtros, agrupaciones e historicos deben incluir?
3. Quienes podran generarlos y exportarlos?
4. Ademas de Excel, se necesitaran paneles o visualizaciones?
5. Que indicadores minimos deben mostrarse durante la etapa inicial, si corresponde?

## Definicion del MVP

1. El consumo y visualizacion de la cartera mediante API forman parte del primer incremento entregable?
2. El procesamiento del endpoint de pagos sera automatico, asistido o solamente informativo?
3. La gestion completa de convenios forma parte del MVP?
4. Ademas de los recordatorios automaticos por WhatsApp, el envio mediante el gateway de SMS forma parte del MVP?
5. La revision por un aprobador forma parte del MVP?
6. Cuales de las acciones confirmadas por la politica deben quedar operativas en el primer incremento?
7. Que funciones se aceptan manuales durante la primera etapa?
8. Cuantos usuarios utilizaran la aplicacion?
9. Cuales son las fechas, hitos y criterios de aceptacion?

## Insumos a solicitar

- Documentacion OpenAPI o equivalente de la API institucional.
- Ejemplos anonimizados de las respuestas de cada endpoint.
- Diccionario de datos e identificadores.
- Consulta y ejemplos anonimizados para convenios `PADTIPO=CNV`.
- Lista de tipos de deuda, estados, acciones y canales.
- Ejemplos completos de gestiones, convenios y secuencias de facturas pagadas.
- Documentacion del gateway de SMS.
- Documentacion de la integracion institucional con WhatsApp.
- Procedimientos y fundamentos aplicables a Clearing, ejecucion judicial, embargos y prescripcion.
- Informacion institucional de pagos en linea y debito automatico.
- Politicas institucionales de seguridad, auditoria y retencion.

## Registro de decisiones

Las decisiones de stack, Nginx, tiempo real con Reverb/Echo, procesos Laravel y
colas en PostgreSQL se registran en
[Arquitectura del sistema, seccion 8](../modelado/arquitectura.md#8-registro-de-decisiones-tecnicas).
Los supuestos de infraestructura que requieren confirmacion con la Intendencia
estan en la seccion 7 del mismo documento.

| Fecha | ID | Tema | Decision | Fuente |
| --- | --- | --- | --- | --- |
| 04/09/2026 | DEC-2026-09-04-01 | Fuente de datos | Se utilizara una API; no habra Excel ni acceso directo a Replica | [Minuta](../reuniones/2026-09-04.md) |
| 04/09/2026 | DEC-2026-09-04-02 | Reportes Excel | Se difieren a una etapa posterior | [Minuta](../reuniones/2026-09-04.md) |
| 04/09/2026 | DOM-2026-09-04-01 | Padron | El CM identifica al padron asociado a un contribuyente con codigo unico | [Minuta](../reuniones/2026-09-04.md) |
| 04/09/2026 | RN-2026-09-04-01 | Convenios | La deuda queda al dia durante el cumplimiento y restaura su estado ante incumplimiento | [Minuta](../reuniones/2026-09-04.md) |
| 04/09/2026 | RN-2026-09-04-02 | Pagos | Una factura posterior pagada implica que las anteriores de la secuencia estan pagadas | [Minuta](../reuniones/2026-09-04.md) |
| 10/09/2026 | POL-2026-09-10-01 | Fuente funcional | La politica de gestion de la morosidad es la fuente autoritativa | [Politica](../fuentes/politica-gestion-morosidad-2026-09-10.md) |
| 10/09/2026 | DOM-2026-09-10-01 | Clases de deudor | La clase se determina mediante `PADTIPO` y tributo | [Politica](../fuentes/politica-gestion-morosidad-2026-09-10.md) |
| 10/09/2026 | RN-2026-09-10-01 | Segmentacion | Los rangos iniciales comunes se basan solamente en antiguedad | [Politica](../fuentes/politica-gestion-morosidad-2026-09-10.md) |
| 10/09/2026 | RN-2026-09-10-02 | Cobranza | Las lineas de accion se determinan por segmento de mora | [Politica](../fuentes/politica-gestion-morosidad-2026-09-10.md) |
