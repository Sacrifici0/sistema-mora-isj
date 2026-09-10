# Politica de gestion de la morosidad

## Fuente y estado

- Fuente original: [documento DOCX entregado por la Intendencia](../Politica%20Gesti%C3%B3n%20Morosidad%20simplificada-%20Alcance%20para%20Sistema%20Gsti%C3%B3n%20Morosidad%20UTEC.docx).
- Fecha de recepcion: 10/09/2026.
- Estado: confirmado por el cliente y fuente funcional autoritativa.

Esta transcripcion normaliza el contenido para mantenerlo y referenciarlo desde el
resto de la documentacion. Ante una diferencia con documentos anteriores,
prevalece esta politica.

## Objetivos

- Reducir la morosidad.
- Mejorar la recaudacion.
- Regularizar la situacion de los contribuyentes.
- Generar criterios claros y justos.

## Clasificacion de deudores

La clase se determina mediante la combinacion de `PADTIPO` y codigo de tributo.

| Clase | PADTIPO | Tributos o regla |
| --- | --- | --- |
| CIU | `CIU` | `201`, `301`, `2401`, `3101`, `3801` |
| CIR | `CIR` | `101`, `3802` |
| Convenios | `CNV` | Se recibira una consulta separada. |
| Impuesto Ley 12.700 | `SEM` | `35701`, `801`, `802` |
| Concesiones | `FAC` | Todos los codigos devueltos por la consulta excepto `10206`, `7502` y `7503`. |
| Instituciones Piscina Fraternidad | `FAC` | `10206` |
| Hogar estudiantil | `FAC` | `7502`, `7503` |

## Criterio de segmentacion

La segmentacion inicial utilizara solamente la antiguedad de la deuda y aplicara
las mismas lineas de accion a todas las clases de deudor dentro de un mismo
segmento. Luego de las primeras gestiones se analizaran la voluntad y la capacidad
de pago para evaluar modificaciones.

Los rangos son propuestas iniciales confirmadas por el cliente y podran ajustarse
despues de analizar los resultados de las gestiones.

## Segmentos y lineas de accion

### Mora temprana: 0 a 90 dias

Perfil: contribuyentes que se atrasaron, pero no son morosos estructurales.

Objetivo: regularizar rapidamente sin generar conflicto.

Lineas de accion:

- Recordatorios automaticos por WhatsApp.
- Promocion de medios de pago en linea.
- Promocion del debito automatico.

### Mora inicial: 90 dias a 1 anio

Perfil: contribuyentes con deuda persistente, comportamiento irregular o atrasos
reiterados. Existe una posibilidad alta de recuperacion voluntaria, pero comienza
a existir riesgo de incobrabilidad futura.

Ejemplos: reincidencia, varios periodos impagos, incumplimiento parcial de
convenios y capacidad de pago variable.

Objetivo: lograr la regularizacion y aumentar la percepcion de riesgo por
incumplimiento.

Lineas de accion:

- Intimaciones formales.
- Convenios de refinanciacion.
- Contacto telefonico o personalizado.
- Campanias especificas por tipo de tributo.
- Alertas sobre consecuencias administrativas y judiciales.
- Priorizacion de grandes deudores recurrentes.

### Mora tardia: mas de 1 anio de atraso

Perfil: deudas antiguas con bajo nivel de respuesta espontanea. Puede incluir
contribuyentes con conflictos, insolvencia, desinteres o estrategias sistematicas
de no pago.

Objetivo: maximizar la recuperacion posible y fortalecer la percepcion
institucional de control y exigibilidad.

Lineas de accion:

- Clearing de Informes.
- Derivacion a ejecucion judicial.
- Embargos y medidas cautelares cuando corresponda.
- Depuracion de cartera incobrable por prescripcion.
- Estrategias diferenciadas para grandes deudores.

## Precisiones pendientes

El documento fuente declara cuatro segmentos, pero desarrolla solamente tres. No
se agregara un cuarto segmento hasta que la Intendencia lo defina.

Tambien debe precisarse la inclusion exacta del dia 90 y del limite de un anio. El
sistema no debera implementar rangos superpuestos a partir de una interpretacion
no confirmada.
