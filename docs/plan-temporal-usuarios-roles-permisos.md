# Plan temporal: administración de usuarios, roles y permisos

## Propósito y ciclo de vida

Documento de trabajo para implementar la parte de seguridad del Sprint 5 (GM-40, GM-41 y GM-42), ampliada con administración de usuarios y una matriz editable de permisos.

**Este documento es temporal. Al completar y verificar toda la implementación, debe eliminarse del repositorio.** No trasladar el plan ni su historial de ejecución a otro documento. Si una decisión afecta documentación vigente de uso o arquitectura, actualizar únicamente esa documentación con el comportamiento final.

Actualizar las casillas conforme se complete y verifique cada iteración. Luego se retomarán las tareas pendientes de resultados y trazabilidad del Sprint 4.

## Alcance acordado

- Dos pestañas dentro de Configuración: **Usuarios** y **Roles y permisos**.
- Acceso exclusivo a usuarios que tengan el rol Administrador, tanto en la interfaz como en rutas y API. Los demás roles no podrán recibir estas capacidades mediante la matriz.
- Usuarios con nombre, correo único, estado y uno o más roles. Los permisos efectivos son la unión de los permisos de sus roles.
- Cuatro roles existentes: Administrador, Analista, Notificador y Aprobador. No se incluye crear ni eliminar roles.
- Alta con contraseña temporal asignada por el administrador. Cambio obligatorio antes de acceder al sistema.
- Contraseñas de al menos 12 caracteres para altas, restablecimientos y cambios nuevos.
- El administrador puede editar usuarios y sus roles, restablecer contraseñas, desactivar y reactivar cuentas.
- Restablecer una contraseña invalida las sesiones previas y obliga a cambiar la nueva contraseña temporal.
- Desactivar una cuenta bloquea también sus sesiones abiertas. Reactivarla conserva sus roles e historial.
- Un administrador no puede desactivarse ni quitarse su propio rol Administrador. Debe conservarse al menos un administrador activo.
- La matriz permite editar permisos de Analista, Notificador y Aprobador. Los permisos del Administrador están protegidos.
- Cambios de roles y permisos efectivos también durante sesiones abiertas, sin depender de un nuevo inicio de sesión.
- Auditoría de altas, modificaciones, cambios de roles y permisos, restablecimientos y cambios de estado. Nunca registrar contraseñas.
- Usuarios existentes de los seeders conservan sus credenciales y comportamiento actual. No imponerles retroactivamente el cambio obligatorio ni restablecer sus contraseñas.
- Los seeders deben inicializar datos sin sobrescribir asignaciones que ya existan.

## Punto de partida revisado

- Existen tablas y modelos de usuarios, roles, permisos y sus relaciones múltiples.
- El backend usa el Gate de Laravel y middleware `can:<permiso>` en las rutas de negocio.
- `/login` y `/me` devuelven roles y permisos; el frontend dispone de `puede()`.
- Hay restricciones parciales en navegación, configuración, cartera y sincronización.
- Falta uniformar la comprobación de cuenta activa y los controles visuales, especialmente en gestiones y acceso a Cartera.
- No existen todavía las pantallas ni las rutas API de administración acordadas.
- `AuthSeeder` usa `sync` para permisos de roles y roles de usuarios de prueba: debe dejar de sobrescribir asignaciones existentes.
- Hay pruebas de permisos por módulo; su existencia no implica que se hayan ejecutado durante este análisis.

## Iteraciones

### 1. Base de datos y configuración inicial

- [x] Revisar migraciones, modelos, seeders y documentación de seguridad vigente antes de modificar la estructura.
- [x] Incorporar el indicador de cambio obligatorio de contraseña, preservando el acceso de las cuentas existentes.
- [x] Reutilizar las relaciones de usuarios, roles y permisos existentes.
- [x] Definir el catálogo editable y las capacidades administrativas protegidas.
- [x] Ajustar el seeder para inicializar datos sin reemplazar asignaciones existentes.
- [x] Verificar instalación nueva y repetición del seeder después de modificar asignaciones.

Implementado: `users.debe_cambiar_password` (booleano, inicialmente falso), catálogo central `CatalogoPermisos` y autorización exclusiva por rol Administrador para `administrar_usuarios` y `administrar_roles_permisos`. El seeder conserva asignaciones existentes, incluso roles sin permisos; únicamente incorpora al Administrador las dos nuevas capacidades protegidas sin retirar sus permisos anteriores. El catálogo conserva las claves históricas; catalogar un permiso no implementa la funcionalidad correspondiente.

Verificación: suite completa del backend aprobada (211 pruebas, 1457 aserciones), incluyendo cuatro pruebas nuevas de inicialización, repetición, conservación de cuentas y exclusividad administrativa. Migración verificada en pruebas y aplicada en desarrollo junto con la iteración 2.

**Criterio de cierre:** estructura preparada y seeders que conservan la configuración administrada.

### 2. Seguridad de sesiones y cambio de contraseña

- [x] Bloquear globalmente cuentas desactivadas.
- [x] Restringir cuentas con contraseña temporal al cambio de contraseña, consulta mínima de sesión necesaria y cierre de sesión.
- [x] Implementar el cambio de contraseña con confirmación y mínimo de 12 caracteres.
- [x] Crear la pantalla obligatoria previa al acceso normal al sistema.
- [x] Implementar invalidación de sesiones para restablecimiento y desactivación según el mecanismo de sesión existente.
- [x] Preparar la actualización de roles y permisos durante sesiones abiertas.
- [x] Probar intentos directos contra la API con contraseña temporal y cuentas desactivadas.

Implementado: middleware `VerificarCuenta` en la API autenticada y autorización del canal privado; `PUT /api/me/password`; pantalla `/cambiar-contrasena`; servicio interno `SeguridadCuenta` para cambio, restablecimiento y desactivación con auditoría transaccional. Las operaciones administrativas se conectarán con sus endpoints y protecciones de administradores en la iteración 3.

La revocación incrementa `users.version_sesion`, rota el token de «recordarme» y elimina tokens personales. La sesión actual se renueva al cambiar la contraseña; las anteriores se rechazan en su siguiente petición incluso después de reactivar una cuenta. La autorización del backend consulta los permisos vigentes; la interfaz refresca `/me` cada 30 segundos mientras está visible, al recuperar el foco y ante errores de permisos. Esta actualización visual es periódica, no una notificación instantánea por WebSocket.

Verificación: 217 pruebas del backend aprobadas (1503 aserciones); 22 pruebas del frontend aprobadas; compilación del frontend y formato PHP correctos. Lint sin errores, con siete advertencias preexistentes. Migraciones de las iteraciones 1 y 2 aplicadas en desarrollo. La pantalla tiene verificación de compilación; queda la revisión visual integral de la iteración 7.

**Criterio de cierre:** las restricciones son efectivas en el servidor y el usuario puede completar el cambio obligatorio.

### 3. Administración de usuarios: backend

- [x] Crear endpoints exclusivos para administradores para listar y consultar usuarios.
- [x] Implementar alta con contraseña temporal y uno o más roles.
- [x] Implementar edición de nombre, correo y roles.
- [x] Implementar desactivación, reactivación y restablecimiento de contraseña.
- [x] Validar correo único, roles existentes y al menos un rol.
- [x] Proteger la cuenta propia del administrador y la permanencia de un administrador activo, incluyendo modificaciones concurrentes.
- [x] Registrar cambios en auditoría sin secretos.
- [x] Verificar accesos permitidos, denegados y reglas de negocio mediante pruebas del backend.

Contrato disponible para la iteración 4 (prefijo `/api/configuracion/usuarios`):

| Método y ruta | Entrada / resultado |
| --- | --- |
| `GET /` | Lista paginada; filtros `q`, `estado`, `rol_id`, `page`, `per_page` (máximo 100). |
| `GET /roles` | Catálogo de los cuatro roles asignables, con identificador, nombre y descripción. |
| `GET /{id}` | Detalle del usuario. |
| `POST /` | `nombre`, `email`, `password`, `roles` (lista de identificadores); crea cuenta activa con cambio obligatorio y responde 201. |
| `PUT /{id}` | `nombre`, `email`, `roles`; conserva contraseña y estado. |
| `PATCH /{id}/estado` | `estado`: `activo` o `inactivo`. |
| `PUT /{id}/password` | `password`: nueva contraseña temporal; revoca sesiones y exige cambio. |

Las respuestas usan `data`; la lista incluye `links` y `meta`. El usuario expone `id`, `nombre`, `email`, `estado`, `debe_cambiar_password`, `ultimo_acceso` y `roles` (`id`, `nombre`). Nunca expone contraseñas, tokens ni versión de sesión. Los correos nuevos se normalizan a minúsculas y la unicidad se comprueba sin distinguir mayúsculas. No hay eliminación física.

Las escrituras se serializan con un bloqueo transaccional de la fila del rol Administrador y revalidan al actor después de adquirirlo. La auditoría participa en la misma transacción: sus fallos revierten altas, roles y revocación de credenciales. Las operaciones repetidas sin cambios no duplican auditoría ni revocaciones de estado.

Verificación: suite completa del backend aprobada (227 pruebas, 1604 aserciones), con diez pruebas nuevas de API y concurrencia. Incluye bloqueo comprobado desde una segunda conexión real a PostgreSQL, actor con permisos revocados, protecciones de cuenta propia y rollback ante fallos de auditoría. Formato PHP y comprobación de diff correctos.

**Criterio de cierre:** ciclo de administración funcional y protegido desde la API.

### 4. Pestaña Usuarios

- [x] Integrar la pestaña en Configuración solo para administradores.
- [x] Incorporar listado, búsqueda y filtros por estado y rol.
- [x] Implementar alta y edición con selección múltiple de roles.
- [x] Incorporar restablecimiento de contraseña, desactivación y reactivación.
- [x] Mostrar validaciones y confirmaciones claras en español, respetando componentes y patrones existentes.
- [x] Verificar los recorridos de administración y las restricciones de acceso directo.

Implementado en `/configuracion/usuarios`: listado paginado con búsqueda por nombre/correo, filtros y estados de carga/error/vacío. Paneles laterales reutilizan Sheet, campos y controles existentes; recuperan los datos actuales al abrir, evitan envíos duplicados y restauran el foco al cerrar. Las contraseñas temporales requieren confirmación; la edición normal no envía contraseña. Las acciones de estado explican sus consecuencias y requieren confirmación explícita. La cuenta propia tiene desactivación bloqueada y rol Administrador no removible. Restablecer la contraseña propia cierra la sesión; editar el perfil propio solicita su actualización.

La pestaña depende del rol Administrador, no del permiso nominal; el acceso directo de otros roles muestra «Acceso denegado». Configuración permanece accesible para administradores aunque no tengan permisos de las otras pestañas.

Verificación: compilación correcta; 23 pruebas del frontend aprobadas; lint sin errores y con las siete advertencias preexistentes. Prueba de navegador Edge/Playwright con API simulada: alta multirrol, confirmación de contraseña, edición sin enviar contraseña, restablecimiento, desactivación/reactivación, protección de cuenta propia, panel de 390 px y acceso directo denegado. Sin errores de ejecución del navegador. La validación integral contra la API real queda en la iteración 7.

**Criterio de cierre:** el administrador puede gestionar cuentas desde la interfaz.

### 5. Pestaña Roles y permisos

- [x] Exponer la matriz actual mediante API exclusiva para administradores.
- [x] Permitir editar permisos de Analista, Notificador y Aprobador con guardado explícito.
- [x] Proteger permisos del Administrador e impedir conceder administración de usuarios y roles a otros perfiles desde la API.
- [x] Incorporar la matriz en Configuración, con filas de permisos y columnas de roles.
- [x] Registrar cambios en auditoría.
- [x] Aplicar la unión de permisos de todos los roles y actualizar sesiones abiertas.
- [x] Probar concesión y revocación de permisos, incluyendo usuarios con varios roles.

Implementado en `/configuracion/roles-permisos`, con API `GET` y `PUT /api/configuracion/roles-permisos`. La respuesta `data` contiene `version`, `roles` y `permisos`. El guardado recibe la versión consultada y los tres roles editables (`id`, lista de nombres de permisos); permite listas vacías y rechaza roles protegidos, repetidos, ausentes y permisos no editables.

La versión es una huella del contenido y catálogo de la matriz. Lectura y escritura comparten el bloqueo administrativo de UsuariosService; una versión obsoleta devuelve 409 sin escribir. La auditoría se registra por rol modificado en la misma transacción; un guardado sin cambios no genera registros adicionales. El frontend ofrece guardado y descarte explícitos; ante conflicto conserva el borrador y exige cargar el estado vigente antes de volver a guardar. Las celdas protegidas se muestran como valores de solo lectura.

Los cambios son efectivos en la siguiente autorización de la API. La interfaz usa la actualización de perfil de la iteración 2 (cada 30 segundos mientras está visible y al recuperar el foco); no requiere cerrar sesión. El catálogo mantiene los permisos históricos, incluso aquellos cuya funcionalidad se completará en otros módulos.

Verificación: 233 pruebas del backend aprobadas (1653 aserciones), 24 del frontend, compilación y formato PHP correctos; lint sin errores y con las siete advertencias preexistentes. Prueba Edge/Playwright con API simulada: edición, guardado, descarte, celdas protegidas, recuperación de conflicto 409, vista móvil y rechazo de acceso directo sin rol Administrador. Las pruebas del backend cubren unión de roles, revocación, rollback de auditoría y persistencia al repetir AuthSeeder.

**Criterio de cierre:** matriz editable y permisos efectivos coherentes con lo guardado.

### 6. Unificación de autorizaciones en la interfaz

- [x] Revisar menús, rutas y botones con una lógica de autorización consistente.
- [x] Completar controles de Cartera, contribuyentes y gestiones.
- [x] Restringir editar, validar y observar gestiones según permisos efectivos.
- [x] Incorporar una vista de acceso denegado para rutas sin autorización.
- [x] Resolver el destino inicial cuando el usuario no pueda acceder a Cartera.
- [x] Comprobar correspondencia entre restricciones visuales y autorización del backend.

Implementado: `puedeAcceder` centraliza el acceso a secciones y pestañas para rutas y menú; `destinoInicial` selecciona la primera sección habilitada. Las rutas prohibidas muestran «Acceso denegado» sin montar la pantalla ni consultar sus datos. Las cuentas sin secciones disponibles acceden a «Sin accesos asignados», con cierre de sesión. La página no encontrada también utiliza el destino autorizado.

Los controles de edición y revisión de gestiones dependen de `registrar_acciones` y `validar_acciones`, respectivamente; los subpaneles abiertos dejan de mostrarse al actualizarse el perfil y perder el permiso. El panel de nueva gestión en Cartera también depende de su permiso. El perfil de autenticación expone capacidades administrativas efectivas según el rol Administrador, sin confiar en asignaciones nominales de permisos protegidos a otros roles.

Verificación: 236 pruebas del backend aprobadas (1667 aserciones), 26 del frontend, compilación y formato PHP correctos; lint sin errores y con siete advertencias preexistentes. Prueba Edge/Playwright con API simulada aprobada: inicio sin accesos, inicio con solo auditoría, menú filtrado, acceso directo bloqueado sin consultar datos y revocación de permisos con el panel de observación abierto. Las pruebas del backend verifican rechazo de mutaciones directas, revocación en la siguiente petición y coherencia del perfil administrativo. La integración de navegador con API real queda para la iteración 7.

**Criterio de cierre:** navegación y operaciones visibles coinciden con los permisos actuales del usuario.

### 7. Validación integral y cierre

- [ ] Verificar alta → ingreso → cambio obligatorio → acceso normal.
- [ ] Verificar restablecimiento con una sesión abierta y rechazo de credenciales anteriores.
- [ ] Verificar desactivación y reactivación, conservando historial y roles.
- [ ] Verificar combinación de roles y retiro de uno de ellos.
- [ ] Verificar modificación de la matriz con usuarios conectados.
- [ ] Verificar accesos directos no autorizados en rutas y API.
- [ ] Verificar protecciones de administradores y registros de auditoría.
- [ ] Verificar que ejecutar nuevamente el seeder conserva las modificaciones.
- [ ] Ejecutar las pruebas y comprobaciones de calidad pertinentes del backend y frontend.
- [ ] Actualizar solo la documentación permanente afectada con el comportamiento final.
- [ ] **Eliminar `docs/plan-temporal-usuarios-roles-permisos.md` al completar todos los puntos anteriores. No conservar una copia del plan.**

**Criterio de cierre:** funcionalidad verificada, documentación vigente ajustada y este documento temporal eliminado.
