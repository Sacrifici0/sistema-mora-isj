# Arquitectura del sistema

**Sistema de Gestion de Morosidad — Intendencia de San Jose de Mayo**
*Proyecto Fin de Carrera 2026 · Tecnologo en Informatica*

Este documento fija las decisiones de arquitectura y el stack tecnologico del sistema.
A diferencia del relevamiento, **no es una propuesta abierta**: las tecnologias listadas
aqui estan decididas por el equipo de desarrollo. Lo que sigue pendiente de confirmacion
con la Intendencia esta marcado explicitamente en la seccion 7.

**Ultima actualizacion:** 28/09/2026. Se incorporan Nginx, WebSocket con Laravel
Reverb y Echo, y la separacion de procesos de Laravel con colas en PostgreSQL.
Los componentes y diagramas describen el despliegue previsto; su implementacion
en codigo y Docker Compose forma parte del desarrollo posterior.

## 1. Estilo arquitectonico

Aplicacion web de **tres capas desplegada como un conjunto de contenedores Docker**:

1. **Cliente web (SPA)** — interfaz de usuario ejecutada en el navegador del gestor.
2. **Aplicacion** — backend Laravel con API HTTP/REST que concentra la logica de negocio:
   segmentacion por rango de mora, registro de acciones, revision, auditoria y
   sincronizacion con la API institucional.
   Sus procesos de segundo plano ejecutan trabajos y publican eventos en tiempo real.
3. **Base de datos relacional** — almacen persistente de datos de negocio, auditoria
   y colas de trabajos.

No hay microservicios: el backend es un **monolito modular** expuesto como una sola API.
La decision responde al tamano del sistema, al tamano del equipo y a que el mantenimiento
posterior queda a cargo de la Intendencia, donde una unica aplicacion es mas simple
de operar que un conjunto de servicios distribuidos. API, worker, scheduler y Reverb
comparten el codigo y la imagen de Laravel, pero se ejecutan en contenedores separados.
REST atiende consultas y modificaciones; WebSocket distribuye eventos a la interfaz.

## 2. Stack tecnologico (decidido)

| Capa | Tecnologia | Justificacion |
| :--- | :--- | :--- |
| Frontend | **React** (SPA) | Componentizacion de las vistas de cartera, filtros y detalle de deuda; ecosistema maduro y ampliamente conocido. |
| Componentes de UI | **shadcn/ui** sobre **Tailwind CSS** | Componentes accesibles que se copian al proyecto (no es una dependencia opaca), lo que permite ajustar la interfaz a la identidad de la Intendencia sin pelear con el tema de una libreria. Tailwind mantiene el estilo consistente entre pantallas. |
| Backend / API | **Laravel** (PHP), API REST en formato JSON | Framework con ORM (Eloquent), migraciones, validacion, colas, tareas programadas y control de acceso por roles ya resueltos: cubre de fabrica los requerimientos transversales del sistema (auditoria, permisos, jobs de sincronizacion). |
| Servidor web / reverse proxy | **Nginx** | Punto de entrada unico; sirve la SPA, termina TLS, deriva la API a PHP-FPM mediante FastCGI y las conexiones WebSocket a Reverb. |
| Tiempo real | **WebSocket**, **Laravel Reverb** y **Laravel Echo** | Reverb distribuye eventos desde el servidor; Echo integra suscripciones y recepcion en React mediante WSS. |
| Base de datos | **PostgreSQL** | Motor relacional con integridad referencial y transacciones, necesario para la trazabilidad legal de las gestiones y para el modelo de cartera/deuda/factura. |
| Trabajos asincronos | **Laravel Queues** con driver `database` en **PostgreSQL** | Persistencia de trabajos y fallos sin incorporar otro almacen; un worker ejecuta sincronizaciones, envios y broadcasting. |
| Planificacion | **Laravel Scheduler** | Programa sincronizaciones y recordatorios y encola su ejecucion. |
| Empaquetado y despliegue | **Docker** y **Docker Compose** | Un contenedor por componente; el mismo descriptor sirve en desarrollo y en el servidor de la Intendencia. |

El despliegue inicial utiliza una instancia de Reverb y colas en PostgreSQL.
No requiere Redis. Los archivos compilados de React se incorporan a la imagen de
Nginx; el navegador ejecuta la SPA y no hay un contenedor `web` en produccion.

Tecnologias que **no** forman parte del sistema: no hay base de datos geoespacial, ni
motor de aprendizaje automatico, ni almacenamiento de objetos, ni cache distribuida, ni
orquestador de contenedores. La analitica de efectividad de canales se resuelve con
consultas SQL sobre PostgreSQL desde la propia API.

## 3. Componentes y responsabilidades

| Componente | Contenedor | Responsabilidad | Expone | Depende de |
| :--- | :--- | :--- | :--- | :--- |
| Cliente web | No aplica: React + Echo en el navegador | Vistas de cartera, filtros, detalle, gestiones y revisiones; recepcion de eventos y actualizacion de vistas | — | Nginx como acceso a la API y a Reverb |
| Proxy / servidor web | `proxy` (Nginx) | Servir el build de React, terminar HTTPS/WSS, enrutar API y WebSocket | HTTPS/WSS a la red de la Intendencia | API, Reverb, archivos de la SPA |
| API de aplicacion | `api` (PHP-FPM / Laravel) | Logica de negocio, autenticacion, autorizacion por rol y canal, auditoria y encolado de trabajos/eventos | FastCGI interno; API REST JSON bajo `/api` a traves de Nginx | PostgreSQL |
| Worker de colas | `worker` (Laravel `queue:work`) | Consumir trabajos: sincronizar cartera y pagos, enviar recordatorios y publicar eventos en Reverb | — | PostgreSQL, Reverb, API institucional y canales de envio |
| Planificador | `scheduler` (Laravel `schedule:work`) | Encolar trabajos segun la frecuencia configurada | — | PostgreSQL |
| Servidor WebSocket | `reverb` (Laravel `reverb:start`) | Mantener conexiones y distribuir eventos a los canales autorizados | HTTP/WebSocket interno; WSS a traves de Nginx | Configuracion y claves de broadcasting compartidas con Laravel |
| Base de datos | `db` (PostgreSQL) | Persistencia de negocio, auditoria, estado de sincronizaciones, notificaciones internas persistentes y tablas de colas/trabajos fallidos | Protocolo PostgreSQL, solo en la red interna del compose | Volumen persistente |

El scheduler programa y encola; el worker ejecuta. Reverb transporta eventos y no
sustituye las validaciones ni la persistencia de Laravel. Los recordatorios de
WhatsApp son envios a contribuyentes, distintos de los avisos internos por WebSocket.

### 3.1. Diagrama tecnico de contenedores y comunicaciones

Version editable: [arquitectura-tecnica.drawio](arquitectura-tecnica.drawio).
Version vectorial en LaTeX/TikZ:
[arquitectura-tecnica.tex](arquitectura-tecnica.tex), documento independiente en
A3 horizontal, sin imagenes externas.
[Ver el PDF compilado](arquitectura-tecnica.pdf).
Puede compilarse con pdfLaTeX en Overleaf o,
desde `docs/modelado`, con:

```sh
pdflatex -interaction=nonstopmode -halt-on-error arquitectura-tecnica.tex
```

En Windows, el comando requiere una distribucion LaTeX como MiKTeX. Si
PowerShell no reconoce `pdflatex`, instalar MiKTeX para el usuario con
`winget install --id MiKTeX.MiKTeX --exact --source winget --scope user` y volver a
abrir PowerShell (o reiniciar el editor si se usa su terminal integrada) para
cargar el `PATH` actualizado. MiKTeX puede solicitar instalar paquetes faltantes
durante la primera compilacion.

La [vista logica](arquitectura-logica.drawio) complementa esta vista con las
responsabilidades funcionales y las integraciones pendientes.

```mermaid
flowchart LR
    U["Funcionario<br/>Navegador: React + Laravel Echo"]

    subgraph HOST["Servidor de la Intendencia · Docker Compose"]
        subgraph NET["Red interna de contenedores"]
            N["proxy · Nginx<br/>TLS + archivos estaticos de React"]
            A["api · Laravel / PHP-FPM<br/>REST + autorizacion de canales"]
            S["scheduler · Laravel<br/>Programa y encola trabajos"]
            W["worker · Laravel<br/>Sincronizacion, envios y eventos"]
            R["reverb · Laravel Reverb<br/>Conexiones y canales WebSocket"]
            D[("db · PostgreSQL<br/>Base de datos del sistema<br/>Cartera, gestiones, configuracion, auditoria y colas<br/>Almacenamiento persistente mediante volumen Docker")]
        end
    end

    I["API institucional<br/>GeoPagos / SUCIVE · solo lectura"]

    U <-->|"HTTPS: SPA, REST y autorizacion"| N
    U <-->|"WSS: suscripciones y eventos"| N
    N -->|"FastCGI: solicitudes a Laravel"| A
    N <-->|"WS: upgrade HTTP /app"| R
    A -->|"SQL: negocio, auditoria y encolado"| D
    S -->|"SQL: encolado periodico"| D
    W -->|"SQL: consume colas y persiste resultados"| D
    W -->|"HTTP firmado: publica eventos /apps"| R
    W -->|"HTTPS GET + HTTP Basic"| I

    classDef client fill:#dae8fc,stroke:#6c8ebf,color:#183153
    classDef app fill:#d5e8d4,stroke:#82b366,color:#254b29
    classDef storage fill:#e1d5e7,stroke:#9673a6,color:#50345e
    class U,N,I client
    class A,S,W,R app
    class D storage
```

Cada bloque con nombre de servicio (`proxy`, `api`, `scheduler`, `worker`, `reverb`
y `db`) representa un contenedor. Las flechas unidireccionales indican quien inicia
la operacion; las respuestas estan implicitas. Las conexiones WebSocket son
bidireccionales, aunque los cambios de negocio se realizan por REST. La API
institucional esta fuera del compose, sin afirmar su ubicacion fisica.
Solo Nginx publica puertos hacia la red de usuarios.

## 4. Comunicaciones

| Origen | Destino | Protocolo | Formato | Autenticacion | Frecuencia |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Navegador | Nginx (`proxy`) | HTTPS | HTML/JS/CSS y JSON | Recursos publicos de la SPA; identidad de usuario validada por Laravel para operaciones protegidas | A demanda |
| Nginx | Laravel / PHP-FPM (`api`) | FastCGI en la red interna | Parametros y cuerpo de la solicitud; respuesta de Laravel | Laravel valida identidad, rol y alcance de la solicitud original | A demanda |
| Navegador / Echo | Nginx -> Reverb | WSS hasta Nginx; WS en la red interna | Mensajes del protocolo compatible con Pusher usado por Reverb | Suscripciones a canales privados autorizadas por Laravel | Conexion persistente |
| API, scheduler y worker | PostgreSQL (`db`) | Protocolo PostgreSQL en la red interna | SQL / resultados | Credenciales de base inyectadas en el despliegue | A demanda y consumo de colas |
| Worker | Reverb | HTTP interno, API de publicacion `/apps` | Eventos JSON | Solicitudes firmadas con las credenciales de broadcasting del servidor | Al procesar eventos encolados o informar avances persistidos |
| Worker | API institucional UTEC GeoPagos / SUCIVE | HTTPS `GET` | JSON | HTTP Basic, credenciales entregadas por la IMSJ | Periodica, frecuencia configurable (pendiente de acordar) |
| Worker | Proveedor WhatsApp / otros canales | Segun contrato pendiente | Segun proveedor | Credenciales del proveedor, solo en el servidor | Segun reglas de envio |

El sistema **solo consume** la API institucional; no escribe en los sistemas de origen.
El detalle de endpoints, parametros y respuestas esta en
[api-institucional.md](api-institucional.md).

### 4.1. Rutas y punto de entrada

- Nginx sirve la SPA y sus recursos estaticos; las rutas de navegacion de React
  resuelven al `index.html` del build.
- `/api` se deriva al front controller de Laravel en PHP-FPM mediante FastCGI.
  La autorizacion de canales privados se ubicara en `/api/broadcasting/auth`,
  protegida por el mecanismo de autenticacion de usuarios que se implemente.
- `/app` se reserva para el handshake y las conexiones WebSocket de Reverb.
  Nginx reenvia los encabezados `Upgrade` y `Connection` y utiliza HTTP/1.1
  hacia Reverb. Sus timeouts se ajustaran al heartbeat de las conexiones.
- `/apps` es la API interna de publicacion de Reverb, usada directamente por el
  worker; no se publica a traves de Nginx. Las rutas de API y WebSocket se
  resuelven antes que el fallback de la SPA.
- El acceso publicado utiliza HTTPS/WSS. Si se habilita el puerto HTTP, su unica
  funcion sera redirigir a HTTPS. PHP-FPM, Reverb y PostgreSQL no publican puertos
  al host. Las credenciales de la API institucional y el secreto de Reverb nunca
  se incluyen en el build de React; la clave publica de aplicacion de Reverb no
  concede permisos de suscripcion.

### 4.2. Alcance de tiempo real

WebSocket se utilizara para:

1. **Cartera y gestiones:** avisar a los usuarios autorizados cuando se registra
   una gestion o cambia una deuda, para actualizar listados y detalles.
2. **Sincronizaciones:** mostrar progreso, finalizacion y errores de los trabajos.
3. **Avisos internos:** informar nuevas tareas, revisiones y estados de
   notificaciones, segun los flujos funcionales que se confirmen.

Flujo previsto:

1. Echo solicita a Laravel, via HTTPS y Nginx, autorizacion para el canal privado.
   Laravel verifica identidad, rol y acceso al recurso; Reverb valida la
   autorizacion firmada al aceptar la suscripcion.
2. Una operacion REST o un trabajo del worker persiste los cambios y su auditoria
   en PostgreSQL. Los eventos asociados se despachan despues de confirmar la
   transaccion, evitando anunciar cambios revertidos.
3. El worker consume los eventos encolados en PostgreSQL y los publica en Reverb.
4. Reverb los distribuye por Nginx/WSS a los suscriptores autorizados. React
   actualiza o vuelve a consultar por REST la informacion afectada.

Para informar progreso durante un trabajo largo, el propio worker publica el
evento en Reverb al persistir cada avance, sin dejarlo esperando en la misma cola
que esta ocupando. Una falla de esa publicacion se registra y no revierte el
trabajo: el progreso persistido sigue disponible por REST. Los demas eventos
pueden seguir el flujo encolado descrito arriba.

Los eventos contienen identificadores y el estado minimo necesario, respetando
el alcance de cada usuario. No se publican datos de cartera en canales publicos.
La revocacion de acceso debe contemplar tambien las conexiones y suscripciones
activas; autorizar solamente la suscripcion inicial no es suficiente.

WebSocket no es el registro persistente ni garantiza recuperar eventos perdidos.
El estado de los trabajos y los avisos que deban conservarse se guardan en
PostgreSQL. Tras una reconexion, la SPA consulta nuevamente por REST para
recuperar el estado vigente y evita aplicar eventos duplicados o desactualizados.
Si el canal se interrumpe, la interfaz indica la desconexion y permite refrescar
por REST. Los trabajos fallidos quedan registrados y tienen reintentos limitados.

La actualizacion en tiempo real comienza cuando el sistema conoce y procesa un
cambio. La API institucional sigue consultandose periodicamente mediante HTTPS;
no hay WebSocket con GeoPagos/SUCIVE ni conocimiento inmediato de pagos externos.

## 5. Despliegue

- **On-premise, sobre la infraestructura de la Intendencia.** Todos los componentes
  propios, incluido Reverb, se alojan en el servidor institucional. Las integraciones
  externas, como el proveedor de WhatsApp, dependen de sus respectivos contratos.
- **Despliegue local via Docker Compose.** La entrega es el repositorio mas el archivo de
  compose y las variables de entorno; el arranque del sistema completo es un unico
  comando en el servidor destino.
- **Servicios:** `proxy`, `api`, `worker`, `scheduler`, `reverb` y `db`. Los cuatro
  procesos Laravel comparten una imagen versionada y ejecutan comandos distintos.
  El build de React se genera durante la construccion de la imagen de Nginx.
- **Red:** Nginx es el unico punto de entrada desde la red institucional y termina
  TLS para HTTPS y WSS. Las comunicaciones FastCGI, WS y HTTP de publicacion
  permanecen en la red interna del compose; la salida a integraciones se habilita
  desde el worker. Los parametros concretos de red dependen del servidor destino.
- **Ambientes:** desarrollo local (el mismo compose en las maquinas del equipo) y
  produccion en el servidor de la Intendencia. Un ambiente intermedio de pruebas queda
  sujeto a que la Intendencia disponga un servidor adicional.
- **Persistencia:** PostgreSQL utiliza un volumen persistente del host para datos de
  negocio, auditoria y colas, que sobreviven a la recreacion de contenedores. Los
  respaldos deben ser consistentes con PostgreSQL y seguir la politica de la
  Intendencia; se definiran el mecanismo y las pruebas de restauracion.
- **Escalabilidad:** el dimensionamiento esperado es una cartera municipal gestionada por
  un equipo reducido de usuarios internos, por lo que la capacidad se resuelve
  verticalmente (recursos del servidor). Inicialmente hay una instancia de cada
  servicio. Multiplicar instancias de API, workers o Reverb requerira revisar
  sesiones, concurrencia, colas y distribucion de eventos; el escalado horizontal
  de Reverb requeriria infraestructura adicional no incluida en esta decision.

## 6. Modelo de datos

El modelo de dominio que implementa la base PostgreSQL esta en
[modelo-dominio.md](modelo-dominio.md) (exportado de `uml.drawio.xml`). Los diagramas de
secuencia disponibles estan en `dss.drawio.xml` y cubren parcialmente el catalogo de
[casos-de-uso.md](casos-de-uso.md). El modelo contiene supuestos de diseño;
antes de implementarlo se deben revisar sus dependencias funcionales y de datos
en el [registro central](../definiciones-pendientes.md) (`DOC-02`, `DOC-03`).

### Autenticación y administración de accesos

La SPA usa Laravel Sanctum con sesión en cookie del mismo origen y protección CSRF;
no almacena un token de acceso en el navegador. `SESSION_LIFETIME` configura la duración
de la sesión. El origen de la SPA debe estar incluido en los dominios stateful de Sanctum.

`VerificarCuenta` rechaza cuentas inactivas y sesiones cuya `version_sesion` ya no coincide
con la cuenta. Las cuentas con `debe_cambiar_password` solo pueden consultar su perfil,
cambiar contraseña o cerrar sesión. Cambiar contraseña revoca las sesiones anteriores y
renueva la actual; el restablecimiento administrativo exige un nuevo ingreso y cambio
obligatorio. La revocación rota «recordarme» y elimina tokens personales.

Los permisos efectivos son la unión de los roles. El Gate exige el rol Administrador
para `administrar_usuarios` y `administrar_roles_permisos`, incluso si otro rol tiene
asignado nominalmente alguno de esos permisos. Las API `/api/configuracion/usuarios`
y `/api/configuracion/roles-permisos` aplican estas capacidades. La matriz conserva
los cuatro roles existentes y solo permite editar permisos no protegidos de los tres
roles no administrativos; su versión de contenido evita sobrescrituras obsoletas (409).
Los cambios administrativos y su auditoría comparten una transacción y un bloqueo del
rol Administrador; se revalida al actor antes de escribir y se protege la cuenta propia
y la permanencia de un administrador activo.

La navegación y las rutas comparten `puedeAcceder`; los controles dependen del permiso
de cada operación. La SPA refresca `/me` cada 30 segundos mientras está visible, al
recuperar el foco y ante errores de permisos. La API autoriza cada petición con el estado
vigente. La autorización inicial de canales privados también verifica la cuenta;
esto no implica desconexión activa de suscripciones WebSocket ya establecidas (OPS-04).

## 7. Supuestos y pendientes

El estado y las propuestas para estos puntos se siguen en el
[registro central](../definiciones-pendientes.md): `USR-03`, `INT-03`, `NOT-01` a
`NOT-03`, `OPS-01` a `OPS-05`, `SEG-02` y `SEG-03`. Incluye la persistencia de
adjuntos y la recepcion de estados de proveedores, que deben concretarse segun
el incremento. Las decisiones de stack de este documento permanecen adoptadas.

- **Supuesto:** la Intendencia puede ejecutar contenedores Docker en sus servidores. Hay
  que confirmarlo con el area de infraestructura, junto con el sistema operativo del
  servidor destino.
- **Supuesto:** la publicacion del sistema se hace sobre la red interna de la Intendencia,
  sin exposicion a Internet. Si hiciera falta acceso externo, cambia la configuracion del
  proxy y el alcance de los controles de seguridad.
- **Pendiente:** frecuencia acordada de sincronizacion con la API institucional.
- **Pendiente:** integracion con el sistema de usuarios de la Intendencia (LDAP, AD u
  otro). Mientras no se defina, el sistema administra sus propios usuarios, roles y
  permisos mediante el mecanismo local descrito arriba. Quedan por acordar la política
  institucional de expiración, MFA e identidad y la revocación activa de suscripciones
  WebSocket ya establecidas.
- **Pendiente:** proveedor de los canales de notificacion (SMS, WhatsApp, correo). El
  sistema registra la accion y el canal; el medio concreto de envio depende de lo que
  contrate la Intendencia.
- **Pendiente:** certificado y nombre de dominio interno para la publicacion HTTPS.
- **Pendiente:** versiones del stack, capacidad y cantidad de usuarios concurrentes;
  limites de conexiones, heartbeat, timeouts, reintentos y concurrencia del worker.
- **Pendiente:** nombres y alcance definitivo de canales/eventos segun la matriz de
  permisos y los flujos de tareas, revisiones y notificaciones acordados.
- **Pendiente:** quien asume el mantenimiento y la operacion del despliegue una vez
  entregado el sistema.

## 8. Registro de decisiones tecnicas

| Fecha | ID | Decision |
| :--- | :--- | :--- |
| 28/09/2026 | ARQ-01 | Nginx como punto de entrada unico: SPA, HTTPS/WSS, FastCGI hacia PHP-FPM y proxy WebSocket. |
| 28/09/2026 | ARQ-02 | Laravel Reverb + Echo para actualizar cartera/gestiones, progreso de sincronizaciones y avisos internos. Consultas y modificaciones por REST. |
| 28/09/2026 | ARQ-03 | API, worker, scheduler y Reverb en contenedores separados que comparten la imagen Laravel. |
| 28/09/2026 | ARQ-04 | Colas Laravel con driver `database` en PostgreSQL; una instancia inicial de Reverb, sin Redis. |
| 28/09/2026 | ARQ-05 | Vista tecnica de contenedores en Mermaid y draw.io, complementaria a la vista logica. |

Decisiones confirmadas por el equipo durante la revision de arquitectura del
28/09/2026. No sustituyen la confirmacion de infraestructura y operacion con la IMSJ.
