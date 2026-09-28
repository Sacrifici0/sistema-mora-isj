# Arquitectura del sistema

**Sistema de Gestion de Morosidad — Intendencia de San Jose de Mayo**
*Proyecto Fin de Carrera 2026 · Tecnologo en Informatica*

Este documento fija las decisiones de arquitectura y el stack tecnologico del sistema.
A diferencia del relevamiento, **no es una propuesta abierta**: las tecnologias listadas
aqui estan decididas por el equipo de desarrollo. Lo que sigue pendiente de confirmacion
con la Intendencia esta marcado explicitamente en la seccion final.

## 1. Estilo arquitectonico

Aplicacion web de **tres capas desplegada como un conjunto de contenedores Docker**:

1. **Cliente web (SPA)** — interfaz de usuario ejecutada en el navegador del gestor.
2. **API de aplicacion** — servicio HTTP/REST que concentra toda la logica de negocio:
   segmentacion por rango de mora, registro de acciones, revision, auditoria y
   sincronizacion con la API institucional.
3. **Base de datos relacional** — unico almacen persistente del sistema.

No hay microservicios: el backend es un **monolito modular** expuesto como una sola API.
La decision responde al tamano del sistema, al tamano del equipo y a que el mantenimiento
posterior queda a cargo de la Intendencia, donde una unica unidad desplegable es mas
simple de operar que un conjunto de servicios distribuidos.

## 2. Stack tecnologico (decidido)

| Capa | Tecnologia | Justificacion |
| :--- | :--- | :--- |
| Frontend | **React** (SPA) | Componentizacion de las vistas de cartera, filtros y detalle de deuda; ecosistema maduro y ampliamente conocido. |
| Componentes de UI | **shadcn/ui** sobre **Tailwind CSS** | Componentes accesibles que se copian al proyecto (no es una dependencia opaca), lo que permite ajustar la interfaz a la identidad de la Intendencia sin pelear con el tema de una libreria. Tailwind mantiene el estilo consistente entre pantallas. |
| Backend / API | **Laravel** (PHP), API REST en formato JSON | Framework con ORM (Eloquent), migraciones, validacion, colas, tareas programadas y control de acceso por roles ya resueltos: cubre de fabrica los requerimientos transversales del sistema (auditoria, permisos, jobs de sincronizacion). |
| Base de datos | **PostgreSQL** | Motor relacional con integridad referencial y transacciones, necesario para la trazabilidad legal de las gestiones y para el modelo de cartera/deuda/factura. |
| Empaquetado y despliegue | **Docker** y **Docker Compose** | Un contenedor por componente; el mismo descriptor sirve en desarrollo y en el servidor de la Intendencia. |

Componentes adicionales del despliegue:

- **Servidor web / reverse proxy** dentro del compose, que publica la SPA estatica y
  enruta `/api` hacia el contenedor de la API.
- **Planificador de tareas** de Laravel (scheduler y colas) para la sincronizacion
  periodica con la API institucional y la actualizacion de facturas pagadas.

Tecnologias que **no** forman parte del sistema: no hay base de datos geoespacial, ni
motor de aprendizaje automatico, ni almacenamiento de objetos, ni cache distribuida, ni
orquestador de contenedores. La analitica de efectividad de canales se resuelve con
consultas SQL sobre PostgreSQL desde la propia API.

## 3. Componentes y responsabilidades

| Componente | Contenedor | Responsabilidad | Expone | Depende de |
| :--- | :--- | :--- | :--- | :--- |
| Cliente web | `web` (build estatico servido por el proxy) | Vistas de cartera, filtros, detalle de deuda, registro de acciones, revision y reportes | — | API de aplicacion |
| API de aplicacion | `api` (PHP-FPM / Laravel) | Logica de negocio, autenticacion y autorizacion por rol, auditoria, sincronizacion | API REST JSON bajo `/api` | PostgreSQL, API institucional |
| Base de datos | `db` (PostgreSQL) | Persistencia de cartera, deudas, facturas, contactos, acciones, revisiones, configuracion y auditoria | Puerto PostgreSQL, solo en la red interna del compose | — |
| Proxy / servidor web | `proxy` | Publicacion HTTPS, archivos estaticos, enrutamiento a la API | HTTP/HTTPS a la red de la Intendencia | Cliente web, API |
| Trabajos programados | proceso del contenedor `api` | Sincronizacion de cartera y de facturas pagadas segun la frecuencia configurada | — | API institucional, PostgreSQL |

## 4. Comunicaciones

| Origen | Destino | Protocolo | Formato | Autenticacion | Frecuencia |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Navegador | Proxy | HTTPS | HTML/JS/CSS y JSON | Sesion del usuario del sistema | A demanda |
| Proxy | API (`api`) | HTTP en la red interna del compose | JSON | — (red interna, no expuesta) | A demanda |
| API | PostgreSQL (`db`) | Protocolo PostgreSQL en la red interna | — | Usuario y clave de base, por variables de entorno | A demanda |
| API (trabajos programados) | API institucional UTEC GeoPagos / GeoPat | HTTPS `GET` | JSON | HTTP Basic, credenciales entregadas por la IMSJ | Periodica, frecuencia configurable (pendiente de acordar) |

El sistema **solo consume** la API institucional; no escribe en los sistemas de origen.
El detalle de endpoints, parametros y respuestas esta en
[api-institucional.md](api-institucional.md).

## 5. Despliegue

- **On-premise, sobre la infraestructura de la Intendencia.** No hay componentes en la
  nube: el sistema corre en el mismo entorno de servidores que el resto de los sistemas
  de la IMSJ, que es donde tambien esta la red desde la que se alcanza la API
  institucional.
- **Despliegue local via Docker Compose.** La entrega es el repositorio mas el archivo de
  compose y las variables de entorno; el arranque del sistema completo es un unico
  comando en el servidor destino.
- **Ambientes:** desarrollo local (el mismo compose en las maquinas del equipo) y
  produccion en el servidor de la Intendencia. Un ambiente intermedio de pruebas queda
  sujeto a que la Intendencia disponga un servidor adicional.
- **Persistencia:** el directorio de datos de PostgreSQL se monta como volumen del host,
  de modo que los datos sobreviven a la recreacion de los contenedores. El respaldo se
  hace sobre ese volumen, con la politica de respaldos de la Intendencia.
- **Escalabilidad:** el dimensionamiento esperado es una cartera municipal gestionada por
  un equipo reducido de usuarios internos, por lo que la capacidad se resuelve
  verticalmente (recursos del servidor). El uso de contenedores deja abierta la
  posibilidad de correr varias instancias de la API detras del proxy si el volumen lo
  exigiera.

## 6. Modelo de datos

El modelo de dominio que implementa la base PostgreSQL esta en
[modelo-dominio.md](modelo-dominio.md) (exportado de `uml.drawio.xml`). Los diagramas de
secuencia del sistema, uno por caso de uso, estan en `dss.drawio.xml` y se corresponden
con [casos-de-uso.md](casos-de-uso.md).

## 7. Supuestos y pendientes

- **Supuesto:** la Intendencia puede ejecutar contenedores Docker en sus servidores. Hay
  que confirmarlo con el area de infraestructura, junto con el sistema operativo del
  servidor destino.
- **Supuesto:** la publicacion del sistema se hace sobre la red interna de la Intendencia,
  sin exposicion a Internet. Si hiciera falta acceso externo, cambia la configuracion del
  proxy y el alcance de los controles de seguridad.
- **Pendiente:** frecuencia acordada de sincronizacion con la API institucional.
- **Pendiente:** integracion con el sistema de usuarios de la Intendencia (LDAP, AD u
  otro). Mientras no se defina, el sistema administra sus propios usuarios, roles y
  permisos segun el modelo de dominio.
- **Pendiente:** proveedor de los canales de notificacion (SMS, WhatsApp, correo). El
  sistema registra la accion y el canal; el medio concreto de envio depende de lo que
  contrate la Intendencia.
- **Pendiente:** certificado y nombre de dominio interno para la publicacion HTTPS.
- **Pendiente:** quien asume el mantenimiento y la operacion del despliegue una vez
  entregado el sistema.
