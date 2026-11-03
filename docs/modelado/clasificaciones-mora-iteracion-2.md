# Clasificaciones de mora — Iteración 2: API de administración

## Acceso y despliegue

Todas las rutas requieren sesión Sanctum y el permiso
`administrar_clasificaciones_mora`. La migración incorpora el permiso y lo asigna
al rol ADMINISTRADOR existente sin modificar sus demás permisos. `AuthSeeder`
también lo incorpora para instalaciones nuevas. Los permisos `configurar_rangos`
y `administrar_tipos_accion` por sí solos no habilitan estos endpoints.

```sh
docker compose exec api php artisan migrate
```

Si no se ejecutó la carga de la iteración 1:

```sh
docker compose exec api php artisan db:seed --class=ClasificacionesMoraSeeder
```

## Contrato HTTP

Prefijo `/api/configuracion`:

| Método | Ruta | Resultado |
| --- | --- | --- |
| GET | `/clasificaciones-mora` | Listado paginado, 25 filas; incluye activas, inactivas y heredadas. |
| GET | `/clasificaciones-mora/{id}` | Detalle, versión y configuración específica. |
| POST | `/clasificaciones-mora` | Alta completa; devuelve 201. |
| PUT | `/clasificaciones-mora/{id}` | Edición de regla y perfil en una transacción. |
| PATCH | `/clasificaciones-mora/{id}/estado` | Activación/desactivación lógica. |
| GET | `/mora-general` | Perfil general y versión. |
| PUT | `/mora-general` | Edición del respaldo general. |

Ejemplo de alta:

```json
{
  "nombre": "Nueva clasificación",
  "descripcion": "Descripción opcional",
  "pad_tipo": "NUEVO",
  "modo_codigos": "incluye",
  "codigos": ["9001", "9002"],
  "estado": "activo",
  "configuracion": {"temprana_hasta": 30, "inicial_hasta": 364}
}
```

`modo_codigos` admite `incluye` y `excluye`. Se aceptan hasta 50 códigos de
1–20 dígitos como texto; el modelo normaliza ceros iniciales, orden y duplicados.
PADTIPO admite hasta 30 caracteres, y se normaliza a mayúsculas. La regla completa
debe ser única incluso si la otra clasificación está inactiva.

`configuracion` es obligatorio: un objeto completo define límites propios y
`null` selecciona el respaldo general. Un objeto vacío o incompleto devuelve
422. El respaldo debe existir; si falta, se devuelve 409 y se revierte el alta
o cambio completo. Cambiar el perfil general no sobrescribe perfiles específicos.

Las respuestas individuales usan `data`. Incluyen `version`,
`usa_configuracion_general` y `configuracion`; esta última incluye los límites y
los tres `rangos` derivados, o null si se hereda. El cliente puede consultar el
perfil general para presentar los límites heredados. El listado incluye `meta`
y `links` de paginación, ordenado por nombre e ID.

## Concurrencia y auditoría

Toda edición exige la `version` recibida en la consulta. El servicio bloquea la
fila, vuelve a leerla y compara esa versión antes de escribir. Devuelve **409**
si otra edición ya cambió el contenido. La versión de la clasificación cubre
su regla, estado y perfil específico como un agregado. El perfil general tiene
su propia versión. Guardar sin cambios no incrementa versiones ni crea auditoría.

Ejemplo de cambio de estado:

```json
{"estado": "inactivo", "version": 1}
```

Para editar una clasificación se envía el cuerpo completo del alta más
`version`. `codigo`, IDs, relaciones heredadas y versiones futuras no son
campos editables. Las nuevas clases pueden tener `codigo` nulo; su ID las
identifica. No hay endpoint de eliminación física.

La auditoría registra actor, fecha, valores anteriores y nuevos, incluidos los
límites. Se guarda dentro de la misma transacción: un fallo revierte toda la
operación. La restricción única de base también protege altas concurrentes;
un duplicado de regla se informa como 422.

## Integración pendiente

La API administra los perfiles nuevos. La Cartera todavía consulta el motor
anterior: usar la configuración editable corresponde a la iteración 3, y las
pestañas de Configuración a la iteración 4.

## Pruebas

`ClasificacionesMoraApiTest` cubre permisos, CRUD lógico, versiones obsoletas,
validación, respaldo general, guardados sin cambios, protección de campos
internos y rollback ante fallo de auditoría.

Verificación de esta entrega: **45 pruebas y 349 aserciones aprobadas** al
ejecutar las suites de API de clasificaciones, modelo de configuración,
clasificación, mora actual, tipos de acción y registro de auditoría. Pint
aprobó los archivos nuevos y el seeder modificado. La migración quedó aplicada
en el entorno local de desarrollo.
