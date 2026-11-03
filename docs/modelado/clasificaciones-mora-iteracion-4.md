# Clasificaciones de mora — Iteración 4: Configuración con pestañas

## Navegación

La sección Configuración contiene dos pestañas con URL propia:

- `/configuracion/clasificaciones-mora`: requiere `administrar_clasificaciones_mora`.
- `/configuracion/tipos-accion`: requiere `administrar_tipos_accion`.

`/configuracion` abre la primera pestaña permitida. El menú aparece si el usuario
tiene cualquiera de esos permisos. Un enlace a una pestaña no permitida lleva
a la primera disponible; si no tiene acceso a ninguna, vuelve a Cartera.
El acceso directo anterior a tipos de acción continúa funcionando.

## Administración de mora

La tabla paginada muestra nombre, PADTIPO, inclusión/exclusión y códigos,
límites de temprana/inicial/tardía, estado y acciones. Incluye clasificaciones
inactivas y heredadas; una regla heredada incompleta se identifica como pendiente.

El panel lateral permite:

- Agregar nuevas clasificaciones con PADTIPO y códigos libres.
- Editar nombre, descripción, regla, códigos y perfil.
- Usar rangos generales o definir los dos límites propios. Los inicios de
  inicial/tardía se calculan automáticamente, sin huecos ni superposiciones.
- Previsualizar los tres rangos en días antes de guardar.
- Modificar la configuración general de respaldo en su propio formulario.

Los códigos se tratan como texto, conservando precisión: admite separadores de
coma, punto y coma y espacios; normaliza ceros iniciales y duplicados. Se admiten
hasta 50 códigos diferentes de 1–20 dígitos, de acuerdo con la API.

La activación/desactivación se realiza desde la fila mediante PATCH con versión.
No elimina clases ni relaciones. Los errores de validación aparecen junto a los
campos y los fallos de carga ofrecen reintento. El listado soporta paginación,
estado vacío y cancelación de respuestas anteriores al navegar.

## Concurrencia y accesibilidad

Al abrir un editor se consulta el detalle actualizado. Los PUT y PATCH envían
su versión. Un 409 conserva la edición, informa el conflicto y permite cargar
explícitamente la versión guardada; no reintenta automáticamente sobrescribiendo
el trabajo de otro usuario. Durante el guardado se bloquean envíos duplicados.

Se agregaron componentes compartidos `Tabs` y `Sheet` siguiendo la composición
shadcn/ui sobre las primitivas Radix ya instaladas. Las pestañas soportan teclado
y los paneles laterales tienen título, descripción, foco contenido y restauración
del foco al cerrar. Los formularios enfocan el primer campo al cargar. Los campos
inválidos se vinculan a sus mensajes mediante atributos accesibles. No se usan
tooltips nativos ni selectores de fecha.

## Verificación

- Compilación TypeScript/Vite aprobada.
- **21 pruebas frontend aprobadas**, incluyendo permisos independientes,
  normalización y precisión de códigos, límites y envío PATCH con versión,
  CSRF y preservación del error 409.
- Lint: cero errores; cinco advertencias preexistentes.
- No requiere migraciones nuevas ni dependencias adicionales.

No se realizó una verificación visual automatizada en navegador en esta entrega.
El recorrido funcional para la revisión es Configuración → Clasificaciones de
mora → Nueva clasificación → Guardar → Editar → Desactivar/Activar, seguido de
la comprobación de sus efectos en Cartera.
