# Clasificaciones de mora — Iteración 3: motor dinámico

## Reglas vigentes

`ClasificacionDeudor` lee las reglas activas de `clases_deudor`: ya no contiene
el catálogo institucional como constantes PHP. El catálogo público mantiene los
códigos de las reglas iniciales y usa `id:<ID>` para reglas nuevas sin código.
Ambas variantes son aceptadas por el filtro `clasificacion_deudor`.

Se normalizan PADTIPO y códigos recibidos; se aceptan separadores de coma,
punto y coma o espacios y ceros iniciales. Una exclusión exige al menos un
código numérico fuera de la lista: valores vacíos o texto no producen una
coincidencia. Se pueden obtener varias clases para una deuda agregada.

## Proyección de mora

`MoraActual` evalúa cada clase mediante una consulta lateral de PostgreSQL:

1. Fecha de cálculo de Uruguay y días desde `fecha_primera_vencida`.
2. Clases activas coincidentes y códigos que justifican cada coincidencia.
3. Perfil específico de cada clase, o general cuando el específico no existe.
4. Nivel y límites aplicados a cada clase.

Si no hay clases coincidentes, se evalúa el perfil general sin crear una clase
ficticia. Si no hay perfil aplicable se informa el motivo y no se asigna segmento.
Una fecha ausente o futura produce días nulos y conserva la clasificación por
códigos, aunque no pueda determinarse el segmento.

No se guardan días, clases, segmentos ni transiciones al consultar. Los límites
iniciales del perfil son 0–90, 91–364 y desde 365 días, también en años bisiestos.
Las ediciones de configuración se aplican a la siguiente consulta. No se usa
una caché persistente de reglas que requiera invalidación o reiniciar servicios.

## Contrato de lectura

Listado de Cartera, detalle de deuda y deudas del padrón incorporan:

- `clasificaciones_deudor`: ID, código, nombre, PADTIPO, modo, códigos de la
  regla y coincidentes, versiones, origen general/específico, segmento con
  límites y motivo cuando no pudo calcularse.
- `segmentos_mora`: niveles y nombres distintos presentes en la deuda.
- `clasificacion_explicacion`: campos faltantes y motivo de ausencia de clases.
- `mora_explicacion`: fecha base, fecha de cálculo, uso general sin clase y motivo.

Los campos singulares heredados (`rango_mora_id`, `rango_mora`, `segmento`) se
conservan como puente con el catálogo anterior cuando todas las evaluaciones
tienen un único nivel y hay una referencia general activa/vigente. Si hay
segmentos diferentes son nulos; no se elige el más severo. Los límites vigentes
se leen de cada clasificación, no de los campos del rango heredado.

Los rangos por tributo de la tabla anterior ya no determinan el cálculo. Las
clases configurables y sus perfiles son la fuente actual. Las referencias de
acciones se conservan: por nivel se resuelve la fila general activa y vigente
de `rangos_mora`, priorizando versión e ID, sin utilizar sus límites antiguos.

## Filtros y totales

`segmento_nivel=1|2|3` es el filtro nuevo. `rango_mora_id` sigue aceptándose,
resuelto al nivel de esa referencia para compatibilidad.

Si se combinan clase y segmento, ambos deben coincidir **en la misma clase**.
`sin_clasificar=1` conserva el significado de falta de segmento calculable,
no el de falta de clasificación por códigos. Una deuda multisegmento no es
una deuda sin segmento.

Las consultas usan `EXISTS`, sin multiplicar las filas ni paginar en memoria.
El resumen hace tres consultas acotadas por nivel y deduplica cada deuda dentro
de cada subtotal. Una misma deuda puede participar en distintos subtotales:
`segmentos_no_sumables=true` y la interfaz lo explican. Los importes se mantienen
decimales; nulos y negativos conservan su significado.

## Acciones e interfaz

Las acciones disponibles consideran todos los niveles calculados e informan
el segmento y las clases que las habilitan. Se mantienen las comprobaciones de
habilitación, vigencia, tipo y canal. El registro de gestiones vuelve a evaluar
la disponibilidad antes de guardar. La gestión continúa vinculada a la deuda
agregada; esta iteración no introduce atribución financiera por clase.

La interfaz existente muestra los segmentos por clase y sus explicaciones;
los filtros usan nivel lógico. El resumen aclara que los subtotales no se suman.
La pantalla de tipos de acción indica que los días dependen de la clasificación.
La entrada histórica abierta ya no se etiqueta como «Rango actual». Las pestañas
de administración corresponden a la iteración 4.

## Verificación

`MoraConfigurableTest` cubre reglas nuevas y editadas vía API sin reimportación,
desactivación, exclusión, configuración general, segmentos múltiples, filtros
combinados, explicaciones, límites 30/31, 90/91 y 364/365, año bisiesto,
cambio de día en Uruguay, importes nulos/negativos, acciones y revalidación al
registrar. También verifica que el número de consultas no crece por fila.

Las pruebas anteriores que dependían de constantes ahora cargan explícitamente
el catálogo inicial. La fábrica de deudas y las vigencias de las acciones de
prueba usan la fecha de Uruguay para evitar resultados distintos entre las
00:00 y las 03:00 UTC.

Medición orientativa local de solo lectura sobre 1000 deudas: resumen completo
en aproximadamente 0,20 segundos. No es una garantía de rendimiento institucional.

Resultado de verificación: **247 pruebas backend, 1782 aserciones y 17 pruebas
frontend aprobadas**. Compilación de TypeScript/Vite correcta. Lint sin errores,
con cinco advertencias preexistentes; Pint aplicado a los archivos PHP revisados.
Esta iteración no requiere una nueva migración; utiliza los datos y el esquema
de las dos iteraciones anteriores.
