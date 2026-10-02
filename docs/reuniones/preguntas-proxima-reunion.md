# Agenda de definiciones para próximas reuniones

**Actualización:** 02/10/2026.

El seguimiento de cada pregunta, su impacto, propuesta provisional, responsable de
verificación y estado vive en el [registro central](../definiciones-pendientes.md).
Esta agenda selecciona los puntos a conversar por incremento; no mantiene una segunda
lista de estados ni presupone que todos deban resolverse en una sola reunión.

## Fuentes confirmadas

- [Política de morosidad](../fuentes/politica-gestion-morosidad-2026-09-10.md):
  fuente funcional autoritativa para clases, segmentos y líneas de acción.
- [Minuta del 04/09](2026-09-04.md): API como fuente, contactos, historial,
  reglas de convenios/pagos y diferimiento de Excel.
- [Referencia de API](../modelado/api-institucional.md) y
  [OpenAPI](../modelado/openapi-utec-geopagos.json): seis endpoints GET y HTTP Basic
  ya documentados. Pendiente la validación con datos autenticados y las ampliaciones.
- [Arquitectura](../modelado/arquitectura.md): decisiones técnicas del equipo;
  infraestructura institucional y operación aún por concretar.

## Próxima conversación funcional: base del primer incremento

Orden propuesto, sujeto a disponibilidad de los participantes:

| Objetivo | IDs del registro | Resultado esperado |
| --- | --- | --- |
| Acordar qué se entrega primero y cómo se acepta | ALC-01, ALC-04 | Lista de capacidades, limitaciones, hitos y validadores del incremento. |
| Definir qué caso se gestiona y a quién corresponde | DOM-01, DOM-02, DOM-04, DOM-05 | Ejemplo de contribuyente/padrón/deuda y estados operativos, incluida titularidad histórica. |
| Entender deuda agregada, tributos y totales | DOM-03, DOM-06, DOM-07 | Identificación entre orígenes, clasificación posible y límites de los importes disponibles. |
| Definir mora sobre esa unidad | MOR-01 a MOR-04 | Fecha base, límites, configuración común y aclaración del cuarto segmento. |
| Definir contactos y registro de gestiones | CON-01 a CON-04, GES-01, GES-02, USR-01, USR-02 | Principal, terceros, estados de gestión, roles y necesidad de revisión. |
| Acordar modalidad inicial de pagos/convenios | PAG-01, PAG-02, CNV-01 a CNV-04 | Qué puede consultarse y qué actualización requiere información adicional. |

Para cada punto sin respuesta, registrar si se adopta una propuesta del equipo,
se investiga o se difiere una capacidad. No convertir silencio o falta de definición
en confirmación del cliente.

## Sesión con responsable de la API

| Objetivo | IDs | Insumo o evidencia a obtener |
| --- | --- | --- |
| Validar contrato y acceso | INT-01, INT-02 | Ambiente, credenciales entregadas por canal acordado, muestras anonimizadas y diccionario. |
| Verificar identidad y cobertura | DOM-02, DOM-03, DOM-06, INT-08 | Unicidad, relación GeoPagos/GeoPat, catálogo y explicación de exclusiones como CM 80. |
| Solicitar datos faltantes | INT-08, PAG-01, CNV-01 | Compromiso y plazo sobre facturas, secuencias, convenios, relaciones y códigos de contribuyente. |
| Entender cambios y cobros | INT-05, PAG-03, PAG-04 | Desapariciones, movimientos del mismo día, pagos parciales, reversiones y altas tardías. |
| Planificar consultas y errores | INT-03, INT-09 | Volumen, frecuencia admisible, límites, ventanas horarias y canal de incidentes. |

## Sesiones posteriores según el módulo seleccionado

| Tema | IDs | Participantes necesarios |
| --- | --- | --- |
| Prioridad, tareas, filtros y efecto de cambios | MOR-05 a MOR-07, GES-02 | Funcionarios, analistas y equipo. |
| WhatsApp y otros canales | GES-03, GES-04, NOT-01 a NOT-03, MED-01 | Cliente, responsables de proveedores, infraestructura y equipo. |
| Actuaciones administrativas/judiciales | LEG-01 a LEG-04, USR-02 | Responsable funcional y área jurídica. |
| Indicadores y reportes | ALC-02, ALC-03, DOM-07 | Analistas y cliente; Excel continúa diferido según la minuta. |
| Identidad, datos y operación | USR-03, SEG-01 a SEG-03, OPS-01 a OPS-05, ALC-05 | Responsables institucionales de identidad, infraestructura y datos. |
| Evaluación futura de voluntad/capacidad | MOR-08 | Cliente; retomar tras las primeras gestiones y definir finalidad/datos. |

Las verificaciones técnicas internas INT-04/INT-06/INT-07, CON-05, SEG-04 y
DOC-01 a DOC-04 se preparan por el equipo, consultando a la institución donde el
registro lo indique. DOC-05 requiere además completar participantes y terminología.

## Preparación y cierre de cada reunión

1. Seleccionar los IDs que afectan al siguiente incremento y enviar ejemplos concretos.
2. Llevar al menos un caso normal y uno de excepción; evitar preguntas abstractas
   cuando pueda mostrarse un prototipo o una respuesta anonimizada.
3. Registrar participantes, fecha, IDs tratados, decisión y evidencia en una minuta nueva.
4. Actualizar el estado y el historial del registro central, incluyendo supuestos
   adoptados y capacidades diferidas con su condición de revisión.
5. Vincular las tareas y revisar modelo, casos de uso, diagramas y pruebas afectados.

## Decisiones previas

Los acuerdos funcionales del 04/09 se conservan en su [minuta](2026-09-04.md);
la clasificación y líneas vigentes, en la [política del 10/09](../fuentes/politica-gestion-morosidad-2026-09-10.md).
Las decisiones ARQ-01 a ARQ-05 del 28/09 están en
[arquitectura, sección 8](../modelado/arquitectura.md#8-registro-de-decisiones-tecnicas).
Las nuevas adopciones y resoluciones se registran en la sección 15 del registro central.
