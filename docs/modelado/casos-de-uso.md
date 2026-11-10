# Casos de uso

## Estado de validación

**Revisión documental: 02/10/2026.** Este catálogo combina necesidades confirmadas
con flujos de diseño que contienen supuestos. Los pasos detallados no acreditan
por sí solos un acuerdo del cliente. Para implementarlos, consultar el
[registro central de definiciones pendientes](../definiciones-pendientes.md) y
registrar la adopción provisional o resolución de las decisiones afectadas.

La siguiente matriz identifica las dependencias de cada caso. Cuando un flujo fija
un criterio todavía abierto —por ejemplo, principal único, pago automático o revisión
por aprobador— debe leerse como **propuesto**, no como requisito validado.
La presencia de un caso tampoco lo incluye automáticamente en el MVP (`ALC-01`).

| Caso | Dependencias / verificaciones |
| --- | --- |
| Gestionar tipos de deuda o tributo | DOM-06, INT-06, GES-01: catálogo de origen, edición local y autoridad. |
| Configurar rangos de mora | MOR-01 a MOR-04: rangos comunes iniciales, límites, vigencia y permisos; selección por tributo pendiente de alineación. |
| Configurar acciones y canales por nivel de mora | GES-01, MOR-05: acción y canal, obligatoriedad y efectos de la configuración. |
| Gestionar usuarios y permisos / Crear usuario | Multirrol, matriz editable y ciclo de cuentas locales implementados. USR-01 y USR-03 conservan pendientes de alcance e identidad institucional. |
| Analizar efectividad de canales | ALC-02, DOM-07, PAG-03: fórmula y datos; porcentaje de respuestas no equivale por sí solo a recuperación. |
| Gestionar casos de contacto / Registrar acción de notificación | DOM-01, CON-02, CON-04, GES-01 a GES-03: unidad de gestión, contacto, estados y ejecución externa/integrada. |
| Validar u observar una acción | USR-02, GES-02: necesidad y momento de revisión, separación de funciones y correcciones. |
| Consultar bitácora de auditoría | SEG-01, SEG-02, USR-01: cobertura, consulta y retención. |
| Sincronizar la cartera con la API institucional | INT-01 a INT-09, DOM-01 a DOM-07: contrato agregado, claves, conflictos y aplicación de lotes. |
| Consultar y filtrar la cartera | MOR-07, DOM-05 a DOM-07, USR-01: filtros sobre datos agregados y alcance de acceso. |
| Identificar deudores sin datos de contacto suficientes | CON-04, CON-05: utilidad por canal y estados válidos. |
| Registrar un contacto y su procedencia | CON-02, CON-03, CON-05, INT-06: terceros, procedencias múltiples y normalización. |
| Seleccionar el contacto principal de un contribuyente | CON-01: unicidad global o por tipo/canal aún no resuelta. |
| Dar de baja lógica un contacto | CON-01, CON-04: motivo, reactivación y baja del único/principal sin impedirla por falta de reemplazo. |
| Gestionar tipos de acción | GES-01, MOR-05, USR-01: canal, unicidad, baja histórica y permisos. |
| Consultar el historial de acciones de una deuda | DOM-01, GES-02, GES-04, USR-02: unidad, evidencia y revisión opcional según decisión. |
| Consultar un convenio y sus deudas asociadas | CNV-01, CNV-02: contrato y relaciones que la API actual no entrega. |
| Actualizar el estado de la deuda por incumplimiento de convenio | CNV-03, CNV-04, PAG-04: cumplimiento y restauración/reconciliación, no inferibles de CONVENIO=SI. |
| Actualizar el estado de las deudas por facturas pagadas | PAG-01 a PAG-04: modalidad, secuencia y evidencia; automatización aún no acordada. |
| Enviar recordatorios automáticos por WhatsApp en mora temprana | MOR-02, MOR-03, GES-03, GES-04, NOT-01, NOT-02, CON-01 a CON-05: requisito confirmado, reglas operativas pendientes. |
| Registrar una intimación formal en mora inicial | LEG-01, USR-02, GES-04, SEG-03: autorización, evidencia y revisión no confirmadas. |
| Priorizar grandes deudores recurrentes | MOR-06, DOM-07: no están confirmados los umbrales ni los criterios del flujo. |
| Registrar el reporte al Clearing de Informes | LEG-02, USR-02: modalidad, requisitos y rectificación; revisión propuesta. |
| Derivar una deuda a ejecución judicial | LEG-03, USR-01, USR-02: autoridad y condiciones no se deducen del nombre «aprobador». |
| Registrar la depuración de una deuda por prescripción | LEG-04: fundamento, autoridad y restricciones del flujo pendientes de validar. |
| Iniciar sesión en el sistema | Sanctum SPA con cookie/CSRF y cambio obligatorio implementados; USR-03 conserva pendientes de integración y política institucional. |
| Exportar información de la cartera | ALC-03, SEG-01, USR-01: Excel diferido, formato y permisos por definir; no es compromiso del incremento actual. |

Los [diagramas de secuencia](dss.drawio.xml) cubren solo parte del catálogo y
necesitan actualización del flujo de integración (`DOC-03`). En particular, HTTP
Basic acompaña cada GET, sin una llamada separada de login a la API institucional.

## Catálogo de flujos

| Nombre | Gestionar tipos de deuda o tributo  |
| :---- | :---- |
| Actor | Administrador  |
| Descripción | Permitir configurar los tipos de deuda o tributo que serán gestionados por el sistema.  |
| Precondiciones | El usuario debe estar autenticado. El usuario debe tener permisos de administrador. |
| Flujo Normal | 1- El administrador ingresa a Configuración → Tipos de deuda o tributo. 2- El sistema muestra los tipos de deuda configurados. 3- El administrador selecciona un tipo de deuda. 4- El sistema muestra la configuración correspondiente. 5- El administrador modifica los datos necesarios. 6-El administrador presiona Guardar cambios. 7-El sistema valida la información. 8-El sistema guarda la configuración. 9-El sistema confirma que los cambios fueron guardados. |
| Flujo Alternativo | 7a- Si existen datos inválidos, el sistema informa el error y no guarda los cambios. 7b- Si el administrador selecciona Descartar, se cancelan las modificaciones |
| Postcondiciones | El tipo de deuda queda actualizado con la nueva configuración.  |

| Nombre | Configurar rangos de mora  |
| :---- | :---- |
| Actor | Administrador  |
| Descripción | Definir los niveles de mora y los días correspondientes a cada nivel.  |
| Precondiciones | El usuario debe tener permisos de administrador. Debe existir un tipo de deuda seleccionado. |
| Flujo Normal | 1-El administrador accede a la sección Rangos de mora. 2-El sistema muestra los rangos existentes. 3-El administrador selecciona Agregar rango, si necesita crear uno nuevo. 4-El administrador define: Nivel. Día desde. Día hasta. Observación. 5-El administrador configura las acciones y canales habilitados para cada nivel. 6 \-El administrador presiona Guardar cambios. 7-El sistema valida que los rangos sean coherentes. 8-El sistema guarda la configuración. |
| Flujo Alternativo | 7a- Los rangos se superponen → el sistema informa el error. 7b- El rango no tiene límites válidos → el sistema solicita corregirlos. 7c- El último rango puede quedar abierto cuando corresponda. |
| Postcondiciones | Los niveles de mora quedan configurados.  |

| Nombre | Configurar acciones y canales por nivel de mora  |
| :---- | :---- |
| Actor | Administrador  |
| Descripción | Determinar qué acciones de contacto pueden utilizarse según el nivel de mora.  |
| Precondiciones | Deben existir niveles de mora configurados. El usuario debe ser administrador. |
| Flujo Normal | 1-El administrador accede a Acciones y canales habilitados por nivel. 2-El sistema muestra los niveles de mora. 3-El sistema muestra las acciones disponibles: SMS. Correo electrónico. WhatsApp. Carta. Llamada telefónica. 4-El administrador habilita o deshabilita acciones para cada nivel. 5-El administrador guarda los cambios. 6-El sistema valida la configuración. 7-El sistema almacena los cambios.. |
| Postcondiciones | Las acciones permitidas para cada nivel de mora quedan configuradas.  |

| Nombre | Gestionar usuarios y permisos  |
| :---- | :---- |
| Actor | Administrador  |
| Descripción | Administrar los usuarios del sistema y los permisos asociados a sus roles.  |
| Precondiciones | Cuenta activa con rol Administrador, autenticada y sin cambio obligatorio de contraseña pendiente. |
| Flujo Normal | 1-El administrador ingresa a Configuración → Usuarios. 2-Selecciona una cuenta y edita nombre, correo y uno o más roles, o restablece su contraseña/desactiva/reactiva la cuenta. 3-Confirma la operación. 4-Para editar permisos ingresa a Roles y permisos, modifica la matriz de Analista, Notificador y Aprobador y guarda explícitamente. 5-El sistema valida y audita los cambios. |
| Flujo Alternativo | No se permite desactivar la cuenta propia, quitarse Administrador ni dejar el sistema sin un administrador activo. Administrador y las capacidades administrativas están protegidos en la matriz. Una versión obsoleta de la matriz se rechaza y exige cargar el estado vigente. Cancelar no guarda cambios. |
| Postcondiciones | Los permisos efectivos son la unión de los roles. La API aplica el estado vigente y la interfaz refresca el perfil periódicamente. Restablecer o desactivar invalida sesiones anteriores; reactivar conserva roles e historial sin recuperar esas sesiones. |

| Nombre | Crear usuario  |
| :---- | :---- |
| Actor | Administrador  |
| Descripción | Registrar un nuevo usuario en el sistema.  |
| Precondiciones | Cuenta activa con rol Administrador, autenticada y sin cambio obligatorio de contraseña pendiente. |
| Flujo Normal | 1-El administrador selecciona Nuevo usuario en Configuración → Usuarios. 2-Ingresa nombre, correo único y contraseña temporal de 12 a 128 caracteres con confirmación. 3-Selecciona uno o más de los cuatro roles existentes. 4-Confirma la creación. 5-El sistema valida y crea una cuenta activa con cambio obligatorio de contraseña, registrando el alta en auditoría sin secretos. |
| Flujo Alternativo | 6a- El usuario ya existe, el sistema informa que no puede duplicarse. 6b- Faltan datos obligatorios, el sistema solicita completarlos. 6c- El rol seleccionado no es válido, se solicita seleccionar otro. |
| Postcondiciones | Nuevo usuario registrado; debe cambiar su contraseña temporal antes de acceder a las secciones del sistema. |

| Nombre | Analizar efectividad de canales  |
| :---- | :---- |
| Actor | Analista  |
| Descripción | Analizar qué canales de comunicación tienen mayor efectividad en la recuperación de deuda.  |
| Precondiciones | El usuario debe tener permisos de analista. |
| Flujo Normal | 1-El analista ingresa al módulo de cartera. 2-Selecciona el período de análisis. 3-El sistema calcula las gestiones realizadas. 4-El sistema agrupa las respuestas por canal. 5-El sistema muestra los porcentajes de efectividad. 6-El analista compara los resultados |
| Postcondiciones | El analista dispone de información para evaluar la efectividad de los canales.  |

| Nombre | Gestionar casos de contacto |
| :---- | :---- |
| Actor | Notificador |
| Descripción | Gestionar el contacto con los contribuyentes según la información disponible y los canales habilitados, dejando constancia de las acciones realizadas. |
| Precondiciones | El notificador debe tener acceso a la cartera. |
| Flujo Normal | 1. El notificador selecciona un padrón de su cartera.<br>2. El sistema consulta los datos de contacto disponibles.<br>3. El sistema identifica y muestra los canales habilitados.<br>4. El notificador selecciona el canal correspondiente.<br>5. El notificador realiza o registra la acción de contacto correspondiente.<br>6. El sistema guarda la acción en la bitácora, asociada al padrón seleccionado. |
| Flujo Alternativo | **2a. No existe teléfono ni correo:** El sistema deshabilita los canales digitales y ofrece utilizar una carta o registrar una gestión manual. El flujo continúa en el paso 4 para seleccionar la opción correspondiente.<br><br>**2a.1. Agregar contacto (opcional):** Antes de continuar con la selección del canal, el notificador puede seleccionar “Agregar contacto” e ingresar los datos. El sistema guarda el nuevo contacto y el flujo retoma el paso 3 para identificar nuevamente los canales habilitados. |
| Postcondiciones | La acción queda registrada en la bitácora y asociada al padrón seleccionado, independientemente de que se haya logrado contactar al contribuyente. Si se agregó un contacto, sus datos quedan guardados. |

| Nombre | Registrar acción de notificación  |
| :---- | :---- |
| Actor | Notificador  |
| Descripción | Registrar una acción realizada sobre un contribuyente  |
| Precondiciones | El usuario debe tener permisos de notificador |
| Flujo Normal | 1-El notificador selecciona un contribuyente. 2-Selecciona el tipo de acción. 3-Selecciona el canal disponible. 4-Realiza la gestión. 5-Registra el resultado de la gestión. 6-El sistema guarda la acción. 7-La acción queda disponible para consulta y auditoría. |
| Flujo Alternativo | 3a-El canal no está habilitado para el nivel de mora, el sistema impide utilizarlo. 3b-El contribuyente no tiene datos de contacto, se ofrecen únicamente los canales permitidos. 6a- Si ocurre un error, el sistema informa que la acción no pudo registrarse. |
| Postcondiciones | Se registra la acción realizada y queda disponible para consulta y auditoría |

| Nombre | Validar u observar una acción  |
| :---- | :---- |
| Actor | Aprobador  |
| Descripción | Revisar una acción registrada por un notificador y aprobarla u observarla.  |
| Precondiciones | Debe existir una acción registrada. El usuario debe tener rol de aprobador. |
| Flujo Normal | 1-El aprobador consulta las acciones pendientes. 2-Selecciona una acción. 3-El sistema muestra la información registrada. 4-El aprobador revisa la gestión. 5-Selecciona Validar u Observar. 6-El sistema registra la decisión. 7-La acción queda con el estado correspondiente. |
| Postcondiciones | La acción queda validada u observada y la decisión queda registrada en la auditoría.  |

| Nombre | Consultar bitácora de auditoría  |
| :---- | :---- |
| Actor | Administrador  |
| Descripción | Consultar las operaciones realizadas por los usuarios.  |
| Precondiciones | El usuario debe tener permisos de administrador. |
| Flujo Normal | 1-El administrador accede a la bitácora. 2-El sistema muestra los registros permitidos. 3-El administrador selecciona un registro. 4-El sistema muestra el detalle. 5-El administrador puede analizar quién realizó la operación, cuándo y sobre qué información. |
| Postcondiciones | El administrador analiza quién realizó la operación, cuándo y sobre qué información |

| Nombre | Sincronizar la cartera con la API institucional |
| :---- | :---- |
| Actor | Sistema |
| Descripción | Obtener desde la API institucional la información de contribuyentes, padrones, facturas y deudas, conservando la trazabilidad de cada sincronización. |
| Precondiciones | La aplicación debe contar con credenciales válidas para la API institucional. Debe existir una configuración de sincronización vigente. |
| Flujo Normal | 1-El sistema inicia la sincronización según la frecuencia configurada. 2-El sistema se autentica contra la API institucional. 3-El sistema consulta los datos de cartera. 4-El sistema registra la fuente, la fecha y la hora de la consulta. 5-El sistema compara los datos recibidos con la información almacenada. 6-El sistema da de alta los registros nuevos y actualiza los modificados. 7-El sistema conserva la procedencia de cada dato recibido. 8-El sistema registra el resultado de la sincronización en la bitácora. |
| Flujo Alternativo | 2a-Si la autenticación falla, el sistema registra el error y no modifica la cartera. 3a-Si la API no responde o devuelve un error, el sistema registra el fallo y conserva los datos de la última sincronización exitosa. 5a-Si un dato remoto entra en conflicto con un cambio realizado en la aplicación, el sistema registra el conflicto y mantiene el valor anterior hasta su resolución. |
| Postcondiciones | La cartera queda actualizada y la sincronización queda registrada con su fuente, fecha y resultado. |

| Nombre | Consultar y filtrar la cartera |
| :---- | :---- |
| Actor | Analista |
| Descripción | Consultar las deudas vencidas aplicando filtros para determinar sobre qué casos corresponde gestionar. |
| Precondiciones | El usuario debe estar autenticado. Debe existir información de cartera sincronizada. |
| Flujo Normal | 1-El analista ingresa al módulo de cartera. 2-El sistema muestra las deudas vencidas disponibles para su rol. 3-El analista aplica filtros por tributo, fuente de la deuda, categoría de mora, estado de la deuda, disponibilidad de datos de contacto y rango de importe. 4-El sistema valida los criterios ingresados. 5-El sistema muestra los resultados. 6-El analista ordena los resultados según el criterio que necesite. 7-El analista selecciona un registro para ver su detalle. |
| Flujo Alternativo | 4a-Si el rango de importe o de fechas es inválido, el sistema informa el error y no ejecuta la consulta. 5a-Si ningún registro cumple los criterios, el sistema informa que no se encontraron resultados. |
| Postcondiciones | El analista obtiene el subconjunto de la cartera que corresponde a los criterios aplicados. |

| Nombre | Identificar deudores sin datos de contacto suficientes |
| :---- | :---- |
| Actor | Analista |
| Descripción | Obtener el listado de contribuyentes que no disponen de teléfono ni correo electrónico para ser gestionados por canales digitales. |
| Precondiciones | El usuario debe tener permisos de analista. Debe existir información de contactos cargada. |
| Flujo Normal | 1-El analista ingresa al módulo de cartera. 2-El analista activa el filtro de deudores sin datos de contacto. 3-El sistema evalúa los contactos vigentes de cada contribuyente. 4-El sistema excluye los contactos dados de baja lógica. 5-El sistema muestra los contribuyentes que no cuentan con contacto utilizable. 6-El analista deriva esos casos a los canales no digitales disponibles. |
| Flujo Alternativo | 5a-Si un contribuyente tiene únicamente un contacto marcado como inválido, el sistema lo incluye igualmente en el listado. |
| Postcondiciones | El analista dispone del listado de deudores que requieren carta o gestión no digital. |

| Nombre | Registrar un contacto y su procedencia |
| :---- | :---- |
| Actor | Notificador |
| Descripción | Registrar un teléfono o correo electrónico de un contribuyente conservando la aplicación de origen del dato. |
| Precondiciones | El usuario debe tener permisos de notificador. El contribuyente debe existir en el sistema. |
| Flujo Normal | 1-El notificador accede a la ficha del contribuyente. 2-El sistema muestra los contactos registrados con su procedencia. 3-El notificador selecciona Agregar contacto. 4-El notificador ingresa el tipo de contacto, el valor y la aplicación de origen. 5-El notificador indica si el contacto pertenece a un tercero. 6-El notificador confirma el registro. 7-El sistema valida el formato del valor ingresado. 8-El sistema guarda el contacto junto con la fecha de obtención y su procedencia. |
| Flujo Alternativo | 5a-Si el contacto pertenece a un tercero, el sistema registra esa condición para no atribuirlo al contribuyente. 7a-Si el formato del teléfono o del correo es inválido, el sistema informa el error y no guarda el contacto. 7b-Si el mismo valor ya existe para el contribuyente, el sistema informa la duplicación y ofrece actualizar la procedencia del contacto existente. |
| Postcondiciones | El contacto queda registrado con su valor, su procedencia y su fecha de obtención. |

| Nombre | Seleccionar el contacto principal de un contribuyente |
| :---- | :---- |
| Actor | Notificador |
| Descripción | Indicar cuál de los contactos disponibles de un contribuyente debe utilizarse de forma preferente en las gestiones. |
| Precondiciones | El contribuyente debe tener al menos un contacto vigente. El usuario debe tener permisos de notificador. |
| Flujo Normal | 1-El notificador accede a los contactos del contribuyente. 2-El sistema muestra los contactos vigentes con su procedencia y su estado. 3-El notificador selecciona el contacto que corresponde marcar como principal. 4-El notificador confirma la selección. 5-El sistema quita la marca de principal al contacto anterior. 6-El sistema asigna la marca al contacto seleccionado. 7-El sistema registra el cambio en la bitácora. |
| Flujo Alternativo | 3a-Si el contacto seleccionado pertenece a un tercero, el sistema advierte esa condición antes de confirmar. 3b-Si el contacto está dado de baja lógica, el sistema impide seleccionarlo. |
| Postcondiciones | El contribuyente queda con un único contacto principal y el cambio queda auditado. |

| Nombre | Dar de baja lógica un contacto |
| :---- | :---- |
| Actor | Notificador |
| Descripción | Marcar un contacto como no utilizable sin eliminar su registro histórico. |
| Precondiciones | El contacto debe estar vigente. El usuario debe tener permisos de notificador. |
| Flujo Normal | 1-El notificador accede a los contactos del contribuyente. 2-El notificador selecciona el contacto a dar de baja. 3-El notificador indica el motivo de la baja. 4-El notificador confirma la operación. 5-El sistema marca el contacto como dado de baja y conserva su registro. 6-El sistema registra el usuario, la fecha y el motivo en la bitácora. |
| Flujo Alternativo | 4a-Si el contacto es el principal, el sistema solicita seleccionar otro contacto principal antes de completar la baja. 4b-Si es el único contacto del contribuyente, el sistema advierte que el contribuyente quedará sin datos de contacto. |
| Postcondiciones | El contacto deja de estar disponible para nuevas gestiones y su historial se conserva. |

| Nombre | Gestionar tipos de acción |
| :---- | :---- |
| Actor | Administrador |
| Descripción | Dar de alta, consultar, modificar y dar de baja los tipos de acción de cobranza disponibles en el sistema. |
| Precondiciones | El usuario debe tener permisos de administrador. |
| Flujo Normal | 1-El administrador ingresa a Configuración, Tipos de acción. 2-El sistema muestra los tipos de acción existentes. 3-El administrador selecciona Crear, Modificar o Dar de baja. 4-El administrador completa o ajusta el nombre, la descripción y el medio asociado. 5-El administrador indica en qué segmentos de mora puede utilizarse el tipo de acción. 6-El administrador guarda los cambios. 7-El sistema valida la configuración. 8-El sistema almacena el tipo de acción. |
| Flujo Alternativo | 5a-Si el tipo de acción no corresponde a las líneas de acción del segmento, el sistema informa la inconsistencia. 7a-Si el nombre ya existe, el sistema impide la duplicación. 7b-Si el tipo de acción ya fue utilizado en gestiones registradas, el sistema impide su eliminación y solo permite darlo de baja, conservando el historial. |
| Postcondiciones | El catálogo de tipos de acción queda actualizado y las gestiones históricas conservan su referencia. |

| Nombre | Consultar el historial de acciones de una deuda |
| :---- | :---- |
| Actor | Analista |
| Descripción | Consultar todas las gestiones realizadas sobre una deuda, incluidas las repeticiones de una misma acción. |
| Precondiciones | La deuda debe existir en el sistema. El usuario debe tener permisos de consulta sobre la cartera. |
| Flujo Normal | 1-El analista selecciona una deuda desde la cartera. 2-El analista accede a la solapa de historial de acciones. 3-El sistema muestra cada gestión con su tipo de acción, medio utilizado, fecha y hora, usuario responsable, si hubo respuesta y el texto descriptivo. 4-El sistema ordena los registros cronológicamente. 5-El analista selecciona una gestión para ver su detalle. 6-El sistema muestra el estado de revisión de la gestión. |
| Flujo Alternativo | 3a-Si la deuda no tiene gestiones registradas, el sistema informa que no existen acciones. 5a-Si la gestión fue observada por un aprobador, el sistema muestra la observación sin alterar el registro original. |
| Postcondiciones | El analista dispone del historial completo de gestiones de la deuda. |

| Nombre | Consultar un convenio y sus deudas asociadas |
| :---- | :---- |
| Actor | Analista |
| Descripción | Consultar los convenios obtenidos de la API institucional y navegar entre un convenio y las deudas que lo integran. |
| Precondiciones | Debe existir información de convenios sincronizada. El usuario debe tener permisos de consulta. |
| Flujo Normal | 1-El analista ingresa a la sección de convenios. 2-El sistema muestra los convenios y su estado de cumplimiento. 3-El analista selecciona un convenio. 4-El sistema muestra las deudas asociadas y el estado de cada una. 5-El analista selecciona una deuda para ver su detalle. 6-Desde el detalle de la deuda, el analista puede volver al convenio relacionado. |
| Flujo Alternativo | 4a-Si el convenio no tiene deudas asociadas, el sistema informa esa situación. 5a-Si la deuda no está asociada a ningún convenio, el sistema no ofrece la navegación al convenio. |
| Postcondiciones | El analista puede recorrer la relación entre convenios y deudas en ambos sentidos. |

| Nombre | Actualizar el estado de la deuda por incumplimiento de convenio |
| :---- | :---- |
| Actor | Sistema |
| Descripción | Devolver una deuda al estado que tenía antes del convenio cuando la información sincronizada indica que el convenio dejó de estar al día. |
| Precondiciones | Debe existir un convenio asociado a la deuda. La sincronización debe informar el incumplimiento del convenio. |
| Flujo Normal | 1-El sistema obtiene la información de convenios desde la API institucional. 2-El sistema detecta que un convenio dejó de estar al día. 3-El sistema identifica las deudas asociadas al convenio. 4-El sistema recupera el estado que cada deuda tenía antes del convenio. 5-El sistema restaura ese estado y recalcula el segmento de mora. 6-El sistema registra el cambio de estado en la bitácora, indicando el convenio que lo originó. 7-Las deudas vuelven a quedar disponibles para gestión. |
| Flujo Alternativo | 4a-Si no se puede determinar el estado anterior, el sistema registra la inconsistencia y deja la deuda pendiente de revisión manual. 2a-Si el convenio vuelve a estar al día, el sistema considera nuevamente al día las deudas asociadas y registra el cambio. |
| Postcondiciones | Las deudas del convenio incumplido quedan nuevamente gestionables y el cambio queda auditado. |

| Nombre | Actualizar el estado de las deudas por facturas pagadas |
| :---- | :---- |
| Actor | Sistema |
| Descripción | Consultar las facturas pagadas informadas por la API institucional y actualizar el estado de las deudas correspondientes. |
| Precondiciones | Debe existir conexión con la API institucional. Debe estar configurado el intervalo de consulta. |
| Flujo Normal | 1-El sistema consulta el endpoint de facturas pagadas para el intervalo configurado. 2-El sistema identifica las facturas informadas como pagadas. 3-El sistema ubica la secuencia de deuda a la que pertenece cada factura. 4-El sistema marca como pagadas también las facturas anteriores de esa misma secuencia. 5-El sistema actualiza el estado y el saldo de las deudas afectadas. 6-El sistema recalcula el segmento de mora de las deudas que continúan vencidas. 7-El sistema conserva la respuesta de la API como respaldo de auditoría. |
| Flujo Alternativo | 3a-Si no puede determinarse el orden dentro de la secuencia, el sistema no aplica la regla, registra la inconsistencia y deja el caso para revisión. 5a-Si la factura ya figuraba como pagada, el sistema no genera un cambio de estado adicional. 5b-Si la deuda está incluida en un convenio vigente, el sistema registra el pago sin alterar el estado del convenio. |
| Postcondiciones | Las deudas pagadas quedan actualizadas y la evidencia de la consulta queda disponible para auditoría. |

| Nombre | Enviar recordatorios automáticos por WhatsApp en mora temprana |
| :---- | :---- |
| Actor | Sistema |
| Descripción | Enviar de forma automática los recordatorios de pago a los contribuyentes cuya deuda se encuentra en mora temprana. |
| Precondiciones | El canal de WhatsApp debe estar configurado y habilitado para el segmento de mora temprana. Deben existir deudas en mora temprana con contacto vigente. |
| Flujo Normal | 1-El sistema selecciona las deudas del segmento de mora temprana. 2-El sistema determina el contacto a utilizar para cada contribuyente. 3-El sistema arma el mensaje a partir de la plantilla configurada. 4-El sistema envía el mensaje por WhatsApp. 5-El sistema registra la gestión con su fecha, hora, contacto utilizado y contenido enviado. 6-El sistema actualiza el estado de entrega informado por el proveedor. 7-El sistema registra la respuesta del contribuyente, si existe. |
| Flujo Alternativo | 1a-Si la deuda dejó de estar en mora temprana antes del envío, el sistema no ejecuta la acción. 2a-Si el contribuyente no tiene teléfono vigente, el sistema omite el envío y marca la deuda para gestión por otro canal. 4a-Si el envío falla, el sistema registra el error y reintenta según la configuración. 4b-Si se agotan los reintentos, el sistema marca la gestión como fallida. |
| Postcondiciones | Los recordatorios quedan enviados y cada intento queda registrado en el historial de la deuda. |

| Nombre | Registrar una intimación formal en mora inicial |
| :---- | :---- |
| Actor | Notificador |
| Descripción | Generar y registrar la intimación formal correspondiente a una deuda del segmento de mora inicial. |
| Precondiciones | La deuda debe encontrarse en el segmento de mora inicial. El usuario debe tener permisos de notificador. La intimación debe estar habilitada para ese segmento. |
| Flujo Normal | 1-El notificador selecciona una deuda en mora inicial. 2-El notificador selecciona el tipo de acción Intimación formal. 3-El sistema muestra los datos del contribuyente y el detalle de la deuda. 4-El notificador selecciona el medio de notificación. 5-El notificador registra el envío y adjunta la evidencia correspondiente. 6-El sistema guarda la gestión con su fecha, hora y usuario responsable. 7-La gestión queda pendiente de revisión por el aprobador. |
| Flujo Alternativo | 2a-Si la intimación no está habilitada para el segmento de la deuda, el sistema impide la acción. 5a-Si no se adjunta la evidencia requerida, el sistema informa que la gestión no puede registrarse. 6a-Si ocurre un error, el sistema informa que la acción no pudo registrarse. |
| Postcondiciones | La intimación queda registrada con su evidencia y disponible para revisión y auditoría. |

| Nombre | Priorizar grandes deudores recurrentes |
| :---- | :---- |
| Actor | Analista |
| Descripción | Identificar y ordenar los deudores de mayor importe y reincidencia para concentrar en ellos las acciones de cobranza. |
| Precondiciones | El usuario debe tener permisos de analista. Deben estar configurados los criterios que definen a un gran deudor recurrente. |
| Flujo Normal | 1-El analista ingresa al módulo de cartera. 2-El analista selecciona el segmento de mora a analizar. 3-El sistema aplica los criterios de importe acumulado y cantidad de períodos impagos. 4-El sistema muestra los deudores que superan esos umbrales. 5-El analista ordena el listado por importe adeudado. 6-El analista marca los casos que requieren estrategia diferenciada. 7-El sistema registra la priorización asignada. |
| Flujo Alternativo | 3a-Si los criterios de gran deudor no están configurados, el sistema informa que no puede aplicar la priorización. 4a-Si ningún deudor supera los umbrales, el sistema informa que no se encontraron casos. |
| Postcondiciones | Los grandes deudores recurrentes quedan identificados y priorizados dentro de la cartera. |

| Nombre | Registrar el reporte al Clearing de Informes |
| :---- | :---- |
| Actor | Notificador |
| Descripción | Registrar el envío de una deuda en mora tardía al Clearing de Informes y conservar la evidencia de la operación. |
| Precondiciones | La deuda debe encontrarse en mora tardía. La acción debe estar habilitada para ese segmento. El usuario debe contar con la autorización correspondiente. |
| Flujo Normal | 1-El notificador selecciona una deuda en mora tardía. 2-El notificador selecciona el tipo de acción Reporte al Clearing. 3-El sistema muestra los datos que serán informados. 4-El notificador confirma el reporte. 5-El notificador adjunta la evidencia del envío. 6-El sistema registra la gestión y marca la deuda como reportada. 7-La gestión queda pendiente de revisión por el aprobador. |
| Flujo Alternativo | 2a-Si la deuda no pertenece a mora tardía, el sistema impide la acción. 4a-Si la deuda fue regularizada o pagada, el sistema impide el reporte e informa el motivo. 6a-Si el reporte debe corregirse, se registra una nueva gestión de corrección sin eliminar la anterior. |
| Postcondiciones | La deuda queda marcada como reportada al Clearing y la operación queda auditada. |

| Nombre | Derivar una deuda a ejecución judicial |
| :---- | :---- |
| Actor | Aprobador |
| Descripción | Autorizar y registrar la derivación de una deuda en mora tardía a ejecución judicial. |
| Precondiciones | La deuda debe encontrarse en mora tardía. Deben existir gestiones previas registradas. El usuario debe tener rol de aprobador. |
| Flujo Normal | 1-El aprobador consulta las deudas propuestas para derivación judicial. 2-El aprobador selecciona una deuda. 3-El sistema muestra el detalle de la deuda y el historial de gestiones realizadas. 4-El aprobador verifica que se agotaron las instancias administrativas. 5-El aprobador autoriza la derivación y adjunta la evidencia. 6-El sistema registra la autorización con el usuario, la fecha y la hora. 7-El sistema marca la deuda como derivada a ejecución judicial. |
| Flujo Alternativo | 4a-Si no existen gestiones previas suficientes, el aprobador rechaza la derivación y registra el motivo. 5a-Si falta la evidencia requerida, el sistema impide completar la operación. 7a-Si la deuda ya fue derivada, el sistema informa esa situación y no genera una derivación duplicada. |
| Postcondiciones | La deuda queda derivada a ejecución judicial y la autorización queda registrada en la auditoría. |

| Nombre | Registrar la depuración de una deuda por prescripción |
| :---- | :---- |
| Actor | Administrador |
| Descripción | Cambiar el estado de una deuda incobrable por prescripción conservando su historial completo. |
| Precondiciones | La deuda debe encontrarse en mora tardía. El usuario debe tener permisos de administrador. |
| Flujo Normal | 1-El administrador selecciona una deuda en mora tardía. 2-El administrador selecciona la opción Depurar por prescripción. 3-El sistema muestra la antigüedad de la deuda y su historial de gestiones. 4-El administrador ingresa el fundamento de la prescripción. 5-El administrador confirma la operación. 6-El sistema cambia el estado de la deuda a prescripta. 7-El sistema excluye la deuda de la cartera gestionable. 8-El sistema registra el cambio de estado, el usuario y el fundamento en la bitácora. |
| Flujo Alternativo | 3a-Si la deuda no alcanza la antigüedad requerida, el sistema impide la depuración. 3b-Si la deuda está incluida en un convenio vigente o fue derivada a ejecución judicial, el sistema impide la operación. 5a-Si el administrador cancela, no se realiza ningún cambio. |
| Postcondiciones | La deuda queda en estado prescripto, fuera de la cartera gestionable, y su historial se conserva íntegro. |

| Nombre | Iniciar sesión en el sistema |
| :---- | :---- |
| Actor | Usuario del sistema |
| Descripción | Autenticar al usuario y habilitar las funcionalidades correspondientes a la unión de permisos de sus roles. |
| Precondiciones | El usuario debe estar registrado y en estado activo. |
| Flujo Normal | 1-El usuario ingresa correo y contraseña. 2-El sistema valida credenciales y cuenta activa, renueva la sesión y registra el ingreso. 3-Si la contraseña es temporal, exige la actual y una nueva diferente de 12 a 128 caracteres con confirmación. 4-El sistema determina los permisos efectivos de todos sus roles y dirige a la primera sección habilitada. |
| Flujo Alternativo | Las credenciales incorrectas y las cuentas inactivas impiden el ingreso. Se limitan los intentos de autenticación. Mientras exista cambio obligatorio solo se permite consultar el perfil, cambiar contraseña o cerrar sesión. Sin secciones habilitadas se muestra «Sin accesos asignados» con cierre de sesión; una ruta prohibida muestra «Acceso denegado». |
| Postcondiciones | El usuario accede con sus permisos efectivos y el ingreso queda auditado. Cambiar contraseña conserva la sesión actual renovada e invalida las anteriores. |

| Nombre | Exportar información de la cartera |
| :---- | :---- |
| Actor | Analista |
| Descripción | Exportar a un archivo el resultado de una consulta de cartera para su análisis fuera del sistema. |
| Precondiciones | El usuario debe tener permisos para exportar información. Debe existir una consulta de cartera con resultados. |
| Flujo Normal | 1-El analista realiza una consulta de cartera con los filtros que necesita. 2-El analista selecciona Exportar. 3-El sistema muestra las columnas disponibles para la exportación. 4-El analista selecciona las columnas a incluir. 5-El analista confirma la exportación. 6-El sistema genera el archivo con los registros filtrados. 7-El sistema registra la exportación en la bitácora, indicando el usuario, la fecha y los criterios utilizados. |
| Flujo Alternativo | 4a-Si las columnas seleccionadas incluyen datos sensibles, el sistema advierte al usuario antes de generar el archivo. 5a-Si la consulta no devolvió registros, el sistema informa que no hay información para exportar. 6a-Si el volumen supera el límite permitido, el sistema solicita acotar los filtros. |
| Postcondiciones | El archivo queda generado y la exportación queda registrada para auditoría. |
