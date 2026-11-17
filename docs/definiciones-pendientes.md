# Registro de definiciones pendientes y supuestos

**Sistema de Gestión de Morosidad — Intendencia de San José**  
**Fecha de creación:** 02/10/2026 · **Estado:** registro inicial para desarrollo por incrementos.

## 1. Propósito y autoridad

Este es el registro central de las zonas grises del proyecto: preguntas funcionales,
verificaciones técnicas, supuestos de diseño y diferencias entre documentos.
Permite desarrollar por incrementos sin presentar interpretaciones como acuerdos del cliente.

La [política vigente](fuentes/politica-gestion-morosidad-2026-09-10.md) sigue siendo
la fuente funcional autoritativa. Las decisiones de stack de
[arquitectura](modelado/arquitectura.md) ya están adoptadas por el equipo.
Este registro no reabre esas decisiones: documenta su aplicación y las verificaciones faltantes.

**Todos los criterios nuevos de las tablas son propuestas, no supuestos adoptados ni
requisitos confirmados.** Aprobar la creación de este registro no equivale a aprobar
cada propuesta. La columna «Estado» indica si existe una decisión; la de «Responsable /
verificación» identifica a quién se necesita consultar, no una asignación aceptada por esa persona.

Los datos ausentes de una API no pueden suplirse con un supuesto: se debe obtener
el dato, acordar un alcance menor o mantener limitada la funcionalidad afectada.
Los ejemplos de verificación deben ser anonimizados.

## 2. Uso durante el desarrollo

### Estados

| Estado | Significado |
| --- | --- |
| Pendiente | Falta respuesta o adopción explícita de un criterio provisional. |
| Supuesto adoptado | El equipo eligió un comportamiento provisional, con fecha, responsable y alcance. La pregunta sigue abierta. |
| En verificación | Se está contrastando mediante reunión, muestra de datos o prueba identificada. |
| Resuelto | Hay decisión y evidencia suficiente para cerrar la pregunta. |
| Diferido | Se excluye de un incremento identificado, con motivo y condición de revisión. No significa resuelto. |

Tipos: **N** = negocio; **T** = técnico; **D** = coherencia documental. Un punto puede combinar tipos.

### Momento de resolución

| Momento | Cómo afecta al desarrollo |
| --- | --- |
| Base | Antes de fijar el esquema o contrato de la parte afectada: resolver o adoptar un supuesto explícito con su impacto. No bloquea módulos independientes. |
| Módulo | Antes de implementar el comportamiento afectado: resolver o adoptar un criterio reversible. |
| Automatización | Puede avanzarse en consulta, registro o simulación; cerrar la regla antes de habilitar la automatización afectada. |
| Producción | Concretar y verificar antes de usar la capacidad con usuarios o datos reales. |
| Diferible | Puede quedar fuera del incremento; registrar expresamente esa exclusión y cuándo se retomará. |

### Procedimiento por incremento

1. Elegir funcionalidades y asociar sus tareas a los IDs de este registro.
2. Revisar los puntos «Base» que afecten al incremento. Registrar cuáles se resuelven,
   cuáles se adoptan provisionalmente y qué capacidad queda limitada.
3. Implementar contra ese alcance. En tareas, PR y reglas no evidentes, referenciar el ID;
   no repetir toda la explicación en el código.
4. Llevar a la [agenda de reuniones](reuniones/preguntas-proxima-reunion.md) los puntos
   que necesitan intervención del cliente o de un responsable institucional.
5. Registrar evidencia, actualizar estado y revisar modelo, casos de uso, implementación
   y pruebas afectados. Un cambio de respuesta exige evaluar datos ya persistidos y migraciones.

No hace falta resolver toda la tabla para empezar. El momento indicado aplica solo
a la capacidad afectada. «Diferible» no es una decisión de exclusión del MVP.

## 3. Fuentes de referencia

Las abreviaturas de las tablas apuntan a documentos del repositorio. La información
confirmada de cada fila se limita a lo indicado; un diseño existente no equivale a validación.

| Clave | Documento y autoridad |
| --- | --- |
| POL | [Política del 10/09](fuentes/politica-gestion-morosidad-2026-09-10.md), confirmada; transcripción del DOCX original. |
| MIN | [Minuta del 04/09](reuniones/2026-09-04.md), acuerdos compatibles con POL. |
| REL | [Relevamiento consolidado](fuentes/relevamiento-inicial.md), requisitos, hipótesis y pendientes. |
| PRE | [Relevamiento preliminar](fuentes/relevamiento-requerimientos.md), antecedente, sujeto a fuentes posteriores. |
| API | [Referencia institucional](modelado/api-institucional.md), contrato y limitaciones documentadas; datos autenticados pendientes de validación. |
| OAS | [OpenAPI local 1.1.0](modelado/openapi-utec-geopagos.json), contrato técnico recibido. |
| MOD | [Modelo de dominio](modelado/modelo-dominio.md) y [UML editable](modelado/uml.drawio.xml), diseño con supuestos. |
| CU | [Casos de uso](modelado/casos-de-uso.md) y [secuencias](modelado/dss.drawio.xml), comportamientos por contrastar. |
| ARQ | [Arquitectura](modelado/arquitectura.md), decisiones técnicas del equipo y supuestos institucionales. |
| SEG | [SSDLC](seguridad/plan-ssdlc.md), [amenazas](seguridad/modelo-amenazas.md) y [riesgos](seguridad/matriz-riesgos.md), controles previstos, no implementados. |
| INF | [Informe generado](informe.tex) y [PDF](informe.pdf), borrador derivado, no fuente de nuevos requisitos. |

## 4. Cartera, identidad y modelo de deuda

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| DOM-01 · N/T | MIN distingue contribuyente y padrón; MOD agrupa facturas en Deuda; API entrega un acumulado por CM. | ¿Qué representa una deuda y cuál es la unidad de gestión: factura, tributo, padrón o contribuyente? ¿Puede una gestión abarcar varias obligaciones? | Presentar una alternativa de cartera agregada por origen y CM; no crear facturas ficticias ni cerrar aún el esquema definitivo de Deuda. | Esquema, cartera, historial, pagos, mensajes y migraciones. | Base | Cliente + equipo: recorrer un caso con varios padrones, tributos y vencimientos. | Pendiente |
| DOM-02 · N/T | MIN afirma un código único de contribuyente; API no lo expone y DOCUMENTO puede faltar. | Código, formato, alcance de unicidad, tipo de persona y reglas de duplicación/fusión. ¿DOCUMENTO identifica de forma suficiente? | Solicitar identificador estable; evitar fusionar personas por nombre o documento incompleto. Mantener trazabilidad del registro de origen. | Identidad, contactos, acumulados por persona y permisos. | Base | Responsable API + cliente: diccionario y ejemplos con documentos ausentes/repetidos. | Pendiente |
| DOM-03 · T/N | API distingue CM de NUMERO_PADRON y expone dos orígenes. | Unicidad de CM por respuesta, estabilidad, coincidencias entre GeoPagos/GeoPat y deduplicación de padrones compartidos. | Usar origen + CM como clave de integración candidata, sin afirmar unicidad por fila ni equivalencia entre orígenes; observar duplicados. | Claves, idempotencia y doble conteo. | Base | Responsable API + equipo: garantías del contrato y muestras de ambos orígenes. | Pendiente |
| DOM-04 · N | REL deja cardinalidades abiertas; MOD fija un contribuyente por padrón. | ¿Hay cotitulares, varios padrones por persona o cambios de titular? ¿A quién corresponde la deuda histórica? | Conservar las asociaciones recibidas con fecha de consulta; no transferir historial de gestiones a un titular nuevo sin regla. | Relaciones, contactos y destinatarios. | Base | Cliente: casos de copropiedad y cambio de titularidad. | Pendiente |
| DOM-05 · N | MOD enumera estados de factura; REL deja tratamientos especiales abiertos. | Estados y transiciones de deuda/factura: parciales, anulaciones, exoneraciones, reclamos, suspensión y refinanciación. | Separar estado informado y situación operativa local; no interpretar ausencia o saldo nulo como pago. | Bandeja gestionable, filtros, automatización y conciliación. | Base | Cliente + responsable API: catálogo y casos de transición. | Pendiente |
| DOM-06 · N/T | POL define clases por PADTIPO + tributo; API entrega varios tributos y un solo importe por CM. | Tratamiento de múltiples clases en un padrón, códigos desconocidos/nulos y universo FAC. ¿Existe catálogo y detalle por tributo? | Mostrar códigos recibidos; no repartir proporcionalmente el importe ni atribuir toda la deuda a un único tributo. Observar clasificación ambigua. | Clasificación, filtros, grandes deudores y acciones. | Base | Cliente + responsable API: ejemplo FAC mixto, catálogo y cobertura de consulta. | Pendiente |
| DOM-07 · N/T | API admite ajustes negativos y nulos; convenios y cobros compartidos pueden duplicar importes. | Moneda, composición del saldo y regla para totales sin duplicación; relación de fuentes SUCIVE/Intendencia con GeoPagos/GeoPat. | Mostrar importe y origen tal como se informan, normalizados a decimal; no presentar la suma bruta como total consolidado validado. | Totales, ranking, filtros por fuente e indicadores. | Base | Cliente + responsable API: conciliación de una cartera de ejemplo. | Pendiente |

## 5. API y sincronización

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| INT-01 · T | API/OAS documentan seis GET con HTTP Basic; hay pruebas históricas sin datos autenticados. | Credenciales de prueba, ambientes, respuestas reales, versiones del contrato y entrega/rotación de secretos. | Construir adaptadores con muestras ficticias del contrato; no considerar verificada la integración autenticada. | Integración y pruebas de aceptación. | Módulo | Responsable API + equipo: credenciales por canal acordado y prueba autorizada de los seis endpoints. | Pendiente |
| INT-02 · T | API registra diferencias de tipos, fechas, meta.parameters y errores entre manuales y OAS. | Formatos reales, campos ausentes frente a nulos, longitudes, codificación, zona horaria y significado de vacíos por campo. | Normalizar identificadores como texto e importes como decimal, tolerar las variantes documentadas; distinguir dato ausente de cero. | Validación, almacenamiento y cálculo temporal. | Base | Equipo + responsable API: matriz de muestras válidas/invalidas y diccionario. | Pendiente |
| INT-03 · T/N | API devuelve resultados completos; solo cobros admite intervalo de fechas. ARQ prevé jobs periódicos. | Volumen, frecuencia, límites de uso, horarios, disponibilidad y duración real por endpoint; frescura tolerable de la cartera. | Frecuencia configurable aún sin valor acordado; mostrar última sincronización exitosa y medir antes de fijar timeouts/concurrencia. | Operación, dimensionamiento y oportunidad de las gestiones. | Producción | Infraestructura + responsable API + cliente: medición y acuerdo de servicio. | Pendiente |
| INT-04 · T | API pendientes es una foto actual, sin fecha de corte o versión; SEG propone idempotencia. | Aplicación por lote o por registro, consistencia entre endpoints, solapamientos, errores parciales y orden de sincronizaciones. | Preparar/validar cada lote antes de aplicarlo; registrar ejecución y errores, evitar que una respuesta fallida vacíe la cartera. | Integridad, recuperación y transacciones. | Base | Equipo: diseño y pruebas de repetición, fallo parcial y trabajos concurrentes. | Pendiente |
| INT-05 · N/T | API consulta padrones activos y deudas que cumplen condiciones; no expone bajas o cambios incrementales. | ¿Qué significa que un registro deje de aparecer: pago, baja, cambio de titular, exclusión o fallo? ¿Cómo se confirma? | Registrar que no fue observado en un lote completo; no eliminar historial ni inferir causa financiera. | Cierre de casos, reconciliación y notificaciones. | Automatización | Responsable API + cliente: casos de desaparición y reaparición. | Pendiente |
| INT-06 · N/T | MIN permite editar contactos; la API es de solo lectura. CU supone conservar valor anterior ante conflicto. | Campos editables locales, fuente autoritativa por campo, resolución de conflictos y conservación de versiones. | Separar valores de origen de correcciones locales y registrar discrepancias; no sobrescribir una corrección silenciosamente. | Formularios, sincronización y procedencia. | Base | Cliente + equipo: ejemplo de corrección local seguida de actualización remota. | Pendiente |
| INT-07 · T/N | REL exige trazabilidad; API no permite reconstruir cartera histórica. | Qué conservar: snapshots, cambios, respuestas completas, hashes o combinaciones; período, acceso y almacenamiento. | Diseñar referencia a ejecución/origen/fecha para los cambios; acordar detalle y retención con SEG-02 antes de guardar cuerpos completos. | Históricos, volumen y evidencia. | Base | Equipo + responsable funcional: reconstrucción de un cambio con muestra anonimizada. | Pendiente |
| INT-08 · N/T | MIN permite solicitar endpoints; faltan facturas, convenios, identificadores y catálogo. | Datos adicionales comprometidos, responsable, proceso y plazo; motivo de exclusión de CM 80 en cobros GeoPat y otras exclusiones. | Elaborar pedidos con campo/función requerida y documentar limitaciones hasta recibir respuesta. | Alcance viable y dependencias externas. | Base | Responsable API + cliente: respuesta escrita y contrato de las ampliaciones. | Pendiente |
| INT-09 · T | API documenta 401/422/500/503 y un hallazgo histórico de errores detallados del servicio. | Política de reintentos, alertas, escalamiento y estado actual del hallazgo; errores que pueden mostrarse/conservarse. | Errores sanitizados y reintentos limitados según tipo; comunicar/verificar el hallazgo por canal institucional, sin asumirlo corregido. | Diagnóstico, disponibilidad y logs. | Producción | Equipo + responsable API: pruebas autorizadas y constancia de comunicación. | Pendiente |

## 6. Mora y priorización

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| MOR-01 · N | POL menciona cuatro segmentos y desarrolla tres. | ¿Es un error del original o existe un cuarto segmento? | Mantener solo los tres desarrollados, como indica POL; no inventar el cuarto. | Catálogo y cobertura de la política. | Módulo | Cliente: aclaración de la política. | Pendiente |
| MOR-02 · N | POL indica 0–90 días, 90 días–1 año y más de un año. | Inclusión del día 90 y del aniversario; año calendario o cantidad de días; significado de día 0 para deuda ya vencida. | Presentar ejemplos de frontera para aprobación; no fijar rangos operativos superpuestos ni convertir un año a 365 días sin acuerdo. | Cálculo y acciones por segmento. | Automatización | Cliente + equipo: tabla de resultados para fechas límite, incluido año bisiesto. | Pendiente |
| MOR-03 · N/T | REL deja fecha base y unidad abiertas; API informa primer y último vencimiento del acumulado. | ¿Mora por factura, deuda, padrón, tributo o persona? ¿Qué fecha manda y cuándo se recalcula por paso del tiempo? | Evaluar DEUDA_DESDE solo como candidato para mora del acumulado; no presentarlo como mora de cada obligación. | Modelo, tareas periódicas y clasificación. | Base | Cliente + equipo: caso con varias antigüedades y pago del vencimiento más antiguo. | Pendiente |
| MOR-04 · N/T | POL exige rangos comunes iniciales y admite ajustes; MOD/CU los configuran por tributo. | Alcance de ajustes posteriores, quién cambia, vigencia/versionado y validación de huecos, solapamientos y rango abierto. | Proponer configuración común versionada para el inicio; cualquier diferenciación posterior requiere decisión registrada. | Configuración e historial de mora. | Base | Cliente + equipo: escenario de cambio y reglas de validación. | Pendiente |
| MOR-05 · N | POL define líneas de acción por segmento; REL no define recomendación, tarea o flujo obligatorio. | Orden, obligatoriedad, acciones simultáneas y tratamiento de gestiones abiertas ante cambios de mora/configuración. | Proponer recomendaciones visibles; no generar tareas obligatorias o cerrar gestiones existentes por inferencia. | Bandejas, workflow y notificaciones internas. | Módulo | Cliente: recorrido operativo de cambio de segmento. | Pendiente |
| MOR-06 · N | POL prioriza grandes deudores recurrentes; CU presupone importe y períodos impagos. | Umbrales, recurrencia, unidad de acumulación, orden respecto de antigüedad y datos necesarios. | Mantener filtros de importe donde el dato sea confiable; no etiquetar automáticamente «gran deudor recurrente». | Ranking y análisis. | Módulo | Cliente: ejemplos positivos/negativos y criterio de orden. | Pendiente |
| MOR-07 · N | REL confirma filtros por tributo, fuente, mora, estado, contacto e importe. | Combinaciones, orden predeterminado, búsqueda, alcance de filtros sobre agregados y campos de detalle. | Validar listado y detalle con prototipo y datos ficticios que incluyan múltiples tributos. | Consultas, índices y experiencia operativa. | Módulo | Usuarios + equipo: revisión de una pantalla de cartera. | Pendiente |
| MOR-08 · N | POL prevé evaluar voluntad/capacidad tras primeras gestiones; ARQ excluye machine learning. | Datos autorizados, finalidad, criterios, acceso y alcance temporal de ese análisis. | Diferir perfilado hasta definirlo; no inferir capacidad o voluntad desde datos insuficientes. | Futuro análisis y SEG-PER-01. | Diferible | Cliente: definición de indicadores y fuentes permitidas. | Pendiente |

## 7. Pagos y convenios

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| PAG-01 · N/T | MIN confirma que una factura posterior pagada implica anteriores pagadas; API devuelve último cobro por CM, sin factura. | Identidad y alcance de la secuencia, orden y relación cobro–factura. ¿La consulta actual puede respaldar esa regla? | Conservar/mostrar cobro informado sin inferir cancelaciones individuales; solicitar detalle o regla aplicable al acumulado. | Conciliación y estados financieros. | Automatización | Cliente + responsable API: secuencia completa con respaldo de un cobro. | Pendiente |
| PAG-02 · N | REL deja abierto procesamiento automático, asistido o informativo; CU supone automático. | Modalidad inicial, permisos de confirmación/corrección y fuente autoritativa del saldo. | Proponer consulta informativa hasta definir conciliación; la declaración de pago en una gestión no modifica por sí sola el saldo. | Salida de cartera y auditoría. | Base | Cliente: caso desde registro de gestión hasta confirmación institucional. | Pendiente |
| PAG-03 · T/N | API entrega solo el último cobro por padrón e intervalo, con límite final excluyente. | Frecuencia, ventanas, cobros tardíos, múltiples cobros diarios, duplicados compartidos y correcciones retroactivas. | Registrar intervalos y deduplicar con identidad validada; no prometer historial completo mediante ventanas consecutivas. | Pérdida de movimientos e indicadores. | Automatización | Responsable API + equipo: dos cobros el mismo día, reconsulta y alta tardía. | Pendiente |
| PAG-04 · N/T | REL deja abiertos parciales, reversiones, anulaciones y conflictos con convenios. | Cómo se informan/aplican y qué evidencia permite corregir una actualización equivocada. | Conservar eventos y observaciones; no derivar reglas de saldo ni alterar convenios desde un cobro agregado. | Integridad, reversibilidad e historial. | Automatización | Cliente + responsable API: casos de parcial, reversión y convenio vigente. | Pendiente |
| CNV-01 · N/T | POL identifica CNV y anuncia consulta separada; API solo informa existencia de convenio activo. | Endpoint, identificador, cuotas, datos a mostrar y relaciones con deudas/facturas/padrones. | Mostrar «convenio activo informado» donde corresponda; no equipararlo a cumplimiento ni construir cuotas ficticias. | Módulo de convenios y navegación bidireccional. | Base | Responsable API + cliente: contrato y convenio completo. | Pendiente |
| CNV-02 · N | MIN confirma vínculo deuda–convenio; MOD propone relación con facturas. | Cardinalidades, varios convenios históricos/activos y convenios con varias deudas o contribuyentes. | Evaluar relaciones históricas con vigencia; dejar restricciones definitivas sujetas a ejemplos. | Esquema y cálculo de totales. | Base | Cliente: convenio múltiple, reemplazo y refinanciación. | Pendiente |
| CNV-03 · N | MIN establece deuda al día mientras el convenio cumple. | Estados, condiciones de incumplimiento, tolerancias, parciales y recuperación del cumplimiento; quién lo determina. | Aplicar estado institucional explícito cuando exista; CONVENIO=SI no suspende automáticamente la gestión. | Exclusión de cartera y recordatorios. | Automatización | Cliente + responsable API: ciclo completo de cuotas/cumplimiento. | Pendiente |
| CNV-04 · N/T | MIN pide volver al estado anterior ante incumplimiento; CU agrega recálculo. | Qué se restaura y qué se recalcula si cambiaron saldo, antigüedad, pagos o estado jurídico. | Guardar contexto previo, pero no restaurar ciegamente saldos/estados antiguos; diseñar conciliación con datos actuales. | Historia, reapertura y automatización. | Automatización | Cliente + equipo: incumplimiento después de pagos y cambio de antigüedad. | Pendiente |

## 8. Contactos

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| CON-01 · N | MIN confirma selección de principal; REL deja global/por canal abierto; CU fija uno global. | Principal único o por canal, selección automática y qué ocurre al dar de baja el único/principal. | Presentar opción de principal por tipo de contacto; permitir estado sin principal utilizable. No adoptar la unicidad global del CU como confirmada. | Restricciones, formulario y destinatarios. | Base | Cliente: persona con teléfono y correo principales y baja del único teléfono. | Pendiente |
| CON-02 · N/T | MIN permite contactos de terceros; API no acredita que quien figura haya pagado. | Identidad del titular, relación con contribuyente/deuda y usos autorizados de ese contacto. | Registrar titularidad como declarada/desconocida, con origen; no presumir propiedad ni habilitación para recibir detalle de deuda. | Datos personales y envíos. | Base | Cliente: contacto de pagador, familiar y tercero sin vínculo conocido. | Pendiente |
| CON-03 · N/T | API trae Personas y GeoPagos; MIN menciona otras aplicaciones y exige procedencia. | Aplicaciones/mecanismos, principal fuente, mismo valor en varios orígenes y conservación de fechas/versiones. | Conservar evidencias de procedencia múltiple; no sustituir una fuente por otra al detectar el mismo valor, como sugiere CU. | Modelo de contactos e integración. | Base | Cliente + responsables de fuentes: ejemplo de valor compartido/cambiado. | Pendiente |
| CON-04 · N | MIN exige edición y baja lógica; REL deja estados y reactivación abiertos. | Motivo/usuario/fecha de baja, invalidez, desactualización, reactivación y criterio «sin contacto suficiente». | Proponer estados explícitos y excluir bajas de nuevas gestiones; definir utilidad por canal, no solo presencia de texto. | Filtros y selección de destinatario. | Módulo | Cliente: casos sin contacto, inválido, baja y reactivación. | Pendiente |
| CON-05 · T/N | API permite vacíos; REL contempla varios teléfonos/correos. | Formatos admitidos, normalización, valores múltiples en un campo, deduplicación y verificación de titularidad/validez. | Conservar valor recibido y normalizado; formato válido no equivale a contacto verificado ni a WhatsApp disponible. | Importación, edición y automatización. | Módulo | Equipo + cliente: muestras y reglas de validación. | Pendiente |

## 9. Gestiones y canales

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GES-01 · N | MIN confirma CRUD de tipos; REL deja diferencia acción/canal abierta; MOD los separa. | Catálogo, acciones sin canal/contacto, permisos de configuración, nombres únicos y baja de tipos utilizados. | Separar tipo de gestión y canal opcional; proponer baja lógica conservando referencias históricas. | Catálogos, restricciones y acciones jurídicas. | Base | Cliente + equipo: catálogo con llamada, intimación y derivación sin envío. | Pendiente |
| GES-02 · N | REL confirma responsable, fecha, resultado descriptivo y repeticiones. | Asignación o bandeja común, estados, cierre, éxito/fallo, correcciones, reapertura y trabajo simultáneo. | Proponer registro independiente por ejecución; conservar correcciones con autor/fecha y distinguir resultado operativo de revisión. | Workflow, concurrencia y bitácora. | Base | Usuarios + equipo: gestión fallida, observada, corregida y repetida. | Pendiente |
| GES-03 · N/T | POL confirma WhatsApp automático temprano; los demás medios dependen del alcance. | Qué se ejecuta y qué se registra externamente; individual/masivo, límites, espera, selección/agrupación de deudas y contacto. | Registrar gestiones manuales; diseñar envíos con deduplicación y revalidación del caso antes de enviar, pendientes de reglas. | Costos, duplicados y destinatarios. | Automatización | Cliente: contribuyente con varios padrones y deudas en distintos segmentos. | Pendiente |
| GES-04 · N/T | REL exige historial; CU prevé contenido, adjuntos y estados que MOD no representa completamente. | Evidencias por canal/acción, plantillas versionadas, respuestas, intentos, entrega y edición del contacto después de enviar. | Proponer evidencia del destinatario/contenido utilizados y cada intento; resolver almacenamiento con SEG-03. | Modelo, trazabilidad y consulta histórica. | Base | Cliente + equipo: reconstrucción de un envío y una intimación. | Pendiente |
| NOT-01 · N/T | POL exige recordatorios automáticos por WhatsApp; proveedor y operación pendientes. | Proveedor, cuenta, ambiente, costos, plantillas, consentimiento/bajas, frecuencia, horarios, respuestas, errores y reintentos. | Adaptador desacoplado y simulación de envío; habilitar envío real después de acordar reglas y validar contrato. | Entrega del canal automático. | Automatización | Cliente + proveedor + equipo: contrato, prueba y aprobación de mensajes/reglas. | Pendiente |
| NOT-02 · T | ARQ supone acceso interno; CU espera entrega y respuestas del proveedor. | ¿Estados/respuestas llegan por callbacks o consulta? ¿Cómo accede el proveedor a una instalación interna y cómo se autentican los eventos? | Definir modalidad con proveedor e infraestructura; no asumir que basta con conexión saliente del worker. | Red, rutas, autenticidad y reconciliación de mensajes. | Producción | Proveedor + infraestructura: prueba extremo a extremo del mecanismo elegido. | Pendiente |
| NOT-03 · N/T | REL confirma gateway SMS existente; integración en MVP abierta. | Documentación, pruebas, autenticación, volumen, costos, plantillas, entrega/respuestas y alcance de correo/carta/llamada. | Registrar canales externos manualmente hasta adoptar cada integración; SMS no se considera incluido por existir gateway. | Alcance y adaptadores. | Módulo | Cliente + responsables de canales: contrato y decisión por incremento. | Pendiente |

## 10. Usuarios, aprobaciones y actuaciones

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| USR-01 · N | Implementados los cuatro roles, asignación múltiple y unión de permisos. Configuración permite al Administrador editar la matriz de los otros tres roles; las capacidades administrativas están protegidas. | Validación institucional de la matriz por recurso/acción/campo y alcance por oficina, zona, tributo o cartera. | Mantener la matriz administrada y el acceso por permiso; Administrador no puede modificar auditoría. Ver [arquitectura](modelado/arquitectura.md). | Backend, interfaz, exportaciones y canales privados. | Base | Cliente + equipo: matriz con ejemplos permitidos/denegados. | Parcial: administración implementada; alcance institucional pendiente |
| USR-02 · N | REL describe revisión posterior como hipótesis; CU también asigna autorización judicial al aprobador. | Necesidad del rol, antes/después, acciones revisables, estados, autoaprobación, observaciones y correcciones/tareas. | Mantener revisión como capacidad propuesta; no imponer aprobación a todas las gestiones ni otorgar facultades jurídicas por nombre de rol. | Flujo de gestiones, tareas y permisos. | Base | Cliente: recorrido de gestión ordinaria y actuación sensible. | Pendiente |
| USR-03 · T/N | Implementados usuarios locales, Sanctum SPA con cookie/CSRF, altas con contraseña temporal, cambio obligatorio, restablecimiento y desactivación/reactivación con revocación de sesiones. | LDAP/AD u otro, política institucional de credenciales/expiración, MFA y revocación activa de suscripciones WebSocket. | Mantener el ciclo local documentado en [arquitectura](modelado/arquitectura.md): contraseñas nuevas de 12 a 128 caracteres, control por versión de sesión y actualización periódica del perfil. | Sesiones, cuentas y tiempo real. | Base | Equipo + identidad institucional: decisión técnica y política de usuarios. | Parcial: ciclo local implementado; integración y política institucional pendientes |
| LEG-01 · N | POL incluye intimaciones y alertas administrativas/judiciales. | Condiciones, autorizaciones, evidencia y significado de alertas: comunicación al contribuyente o escalación interna. | Proponer registro de actuación externa con evidencia; no asumir generación o validez formal de documentos. | Mensajes, roles y adjuntos. | Módulo | Cliente/área jurídica: procedimiento y ejemplo completo. | Pendiente |
| LEG-02 · N/T | POL incluye Clearing; no hay contrato de integración definido. | Modalidad, fundamento, umbral, aviso previo, autorización, datos, evidencia, rectificación y actualización al regularizar deuda. | Diseñar registro externo y correcciones vinculadas; no asumir envío integrado. | Reportes, estados y derechos de acceso. | Módulo | Cliente/área jurídica: procedimiento y alcance en MVP. | Pendiente |
| LEG-03 · N | POL incluye derivación judicial, embargos y cautelares; CU asigna derivación al aprobador. | Registro de derivación o gestión de expedientes, autoridades, requisitos previos, documentos y retorno de resultados. | Proponer historial de actuaciones externas; asignar autorizaciones solo mediante matriz validada. | Alcance jurídico, estados y permisos. | Módulo | Área jurídica + cliente: flujo y documentos de una actuación. | Pendiente |
| LEG-04 · N | POL incluye depuración por prescripción; CU presupone restricciones y estado prescripto. | Norma, fechas, interrupciones, exclusiones, autoridad, visibilidad operativa y proceso de corrección. | Conservar deuda e historial; no calcular ni aplicar prescripción automáticamente sin regla validada. | Cartera gestionable, estados y auditoría. | Módulo | Área jurídica: casos de prescripción y suspensión/interrupción. | Pendiente |
| MED-01 · N/T | POL exige promover pago en línea y débito; REL no confirma procesamiento de pagos. | Información, enlaces o integración; adhesión a débito, correspondencia con contribuyente y evidencia requerida. | Proponer información/enlace institucional validado, sin procesar pagos o adhesiones hasta acordarlo. | Plantillas, navegación e integraciones. | Módulo | Cliente + responsable de pagos: destinos y flujo institucional. | Pendiente |

## 11. Indicadores, alcance y aceptación

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| ALC-01 · N | REL enumera alcance tentativo y POL líneas confirmadas, sin cerrar primer incremento. | Qué funciones entran en MVP, cuáles quedan manuales y cuáles después: cartera, pagos, convenios, revisión, WhatsApp, SMS y actuaciones. | Acordar incrementos con funciones verificables y limitaciones explícitas de datos. No equiparar política completa a implementación completa del primer incremento. | Plan de entregas y compromisos. | Base | Cliente + equipo: lista aceptada por incremento. | Pendiente |
| ALC-02 · N | POL busca reducción de mora/recaudación/regularización; CU calcula efectividad por respuestas. | Indicadores mínimos, denominadores, atribución de recuperación a una gestión, ventana temporal y datos confiables. | Distinguir entrega, respuesta y recuperación; no llamar recaudación total a la suma de últimos cobros ni efectividad a una métrica sin definición. | Dashboard y análisis de canales. | Módulo | Analistas + cliente: cálculo manual de ejemplo y resultado esperado. | Pendiente |
| ALC-03 · N | MIN difiere reportes Excel; CU incluye exportación sin marcar etapa. | Reportes/formatos, columnas, filtros, agrupaciones, límites, destinatarios y permisos de exportación futuros. | Mantener exportación Excel fuera de la etapa actual conforme MIN; retomar alcance analítico del MVP por ALC-02. | Reportes y auditoría de exportaciones. | Diferible | Cliente: ejemplos de reportes cuando se retome la capacidad. | Pendiente |
| ALC-04 · N/T | REL requiere web responsive; no hay aceptación de prototipos registrada. | Fechas, hitos, usuarios/concurrencia, navegadores/dispositivos, requisitos de accesibilidad/usabilidad y aceptación por funcionalidad. | Probar flujos representativos con usuarios; fijar criterios medibles para cada incremento, sin heredar cifras de INF. | Plan, interfaz y pruebas de aceptación. | Base | Cliente + equipo: calendario y acta de aceptación/prototipo. | Pendiente |
| ALC-05 · N/T | ARQ prevé una instancia por servicio; INF declara 2 s, 5 min, 99,9 % y cero interrupciones sin respaldo. | Objetivos de respuesta, volumen, disponibilidad, pérdida tolerable de datos y tiempo de recuperación. | Medir con volumen acordado y proponer objetivos; tratar cifras de INF como no adoptadas. | Dimensionamiento y diseño operativo. | Producción | Cliente + infraestructura + equipo: objetivos y pruebas. | Pendiente |

## 12. Seguridad, evidencia e infraestructura

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| SEG-01 · N/T | REL exige auditoría; SEG define requisitos propuestos, riesgos y amenazas. | Eventos/campos auditados, lecturas/exportaciones sensibles, actores automáticos, acceso y protección contra alteración. | Proponer auditoría append-only con actor humano/sistema, fecha, origen, correlación y cambios relevantes; validar cobertura y acceso. | Modelo de auditoría y operaciones. | Base | Responsable funcional + equipo: reconstrucción de gestión y job, matriz de consulta. | Pendiente |
| SEG-02 · N/T | SEG deja retención, clasificación y cifrado en reposo pendientes. | Política por datos, snapshots, logs, adjuntos y auditoría; archivo/eliminación, acceso, cifrado y respaldo. | Minimizar datos/logs y separar retención por categoría; no adoptar conservación indefinida ni guardar respuestas crudas sin criterio. | Persistencia, costos e historial. | Producción | Responsable institucional + infraestructura: política y configuración verificable. | Pendiente |
| SEG-03 · T/N | CU exige adjuntos/evidencias; ARQ no incluye almacenamiento de objetos; MOD no define adjuntos. | Dónde se guardan, tamaño/tipo permitido, versionado, acceso, integridad, respaldo y vida útil. | Evaluar almacenamiento privado persistente con metadatos y control de acceso; concretar sin asumir nueva tecnología. | Arquitectura, esquema y despliegue. | Base | Equipo + infraestructura + cliente: diseño y prueba de recuperación de evidencia. | Pendiente |
| SEG-04 · T | SEG propone herramientas y actividades SSDLC; no hay controles implementados. | CI/CD, herramientas SAST/SCA/DAST/secretos/SBOM, responsables, evidencias, excepciones y ambientes autorizados. | Adoptar herramientas compatibles con el stack al iniciar implementación; mantener estado propuesto hasta verificar controles. | Flujo de desarrollo y entrega. | Módulo | Equipo: pipeline, responsabilidades y evidencia por release. | Pendiente |
| OPS-01 · T | ARQ decide Docker Compose on-premise, sujeto a confirmación institucional. | Soporte Docker, SO, CPU/RAM/disco, políticas de contenedores, permisos y ambientes de desarrollo/prueba/producción. | Preparar despliegue reproducible local; no dar por disponible el servidor institucional o staging. | Instalación y capacidad. | Producción | Infraestructura: inventario y prueba de despliegue. | Pendiente |
| OPS-02 · T | ARQ supone red interna, Nginx único ingreso y HTTPS/WSS. | Acceso externo, DNS, certificados/renovación, firewall, salidas a proveedores, proxies y rutas de callbacks NOT-02. | Mantener acceso interno como supuesto documentado; confirmar topología antes de publicar. | Red y conectividad. | Producción | Infraestructura + equipo: diagrama validado y pruebas de acceso. | Pendiente |
| OPS-03 · T | ARQ decide tecnologías, pero no versiones; un worker y Reverb iniciales. | Versiones soportadas, sesiones, concurrencia, prioridad de colas, timeouts, heartbeat, reintentos y recursos de jobs largos. | Fijar versiones y medir trabajos; evitar que sincronizaciones impidan envíos o avisos sin observarlo. | Dependencias, rendimiento y operación. | Módulo | Equipo: decisiones técnicas y pruebas de carga/fallos. | Pendiente |
| OPS-04 · T/N | ARQ decide canales privados y recuperación REST; flujos de avisos no están cerrados. | Catálogo de eventos/canales, alcance por recurso, avisos persistentes/leídos, revocación activa y eventos duplicados/desactualizados. | Eventos mínimos tras commit y recuperación por REST conforme ARQ; definir nombres/alcance con USR-01 y GES-02. | Tiempo real y privacidad. | Módulo | Equipo + cliente: escenarios por rol, reconexión y revocación. | Pendiente |
| OPS-05 · T/N | ARQ prevé volumen PostgreSQL y respaldos; SEG requiere restauración probada. | Secretos/rotación, respaldo y cifrado, RPO/RTO, monitoreo/alertas, incidentes, actualizaciones, rollback y mantenimiento posterior. | Elaborar procedimiento operativo con responsables institucionales; incluir base y evidencias adjuntas en restauración. | Continuidad y transferencia del sistema. | Producción | Infraestructura + cliente + equipo: responsables y ensayo de restauración/entrega. | Pendiente |

## 13. Coherencia documental

Estos puntos corresponden al equipo. No se presentan al cliente como nuevas preguntas
cuando la fuente vigente ya contiene la respuesta.

| ID / tipo | Qué sabemos y fuente | Qué falta verificar | Criterio provisional propuesto | Impacto | Momento | Responsable / verificación | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| DOC-01 · D | INF contradice ARQ e introduce ML, otro stack, Kubernetes, RNF numéricos y exclusiones sin respaldo. README indica generación, no edición manual. | Proceso de regeneración, fuentes utilizadas y correspondencia final con requisitos/decisiones vigentes. | Mantener informe como borrador no autoritativo; regenerar mediante su herramienta y revisar afirmaciones antes de entregar. | Entregable académico y comunicación del alcance. | Módulo | Equipo: revisión trazable del informe regenerado contra fuentes. | Pendiente |
| DOC-02 · D/N | MOD y CU presentan decisiones que REL declara abiertas; modelo y UML coinciden en contenido. | Alineación de esquema/flujos con respuestas de DOM, MOR, PAG, CNV, CON, GES y USR; faltan estructuras de evidencias/avisos. | Identificar supuestos mediante IDs antes de implementar; actualizar diagrama fuente y exportación juntos cuando se adopte un diseño. | Modelo, casos de uso y migraciones. | Base | Equipo: revisión por incremento con matriz de dependencias. | Pendiente |
| DOC-03 · D | ARQ afirma secuencia por caso; DSS representa diez flujos y CU contiene más. DSS presupone autenticación separada y facturas individuales. | Cobertura esperada, alternativas y correspondencia con HTTP Basic y granularidad real de API. | Aclarar cobertura parcial; actualizar diagramas según los casos seleccionados y el contrato, sin dibujar datos inexistentes. | Entregables y guía de implementación. | Módulo | Equipo: comparación CU–DSS y revisión del contrato. | Pendiente |
| DOC-04 · D | REL/PRE/MIN conservan preguntas técnicas anteriores a OAS; API contiene observaciones, no todas hechos comprobados. | Qué preguntas ya están contestadas documentalmente y cuáles requieren aún prueba; evitar afirmar que ventanas de cobros aseguran completitud. | Usar este registro como seguimiento actual y conservar minutas como antecedentes; distinguir contrato, observación y prueba real. | Reuniones y decisiones de integración. | Módulo | Equipo: contraste de referencias y actualización de textos vigentes. | Pendiente |
| DOC-05 · D/N | MIN no registra participantes; REL menciona «patente urbana y rural», POL usa CIU/CIR; informe cita fuentes externas no presentes. | Participantes/roles, terminología institucional y evidencia de validaciones atribuidas al cliente. | No derivar exclusiones del porcentaje del 95 % ni atribuir confirmaciones sin acta/fuente; completar glosario con el cliente. | Trazabilidad de requisitos. | Módulo | Equipo + cliente: corrección de nombres/términos y respaldo de acuerdos. | Pendiente |

## 14. Preparación del primer incremento

**Propuesta de trabajo, todavía sin alcance de incremento aprobado:**

1. Acordar ALC-01/ALC-04 y tratar DOM-01 a DOM-07: qué se muestra y gestiona con
   la granularidad actual, claves e identidad. Solicitar ampliaciones mediante INT-08.
2. Para integración, adoptar criterios de INT-02, INT-04, INT-06 e INT-07 y verificar INT-01.
3. Para contactos e historial, tratar CON-01 a CON-03, GES-01/GES-02/GES-04,
   USR-01 a USR-03 y SEG-01/SEG-03 según capacidades incluidas.
4. Para clasificación, tratar MOR-03/MOR-04 y cerrar límites MOR-02 antes de
   automatizar acciones. PAG y CNV requieren su propia definición antes de actualizar estados.

Mientras se resuelven esas bases se puede avanzar en estructura técnica, despliegue
local, componentes de interfaz y adaptadores con datos ficticios. Eso no valida
el modelo financiero ni compromete funciones con datos ausentes.

No se fija fecha de entrega, proveedor ni regla operativa por defecto en este registro.

## 15. Registro de adopciones y resoluciones

### Decisiones previas conservadas

Se conserva el registro que estaba en la lista de preguntas anterior. Estos IDs
históricos identifican decisiones, no pendientes nuevos ni resoluciones de los IDs
cortos de este documento.

| Fecha | ID histórico | Decisión | Fuente |
| --- | --- | --- | --- |
| 04/09/2026 | DEC-2026-09-04-01 | Se utilizará una API; no habrá Excel ni acceso directo a Replica. | MIN |
| 04/09/2026 | DEC-2026-09-04-02 | Los reportes Excel se difieren a una etapa posterior. | MIN |
| 04/09/2026 | DOM-2026-09-04-01 | El CM identifica al padrón asociado a un contribuyente con código único. | MIN |
| 04/09/2026 | RN-2026-09-04-01 | La deuda queda al día durante el cumplimiento del convenio y restaura su estado ante incumplimiento. | MIN |
| 04/09/2026 | RN-2026-09-04-02 | Una factura posterior pagada implica que las anteriores de la secuencia están pagadas. | MIN |
| 10/09/2026 | POL-2026-09-10-01 | La política de gestión de la morosidad es la fuente funcional autoritativa. | POL |
| 10/09/2026 | DOM-2026-09-10-01 | La clase de deudor se determina mediante PADTIPO y tributo. | POL |
| 10/09/2026 | RN-2026-09-10-01 | Los rangos iniciales comunes se basan solamente en antigüedad. | POL |
| 10/09/2026 | RN-2026-09-10-02 | Las líneas de acción se determinan por segmento de mora. | POL |

Las decisiones técnicas ARQ-01 a ARQ-05 se mantienen en la sección 8 de ARQ.

### Nuevas adopciones y resoluciones

Una adopción provisional **no** cierra la
pregunta: cambiar el estado a «Supuesto adoptado» y completar esta evidencia.
No borrar una decisión reemplazada: registrar otra fila que la sustituya.

| Fecha | ID de pendiente | Acción / estado resultante | Decisión y alcance del incremento | Responsable de la decisión | Evidencia | Impacto y documentos/tareas afectados | Revisar cuando / reemplaza |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 12/10/2026 | USR-01 | Supuesto adoptado (provisional) | Se crean los permisos `ver_sincronizacion` y `sincronizar`, asignados solamente a ADMINISTRADOR por mínimo acceso. La asignación previa de los otros cuatro roles se conserva sin cambios: solo se migró de identificadores numéricos a nombres, porque dependía del orden de inserción. No es una matriz validada y mantiene la discrepancia conocida (`exportar` solo en ADMINISTRADOR, aunque el CU «Exportar cartera» es del ANALISTA). | Equipo (técnica) | Seeder y pruebas automatizadas de 403 por permiso faltante. | Autorización de `/api/cartera*` y `/api/sincronizacion/*`; tareas GM-17 y GM-5. | Al validar la matriz recurso/acción/rol con el cliente: reemplaza esta fila. |
| 12/10/2026 | INT-09 | Supuesto adoptado (provisional) | Los errores de la API institucional se registran y se muestran únicamente como status y endpoint (por ejemplo `HTTP 401`). Nunca se loguea ni se devuelve el cuerpo de la respuesta, porque el servicio tiene depuración activa y sus 404/405 incluyen rutas del servidor. Reintento único solo ante 503; 500 se informa sin reintentar. | Equipo (técnica) | Prueba automatizada que verifica que el cuerpo de un 401 no llega a la base. | Cliente de integración y pantalla de sincronización. | Cuando se confirme por canal institucional el estado del hallazgo de depuración. |
| 12/10/2026 | INT-03 | Supuesto adoptado (provisional) | La prueba de conexión usa `facturas/canceladas` con ventana de un día, único endpoint con parámetros: el resto devuelve el volcado completo y la API no pagina. Tiempos de espera 10 s de conexión y 120 s totales, tomados del manual. No se fija frecuencia ni se automatiza ninguna ejecución periódica. | Equipo (técnica) | Manual de la API institucional; registro de intentos en la tabla `sincronizaciones`. | Esqueleto de sincronización; condiciona las tareas GM-14 y GM-15. | Al medir volumen y duración real por endpoint con credenciales. |
| 12/10/2026 | DOM-06 / DOM-07 | Supuesto adoptado (provisional) | La deuda sincronizada se modela con el grano que entrega la fuente: una fila por padron y fuente. `deudas.tributo_id` pasa a ser opcional y se agrega la clave natural `UNIQUE NULLS NOT DISTINCT (padron_id, fuente_id)`, que es lo que permite que la ingesta sea idempotente. Motivo: `facturas/pendientes` devuelve una fila por padron con `TRIBUTOS_DEUDA` como texto separado por comas y un unico `IMPORTE_DEUDA`, de modo que **la API no permite atribuir importe ni antiguedad a cada tributo**. La alternativa descartada era inventar un tributo agregado, que habria producido un dato falso. | Equipo (tecnica) | Migracion `2026_10_12_120000_clave_natural_de_deudas`; limite 2 de `api-institucional.md`. | Consecuencia funcional: la deuda sincronizada no aparece en el filtro por tributo de la pantalla de cartera. Habilita GM-14 y GM-15. | Al ampliar el contrato por INT-08 o al acordar otra regla de atribucion por tributo con el cliente. |
| 12/10/2026 | INT-01 | Verificado parcialmente | Primera corrida autenticada real contra el ambiente institucional: `php artisan institucional:probar` respondió 200 sobre `facturas/canceladas` con 294 registros en una ventana de un día. Queda demostrado que las credenciales funcionan y que el servicio devuelve datos reales. **No cierra INT-01**: siguen sin verificarse los otros cinco endpoints, las versiones del contrato y la entrega/rotación de secretos. | Equipo | Salida del comando del 12/10/2026 con el usuario provisto por la Intendencia; Swagger de pruebas disponible en el servicio. | Cierra el Sprint 1 y habilita GM-14 (los seis endpoints) y GM-15. | Al ejercitar los seis endpoints con datos reales: completar con esa evidencia. |

| 14/10/2026 | INT-01 / INT-03 / INT-09 / USR-01 | Ampliación técnica provisional de diagnóstico | Página manual de los seis endpoints, accesible solo con sesión activa, rol ADMINISTRADOR y permiso `sincronizar`. Catálogo cerrado, validación de fechas, máximo seis pruebas por minuto, resumen sin datos personales ni cuerpos de error. No importa cartera ni altera `sincronizaciones`. Por solicitud de Matías E., se incluye en el menú sin excluirla por entorno; debe retirarse antes de producción. | Matías E. (alcance de herramienta) + implementación técnica | Pruebas automatizadas con respuestas simuladas; no se realizaron nuevas consultas institucionales reales desde el agente. | GM-5; `/pruebas-api` y `/api/pruebas-api/*`. No cierra INT-01. | Al completar las pruebas manuales y antes de producción: retirar la herramienta temporal. |
| 20/10/2026 | INT-03 | Supuesto reemplazado | La API v2.0.0 pagina los seis endpoints (`page`, `per_page` hasta 1000, `include_total`, `meta.has_more`) y agrega filtros. Reemplaza el supuesto del 12/10/2026 de que la API no pagina. La prueba de conexión y la página de pruebas piden una sola fila y toman `meta.total`, y la lectura completa se hace de a 1000 registros con `ClienteInstitucional::paginas()`. Los tiempos de espera de 10 s y 120 s se mantienen por página. | Intendencia (cambio de contrato) + equipo (técnica) | Correo de la Intendencia del 20/10/2026; `openapi.json` v2.0.0 descargado el 20/10/2026. | Prueba de conexión, `/pruebas-api`, GM-14 y GM-15. | Al medir duración real por página con credenciales. |
| 20/10/2026 | DOM-03 | Confirmado por la Intendencia | El `CM` no se comparte entre GeoPagos y SUCIVE (antes GeoPat): no se usa de forma cruzada. La clave del padrón pasa de `cm` global a `(fuente_id, cm)`, con `UNIQUE NULLS NOT DISTINCT`. GeoPat se unifica con la fuente SUCIVE porque los endpoints `geopat/*` se renombraron como `sucive/*`. | Intendencia | Correo de la Intendencia del 20/10/2026. | Migraciones `2026_10_20_120000_unificar_fuente_geopat_en_sucive` y `2026_10_20_120100_clave_de_padron_por_fuente`; GM-14, GM-15 y GM-21. | Cuando se confirme la unicidad del `CM` dentro de cada origen. |
| 20/10/2026 | GES-01 / MOR-05 / MOR-06 | Supuesto adoptado (provisional) | El catálogo inicial de tipos de acción son las líneas de acción de la política, asociadas al segmento de mora (`rangos_mora`) y no a la clase de deudor, porque la política aplica las mismas líneas a todas las clases de un segmento. El canal es opcional por asociación. La baja de un tipo es lógica (`estado = inactivo`) y conserva las acciones registradas. «Priorización de grandes deudores recurrentes» y «Estrategias diferenciadas para grandes deudores» no se cargan como tipos: son criterios de orden, no acciones sobre una deuda. Las acciones disponibles son una recomendación visible, no una tarea obligatoria. | Equipo (técnica) | Política de gestión de la morosidad (10/09/2026). | GM-25, GM-26 y GM-27; migración `2026_10_20_130000_catalogo_de_tipos_de_accion`. | Al validar el catálogo con el cliente o al definir MOR-06. |
| 27/10/2026 | INT-03 | Supuesto adoptado (provisional) | La sincronización completa corre una vez por día, por defecto a las 03:00 de Montevideo. Se activa con `SINCRONIZACION_AUTOMATICA` y la hora se cambia con `SINCRONIZACION_HORA`. También se puede disparar a mano desde el dashboard, con el permiso `sincronizar`. Un lock impide dos corridas a la vez y cada corrida tiene un límite de 3 h. | Matías A. (técnica) | `config/sincronizacion.php`, `routes/console.php`; pruebas `SincronizacionTest` y `EjecutorSincronizacionTest`. Medición real del 27/10/2026 sobre `facturas/pendientes` (GeoPagos), con un importador temporal que solo contaba filas: 23.099 registros en 24 páginas. La primera corrida tardó 95 s, unos 4 s por página. La segunda tardó 66 s y dio 23.099 registros sin cambios. | GM-43, GM-44; GM-14 y GM-15 como importadores. | Al medir la duración real por página con credenciales. |
| 27/10/2026 | INT-04 | Supuesto adoptado (provisional) | Una transacción por página y un savepoint por registro. Una página fallida corta el endpoint, que queda `parcial` o `error`, sin revertir lo aplicado ni vaciar la cartera. Los registros cuyo hash no cambió no se reaplican, así que repetir una corrida es idempotente. | Matías A. (técnica) | `EjecutorSincronizacion`; pruebas de fallo en la segunda página y de reejecución. | GM-44, GM-14, GM-15. | Cuando la ingesta real requiera consistencia entre endpoints. |
| 27/10/2026 | INT-05 | Supuesto adoptado (provisional) | Un registro que no llega en un recorrido **completo** del endpoint queda marcado con `registros_origen.ausente_desde`. No se borra ni se infiere la causa, y la marca se limpia si el registro reaparece. Si el recorrido quedó incompleto o hubo claves ilegibles, no se marcan ausencias. | Matías A. (técnica) | Pruebas de ausencia y reaparición. | Cierre de casos y reconciliación. | Al acordar con la Intendencia qué significa una ausencia. |
| 27/10/2026 | INT-07 | Supuesto adoptado (provisional) | Por cada registro de origen se guarda la clave, el sha256 del registro normalizado, la entidad aplicada y la primera y la última sincronización que lo vieron. No se guarda el cuerpo del registro. Los errores se guardan con un mensaje propio, nunca con el cuerpo HTTP (INT-09). | Matías A. (técnica) | Migración `2026_10_27_100000_historial_y_registros_de_origen`. | GM-45. | Al acordar el detalle y la retención con SEG-02. |

Actualización del 08/11/2026 — ALC-02 / INT-07 / SEG-02 / USR-01: para comparar una
muestra fija de padrones entre dos fechas se guardan cortes con cifras y referencias,
sin nombres ni documentos ([criterios](modelado/cortes-seguimiento.md)). Los indicadores
son un supuesto provisional del equipo: distinguen deuda informada, gestiones y cobros
informados, sin llamarlos recaudación ni efectividad y sin atribuir causalidad. Los
permisos `ver_seguimiento` y `gestionar_seguimiento` se reparten de forma provisional:
ADMINISTRADOR y ANALISTA, ambos; APROBADOR, solo ver. Siguen abiertas la validación de
los indicadores con el cliente y la retención de los cortes.

Actualización del 27/10/2026 — DOM-01 / DOM-02 / DOM-04 / DOM-06 / DOM-07:
Matías define que `DOCUMENTO` contiene la cédula uruguaya de la persona nombrada
en el registro. Se adopta CI normalizada y validada para identificar contribuyentes,
sin fusionar por nombre, y origen + CM para padrones. El alcance inicial es de hasta
100 pendientes por origen y ejecución, sin bajas por ausencia en esa muestra.
El [mapeo de la iteración 1](modelado/cartera-institucional-iteracion-1.md) documenta
los campos, las incidencias de identidad y los ajustes de modelo y Cartera propuestos.
Es una decisión de implementación del equipo; no cierra cotitularidad, cambios de
titular, catálogos, totales consolidados ni las demás definiciones del cliente.

Actualización del 26/10/2026 — INT-01 / INT-03: se verificaron consultas autenticadas
reales de los seis endpoints con una fila por página y el explorador en navegador.
La evidencia, alcance y recorrido están en [la guía de demostración](reuniones/demo-api-institucional.md).
El explorador muestra registros sin importarlos. El límite local pasa a 30 consultas
por minuto por usuario, configurable y compartido entre los seis listados; reemplaza el
límite técnico de seis del 14/10. No constituye un acuerdo de capacidad con la
Intendencia ni cierra las definiciones de identidad, retención o rotación de secretos.
Se retiraron la sección «Probar endpoint» y su lógica de diagnóstico; el catálogo
se reemplazó por una consulta mínima de configuración del explorador.

Evidencia aceptable: enlace a minuta o confirmación del cliente, contrato versionado,
resultado de prueba autorizado o decisión técnica del equipo. Una prueba de formato
no confirma por sí sola una regla de negocio.

## 16. Historial del registro

| Fecha | Cambio |
| --- | --- |
| 02/10/2026 | Registro inicial: consolida preguntas funcionales, verificaciones técnicas y diferencias documentales; propuestas pendientes de adopción explícita. |
| 12/10/2026 | Adopciones provisionales al implementar el esqueleto de sincronización y la autorización por permisos (USR-01, INT-09, INT-03). Primera conexión autenticada real contra la API institucional: INT-01 verificado parcialmente, no cerrado. |
| 12/10/2026 | Revisión de arquitectura previa a los Sprints 2 a 7 ([informe](revision-arquitectura-2026-10-12.md)): se adopta el grano de la deuda sincronizada (DOM-06/DOM-07) y se documentan trece candidatos de profundización. |
| 20/10/2026 | API institucional v2.0.0: paginado y filtros (INT-03), GeoPat renombrado como SUCIVE y `CM` sin uso cruzado entre orígenes (DOM-03). |
| 27/10/2026 | Sincronización completa (GM-43, GM-44, GM-45): se adoptan de forma provisional la ejecución diaria configurable (INT-03), la aplicación por página con idempotencia por hash (INT-04), la marca de ausencias sin borrado (INT-05) y los registros de origen sin cuerpos (INT-07). |
| 08/11/2026 | Cortes de seguimiento sobre muestras de padrones: criterios provisionales para ALC-02, INT-07, SEG-02 y USR-01 ([detalle](modelado/cortes-seguimiento.md)). |
