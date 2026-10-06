# Estructura de carpetas recomendada

**Sistema de Gestión de Morosidad — Intendencia de San José**

Este documento describe la organización del código que implementa la
[arquitectura del sistema](arquitectura.md). Las carpetas base ya existen en el
repositorio (`back/`, `front/`, `infra/` y los archivos de Docker Compose); las
carpetas por funcionalidad se crean a medida que las necesiten las
funcionalidades de cada iteración.

El equipo está integrado por tres desarrolladores que trabajan tanto en el
backend como en el frontend. Por eso las carpetas agrupan responsabilidades y
funcionalidades, no personas, equipos ni iteraciones. Cada iteración puede
modificar ambas aplicaciones y sus pruebas.

## Vista general

```text
sistema-mora-isj/
├── back/                              # Una aplicación Laravel
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/
│   │   │   ├── Requests/
│   │   │   └── Resources/
│   │   ├── Models/
│   │   ├── Policies/
│   │   ├── Services/
│   │   ├── Integrations/
│   │   ├── Jobs/
│   │   └── Events/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   │   ├── migrations/
│   │   ├── factories/
│   │   └── seeders/
│   ├── routes/
│   ├── storage/
│   ├── tests/
│   │   ├── Feature/
│   │   └── Unit/
│   └── ...                             # Otros archivos estándar de Laravel
├── front/                             # SPA React + TypeScript
│   ├── public/
│   └── src/
│       ├── app/
│       ├── features/
│       │   └── cartera/               # Ejemplo de funcionalidad futura
│       │       ├── api/
│       │       ├── components/
│       │       ├── pages/
│       │       └── types/
│       ├── components/ui/
│       ├── shared/
│       └── styles/
├── infra/
│   ├── nginx/                         # Configuración y imagen del proxy
│   └── php/                           # Imagen y entrypoint de los procesos Laravel
├── docs/                              # Documentación existente
├── compose.yaml                       # Servicios del ambiente de desarrollo
└── compose.prod.yaml                  # Servicios del despliegue
```

Las carpetas de cada funcionalidad y los archivos de configuración concretos
se incorporarán cuando se cree cada aplicación. El árbol no constituye un
listado exhaustivo de los archivos generados por Laravel o por las herramientas
de construcción del frontend.

## Backend: `back/`

Se mantiene la estructura convencional de Laravel para que cualquier
integrante encuentre los puntos de entrada, la persistencia y las pruebas sin
aprender una organización paralela. El backend es un **monolito modular**:
las funcionalidades comparten una aplicación y una API, aunque separen sus
responsabilidades en el código.

| Ubicación | Responsabilidad y motivo |
| --- | --- |
| `app/Http/Controllers/Api/` | Recibir solicitudes HTTP y delegar operaciones; mantener los controladores pequeños. |
| `app/Http/Requests/` | Validar las entradas en el servidor, independientemente de las validaciones de la interfaz. |
| `app/Http/Resources/` | Definir las respuestas JSON y limitar los campos expuestos a la SPA. |
| `app/Models/` | Representar los datos persistidos con Eloquent; no copiar aquí automáticamente todas las clases del diagrama de dominio. |
| `app/Policies/` | Centralizar las decisiones de acceso a recursos; el frontend no reemplaza la autorización del servidor. |
| `app/Services/` | Agrupar casos de uso y reglas por funcionalidad, por ejemplo `Cartera/` o `Gestiones/`, cuando se implementen. Evita acumular lógica de negocio en controladores. |
| `app/Integrations/` | Aislar los clientes y adaptadores externos. `Institucional/` podrá contener el acceso y la normalización de GeoPagos/GeoPat sin propagar sus formatos al resto del sistema. |
| `app/Jobs/` | Ejecutar trabajo asíncrono, como sincronizaciones, mediante el worker de colas. Un job coordina la operación y reutiliza los servicios correspondientes. |
| `app/Events/` | Representar eventos que otras partes del sistema necesitan conocer, incluidos los publicados por Reverb. |
| `database/migrations/`, `factories/`, `seeders/` | Versionar el esquema y preparar datos de desarrollo o prueba sin confundirlos con información institucional real. |
| `routes/` | Declarar las rutas de API, autorización de canales y tareas programadas según la configuración de Laravel. |
| `tests/Feature/`, `tests/Unit/` | Verificar flujos HTTP/integraciones y reglas aisladas, respectivamente. |
| `bootstrap/`, `config/`, `storage/` | Conservar la inicialización, configuración y almacenamiento propios de Laravel. |

Los servicios `api`, `worker`, `scheduler` y `reverb` del despliegue **usan el
mismo código de `back/`**. Son procesos distintos definidos en Compose, no
cuatro aplicaciones ni cuatro árboles de código. La definición de permisos,
colas, eventos y rutas debe respetar la [arquitectura](arquitectura.md) y las
[definiciones pendientes](../definiciones-pendientes.md) de cada funcionalidad.

## Frontend: `front/`

La SPA se implementará en **React con TypeScript**. Se agrupa por funcionalidad
para que las pantallas, componentes y acceso a datos relacionados puedan
evolucionar juntos en una iteración.

| Ubicación | Responsabilidad y motivo |
| --- | --- |
| `public/` | Recursos públicos que no requieren procesamiento por el código de la aplicación. |
| `src/app/` | Inicio de la SPA, navegación y proveedores globales; evita repetir configuración en cada pantalla. |
| `src/features/<funcionalidad>/` | Código propio de una capacidad. Puede contener `api/`, `components/`, `pages/` y `types/` cuando esas divisiones aporten claridad. |
| `src/components/ui/` | Componentes base de shadcn/ui, compartidos entre funcionalidades. |
| `src/shared/` | Infraestructura y piezas efectivamente reutilizadas, como el cliente HTTP, la conexión con Laravel Echo o componentes comunes. |
| `src/styles/` | Estilos globales y configuración visual compartida; los estilos específicos permanecen cerca de la funcionalidad. |

Los tipos TypeScript de `front/` describen el contrato que la SPA consume de
**nuestra API Laravel**. Los formatos de la API institucional se interpretan
en `back/app/Integrations/`, sin trasladar credenciales ni respuestas externas
crudas al navegador. Un evento WebSocket permite actualizar o volver a
consultar la vista; el estado persistente se recupera por REST, también después
de una reconexión.

## Infraestructura y documentación

| Ubicación | Responsabilidad y motivo |
| --- | --- |
| `compose.yaml` | Declarar los servicios de desarrollo: `proxy`, `front` (Vite con recarga en caliente), `api`, `worker`, `scheduler`, `reverb` y `db`. |
| `compose.prod.yaml` | Declarar los mismos servicios para el despliegue, sin `front`: la imagen de Nginx incorpora la SPA compilada. |
| `infra/nginx/` | Configurar el punto de entrada de la SPA, `/api` y WebSocket (`dev.conf` y `prod.conf`), y construir la imagen de producción con el build de React. |
| `infra/php/` | Construir la imagen que comparten `api`, `worker`, `scheduler` y `reverb`, y su script de arranque. |
| `docs/` | Mantener arquitectura, fuentes, modelos y decisiones, sin mezclarlos con los proyectos ejecutables. |

Los ejemplos de variables de entorno podrán residir junto a la aplicación o
la configuración que describan. Las credenciales y los datos reales no se
versionan.

## Reglas para crecer por iteraciones

1. Crear carpetas por funcionalidad **al implementar esa capacidad**, sin
   generar estructuras vacías para todo el modelo de dominio.
2. En una funcionalidad que atraviesa las dos aplicaciones, ubicar cada parte
   en su lugar: por ejemplo, consultas y reglas en `back/` y pantallas y tipos
   de presentación en `front/src/features/cartera/`. Las pruebas acompañan al
   código que verifican.
3. Mover algo a `shared/` o a un servicio transversal cuando exista una
   reutilización real; no convertir esas carpetas en destinos genéricos de
   código sin ubicación clara.
4. No crear carpetas por desarrollador ni por número de iteración: la historia
   de cada entrega se conserva en el seguimiento del proyecto y el control de
   versiones, mientras el código permanece organizado por responsabilidad.
5. Antes de fijar modelos, contratos o automatizaciones afectados por datos
   aún no disponibles, revisar los IDs aplicables del
   [registro central](../definiciones-pendientes.md). La API institucional
   entrega deuda agregada por padrón; esta estructura no implica que ya existan
   facturas individuales, convenios detallados o reglas de conciliación
   confirmadas.
