<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/img/logo-oscuro.png">
    <img src="docs/img/logo-claro.png" alt="Sistema de Gestión de Morosidad, Intendencia de San José" width="420">
  </picture>
</p>

<p align="center">
  <img alt="React" src="https://img.shields.io/badge/react-%2320232a.svg?style=for-the-badge&logo=react&logoColor=%2361DAFB">
  <img alt="TypeScript" src="https://img.shields.io/badge/typescript-%23007ACC.svg?style=for-the-badge&logo=typescript&logoColor=white">
  <img alt="Vite" src="https://img.shields.io/badge/vite-%23646CFF.svg?style=for-the-badge&logo=vite&logoColor=white">
  <img alt="TailwindCSS" src="https://img.shields.io/badge/tailwindcss-%2338B2AC.svg?style=for-the-badge&logo=tailwind-css&logoColor=white">
  <img alt="shadcn/ui" src="https://img.shields.io/badge/shadcn%2Fui-%23000000.svg?style=for-the-badge&logo=shadcnui&logoColor=white">
  <img alt="Laravel" src="https://img.shields.io/badge/laravel-%23FF2D20.svg?style=for-the-badge&logo=laravel&logoColor=white">
  <img alt="PHP" src="https://img.shields.io/badge/php-%23777BB4.svg?style=for-the-badge&logo=php&logoColor=white">
  <img alt="Postgres" src="https://img.shields.io/badge/postgres-%23316192.svg?style=for-the-badge&logo=postgresql&logoColor=white">
  <img alt="Nginx" src="https://img.shields.io/badge/nginx-%23009639.svg?style=for-the-badge&logo=nginx&logoColor=white">
  <img alt="Docker" src="https://img.shields.io/badge/docker-%230db7ed.svg?style=for-the-badge&logo=docker&logoColor=white">
</p>

Sistema de Gestión de Morosidad para la Intendencia de San José, desarrollado en el marco del
Proyecto Fin de Carrera 2026 del Tecnólogo en Informática (UTEC).

## Módulos

| Módulo | Qué permite | Permiso |
| --- | --- | --- |
| Cartera | Consultar las deudas en mora por segmento, con filtros, resumen y ficha de cada contribuyente. | `ver_cartera` |
| Gestiones | Historial de gestiones con filtros, responsable y revisiones de cada una. | `ver_cartera` |
| Auditoría | Bitácora de solo lectura de quién hizo qué, cuándo y con qué valores antes y después. | `ver_auditoria` |
| Sincronización | Importación de pendientes de Geo Tributo y SUCIVE, con avance por WebSocket. | `ver_sincronizacion` |
| Configuración | Catálogo de tipos de acción y su habilitación por segmento de mora y canal. | `administrar_tipos_accion` |

## Ambiente de desarrollo

Requiere Docker y Docker Compose v2 actualizado (`docker compose version`). En Windows,
iniciar Docker Desktop con contenedores Linux. No es necesario instalar PHP, Composer,
Node ni PostgreSQL en la PC.

```sh
cp .env.example .env
docker compose up -d --build
docker compose exec api php artisan migrate --seed
```

La aplicación queda en <http://localhost:8080>: Nginx sirve la SPA (Vite con recarga en caliente)
y deriva `/api` y `/sanctum` a Laravel y `/app` a Reverb. Para el despliegue con la SPA compilada
dentro de la imagen de Nginx: `docker compose -f compose.prod.yaml up -d --build`.

Cada push a `main` publica las imágenes `ghcr.io/sacrifici0/sistema-mora-isj-api` y
`ghcr.io/sacrifici0/sistema-mora-isj-web` (etiquetas `latest` y el SHA del commit), y cada
tag `v*` agrega la etiqueta de versión (por ejemplo `v1.0.0`). En el servidor solo hacen
falta `compose.prod.yaml`, un `.env` con `APP_KEY` definida y el certificado TLS en
`certs/`. El proxy publica HTTPS en el 443 y en el 80 solo redirige a `https://`. En el `.env`
del servidor van `APP_URL=https://...` y `SESSION_SECURE_COOKIE=true`. Sin un certificado de
la CA institucional, se genera uno autofirmado (los navegadores lo advierten hasta importarlo):

```sh
mkdir -p certs
openssl req -x509 -newkey rsa:2048 -nodes -days 825 -subj "/CN=Sistema de Morosidad IMSJ" \
  -addext "subjectAltName=IP:192.168.0.115,IP:127.0.0.1,DNS:localhost" \
  -addext "basicConstraints=critical,CA:FALSE" -addext "keyUsage=critical,digitalSignature,keyEncipherment" \
  -addext "extendedKeyUsage=serverAuth" -keyout certs/tls.key -out certs/tls.crt
sudo chown 101 certs/tls.key && sudo chmod 600 certs/tls.key   # 101 = usuario nginx de la imagen
```

Los workers se detienen mientras corren las migraciones:

```sh
docker login ghcr.io          # token con read:packages si el paquete es privado
export TAG=v1.1.1             # o el SHA de un commit; sin TAG se usa latest
docker compose -f compose.prod.yaml pull
docker compose -f compose.prod.yaml stop worker worker-institucional scheduler
docker compose -f compose.prod.yaml up -d db api
docker compose -f compose.prod.yaml exec api php artisan migrate --force
docker compose -f compose.prod.yaml up -d
```

Las dependencias PHP se instalan en el volumen `php_vendor`, compartido por los servicios
del backend. Así se evita leer miles de archivos de `vendor` mediante el montaje de
Windows en cada petición. El código sigue montado desde `back` para editarlo normalmente.
Ejecutá Composer dentro de Docker; por ejemplo: `docker compose exec api composer install`.
Una carpeta `back/vendor` previa en la PC no se usa dentro de los contenedores.
Al incorporar este cambio, ejecutá `docker compose up -d --build`: el servicio `init`
prepara el volumen antes de iniciar PHP. La primera instalación requiere descargar las dependencias.

El seeder inicial carga usuarios, roles, permisos y catálogos de configuración. En una
base nueva, la cartera queda vacía hasta que se importan los pendientes desde la API
de la Intendencia. Si ya cargaste datos de demostración, el seeder no los elimina.

Usuarios de demostración que crea el seeder (contraseña inicial `password` en todos):

| Usuario | Rol |
| --- | --- |
| `silvana.pereyra@imsj.gub.uy` | Administrador |
| `martin.cabrera@imsj.gub.uy` | Analista |
| `lorena.bentancor@imsj.gub.uy` | Notificador |
| `gustavo.methol@imsj.gub.uy` | Aprobador |

Son datos de desarrollo: no representan usuarios reales de la Intendencia. La contraseña
indicada corresponde al alta inicial: repetir `AuthSeeder` conserva credenciales, estado,
roles y permisos modificados, incluso roles sin permisos. Las cuentas existentes no
reciben retroactivamente una contraseña temporal ni un cambio obligatorio.

### Administración de accesos

Solo el rol **Administrador** accede a **Configuración → Usuarios** y **Roles y permisos**.
Desde Usuarios podés crear cuentas con uno o más roles, editar nombre/correo/roles,
restablecer contraseñas y desactivar o reactivar cuentas.

- Las altas y los restablecimientos requieren una contraseña temporal de 12 a 128
  caracteres. La persona debe cambiarla antes de acceder a las secciones del sistema.
- Restablecer la contraseña o desactivar la cuenta invalida las sesiones anteriores.
  Reactivar conserva roles e historial, pero exige volver a ingresar.
- No podés desactivar tu propia cuenta ni quitarte Administrador; debe quedar al menos
  un administrador activo.
- Los permisos de varios roles se suman. La matriz permite editar Analista, Notificador
  y Aprobador con guardado explícito. Administrador y las capacidades administrativas
  están protegidos. Ante cambios simultáneos, cargá la matriz actual antes de guardar.
- La API aplica los permisos vigentes en cada petición. La interfaz actualiza el perfil
  cada 30 segundos mientras está visible, al recuperar el foco y ante errores de permisos.
  El inicio usa la primera sección habilitada; sin secciones muestra «Sin accesos asignados».
- Los cambios administrativos quedan auditados sin contraseñas ni tokens.

### Pruebas

```sh
docker compose exec api php artisan test   # backend (PHPUnit)
docker compose exec front npm test         # frontend (node:test)
docker compose exec front npm run test:componentes   # componentes (Vitest + Testing Library)
docker compose exec front npm run lint     # frontend (oxlint)
docker compose exec api php artisan test --group=CAR-04   # un caso de la matriz de testing
```

Las pruebas del backend corren sobre la base `mora_test` de PostgreSQL, que crea
`infra/postgres/init.sql` al inicializar el volumen. Cada caso del plan de
testing está etiquetado con su ID (`#[Group('AUTH-01')]`, etc.); la matriz de
ejecución está en `docs/testing/`.

#### Entorno aislado para E2E y rendimiento

Las pruebas E2E (Playwright) y de rendimiento (k6) corren contra un stack
separado, con volúmenes propios, en el puerto 8090. Nunca usan la base de
desarrollo:

```sh
export HOST_PORT=8090
docker compose -p mora-e2e -f compose.yaml -f compose.e2e.yaml up -d --wait db api front proxy
docker compose -p mora-e2e exec -T api php artisan migrate:fresh --force
docker compose -p mora-e2e exec -T api php artisan db:seed --class=DatosPruebaSeeder --force
cd front && npm run e2e                                  # Playwright
docker compose -p mora-e2e down -v                       # al terminar
```

`DatosPruebaSeeder` siembra los usuarios de `AuthSeeder` (contraseña `password`),
el contribuyente «Contribuyente E2E» con los padrones `E2E-0001` (tardía, con
gestiones), `E2E-0002` (inicial) y `E2E-0003` (temprana), un contribuyente sin
contacto (`E2E-0004`) y `SEED_DEUDAS` deudas aleatorias (60 por defecto).
Necesita las dependencias de desarrollo (factories), así que no corre en
producción.

Para la prueba de rendimiento (k6) se siembra un volumen mayor y se corre el
script en un contenedor, antes de cada entrega (no corre en cada PR):

```sh
# migrate:fresh primero: el seeder no hace nada si ya existe el padrón E2E-0001
docker compose -p mora-e2e exec -T api php artisan migrate:fresh --force
docker compose -p mora-e2e exec -T -e SEED_DEUDAS=20000 api php -d memory_limit=1G artisan db:seed --class=DatosPruebaSeeder --force
docker run --rm --network host -v "$PWD/infra/k6:/scripts" -e BASE_URL=http://localhost:8090 \
  grafana/k6:1.3.0 run --summary-export=/scripts/resultado.json /scripts/cartera.js
```

En Docker Desktop (Windows o macOS) `--network host` no llega al puerto del
anfitrión: usar `-e BASE_URL=http://host.docker.internal:8090` sin
`--network host` (el script sigue enviando `localhost:8090` como origen, que es
el que Sanctum reconoce).

### Auditoría

La tabla `auditorias` es de solo inserción: unos triggers de PostgreSQL rechazan `UPDATE`,
`DELETE` y `TRUNCATE`. Está particionada por mes, y el scheduler ejecuta mensualmente
el comando que crea las particiones de los meses siguientes:

```sh
docker compose exec api php artisan auditoria:particiones --meses=3
```

El procedimiento para archivar períodos viejos está en la
[matriz de riesgos](docs/seguridad/matriz-riesgos.md) (`R-06`).

Para probar el arranque en una copia temporal y una base aislada (sin modificar la
instalación actual), ejecutar desde PowerShell:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File infra/tests/local-startup.ps1
```

Verifica instalación limpia, migraciones, demostración opcional, conservación de `.env`,
clave y datos, recuperación del autoloader y bloqueo ante dependencias incompletas o fallas
de Composer. Al terminar elimina solo los contenedores y volúmenes de prueba; conserva
la copia temporal para diagnóstico. Requiere acceso a Internet y espacio para esa copia.

### API institucional

La conexión con Geo Tributo/SUCIVE se configura en `back/.env`. Las credenciales las provee la
Intendencia y no se versionan. Swagger de pruebas del servicio:
<https://servicios.sanjose.gub.uy/utec_geopagos_service/>.

```sh
INSTITUCIONAL_BASE_URL=https://servicios.sanjose.gub.uy/utec_geopagos_service
INSTITUCIONAL_USUARIO=
INSTITUCIONAL_PASSWORD=
```

Para verificar la conexión sin pasar por la interfaz:

```sh
docker compose exec api php artisan institucional:probar
```

Sin credenciales cargadas, el comando falla con un mensaje explícito. El detalle de la API está en
[docs/modelado/api-institucional.md](docs/modelado/api-institucional.md).

#### Sincronización de pendientes en tiempo real

En **Sincronización**, «Sincronizar pendientes» encola una importación de todos
los pendientes de Geo Tributo y SUCIVE, recorriendo páginas de 1000 registros. Exige una cuenta activa con permisos
`ver_sincronizacion` y `sincronizar`. Solo puede haber una ejecución activa.

El progreso llega por un canal privado de **Laravel Reverb**. El estado se comparte
entre la pantalla y el menú lateral, que muestra un spinner mientras la ejecución
está en cola o en curso, incluso con la barra contraída. Se recupera al iniciar la
sesión, suscribirse o reconectarse, y cada 15 segundos como respaldo. También se
ofrece «Actualizar estado» para una lectura manual. El proceso continúa al navegar
o cerrar la pestaña. Los contadores se acumulan por página; un fallo conserva los
lotes confirmados y deja la ejecución en error, permitiendo una nueva importación.

Servicios necesarios: `api`, `db`, `reverb`, `worker-institucional` y `scheduler`,
además de frontend/proxy. `docker compose up -d` los levanta; si el entorno ya
está preparado, aplicar las migraciones con `docker compose exec api php artisan migrate`.
Pendientes usa la cola `institucional` (`worker-institucional`). La tarea de pendientes
tiene un timeout de 21600 s (seis horas) y un intento; la reserva de cola vence a los
21660 s. Cada avance renueva la vigencia de la ejecución por 15 minutos. El reintento HTTP
institucional ante 503 sigue siendo independiente.

El scheduler cierra ejecuciones interrumpidas con `sincronizacion:recuperar`;
también se puede ejecutar manualmente. La clave pública Reverb llega desde la API:
no hay que duplicar secretos ni configurar un proveedor externo en el navegador.
Las conexiones pasan por `/app` en el mismo origen y se autorizan con Sanctum
en `POST /api/broadcasting/auth`.

Detalle técnico y verificaciones: [iteración 3 — sincronización por WebSocket](docs/modelado/cartera-institucional-iteracion-3.md).

#### Documentos ficticios y Cartera institucional

La API de pruebas entrega documentos ficticios estables por persona. Para este
entorno, configurar en `back/.env`:

```dotenv
INSTITUCIONAL_DOCUMENTOS_FICTICIOS=true
```

El valor predeterminado es `false`: exige el dígito verificador de la CI. El modo
ficticio conserva normalización, formato de 7 u 8 dígitos y controles de titularidad,
pero omite el verificador. No acepta documentos ausentes, texto arbitrario ni ceros.
Cada importación registra el modo utilizado. Después de cambiarlo, actualizar la
configuración cacheada si corresponde y reiniciar `worker-institucional`.
Los entornos con datos reales deben usar `false` y una base separada de las pruebas.

Volver a sincronizar vincula los padrones pendientes y actualiza las mismas deudas.
Las incidencias anteriores se conservan como historial; los resultados nuevos pueden
consultarse en «Ver incidencias de la ejecución». Cartera muestra datos faltantes,
centésimos exactos, CM separado del número de padrón, convenio informado y contactos
institucionales con procedencia. Los contactos operativos y convenios locales se
presentan por separado.

Detalle: [iteración 4 — Cartera y documentos ficticios](docs/modelado/cartera-institucional-iteracion-4.md).

La [iteración 5 — validación integral](docs/modelado/cartera-institucional-iteracion-5.md)
documenta el contraste de datos, la reimportación sin duplicados, la conservación
de deudas fuera de la muestra y la recuperación del circuito ante desconexiones.
Incluye pruebas reproducibles de HTTP → cola → importador → Cartera y fallos parciales.

### Mora calculada al consultar

Para cargar los catálogos iniciales sin datos de demostración:

```sh
docker compose exec -T api php artisan db:seed --class=RangosMoraSeeder --force
docker compose exec -T api php artisan db:seed --class=ClasificacionesMoraSeeder --force
```

La carga puede repetirse: conserva los rangos generales existentes y agrega los
faltantes por nombre, sin modificar deudas.

La Cartera calcula los días desde `fecha_primera_vencida` hasta la fecha actual de
Uruguay (`America/Montevideo`), sin guardar el resultado en la deuda. Listado,
ordenamiento, filtros, resumen, detalles de deuda/padrón y acciones disponibles
usan la misma regla. Los valores históricos de `dias_mora` y `rango_mora_id` en la
tabla no determinan las respuestas de esas consultas.

Cada clase activa coincidente con PADTIPO y códigos aplica sus límites específicos,
o los generales si no tiene perfil propio. Sin coincidencias se explica el motivo
y se evalúa únicamente el perfil general, sin inventar una clase. Los límites
iniciales son 0–90, 91–364 y desde 365 días. Una deuda puede tener varios segmentos
según sus clases; el importe conjunto no se reparte. Los subtotales por segmento
no son sumables y el total cuenta cada deuda una vez. Una fecha ausente o futura
no permite calcular mora. El cambio de segmento se refleja en la siguiente
consulta, sin importar nuevamente ni generar un historial de transiciones.

### Consulta de cobros

Desde el detalle del contribuyente se consulta el último cobro por padrón directamente en la Intendencia. La consulta no modifica el saldo.

Al actualizar una instalación con Docker Compose, usá `docker compose up -d --remove-orphans` para retirar el antiguo servicio de cobros.

#### Sincronización mensual de pendientes

La carga completa de GeoPagos y luego SUCIVE se administra desde
**Configuración → Sincronización**, exclusivamente por administradores. Permite
activar o desactivar, elegir día (1–31) y hora de Uruguay, consultar la próxima
ejecución y el último resultado. Cada cambio queda auditado.

El horario inicial es el día **1 a las 02:00 de America/Montevideo**. La migración
del panel toma una sola vez la activación anterior de `back/.env`:

```dotenv
SINCRONIZACION_MENSUAL=false
SINCRONIZACION_AUTOMATICA=false
```

Aplicar las migraciones con los procesos de importación y el scheduler detenidos;
después reiniciar `worker-institucional` y `scheduler` con el código actualizado.
Los cambios posteriores se guardan en la base y se aplican desde el panel sin editar
el entorno ni reiniciar procesos. Si la programación ya estaba habilitada antes de
migrar, se conserva habilitada; en una instalación nueva comienza desactivada.

Los días inexistentes se ajustan al último día del mes. Desactivar impide nuevas
ejecuciones automáticas, pero las ya encoladas o iniciadas continúan. Cambiar el
horario no repite un período registrado; si el nuevo horario del mes actual ya pasó
y está pendiente, se recupera en la siguiente comprobación. El panel distingue esa
espera de una próxima fecha futura y muestra la hora siempre en Uruguay.

El scheduler comprueba cada minuto si corresponde iniciar el mes actual. Si el
servicio estuvo apagado, recupera ese mes, no los anteriores. Si hay otra carga en
curso, espera. Una carga manual no sustituye a la mensual. La ejecución queda
identificada como **Sistema — programación mensual** en el historial.

Los fallos o interrupciones conservan lo importado y requieren un reintento manual:
**Ver historial → Ver detalle → Reintentar orígenes pendientes**. Se consultan solo
los orígenes que no terminaron correctamente, desde la primera página, y se conserva
el vínculo al período y a la ejecución anterior. La ejecución mensual inicial no se
repite automáticamente, aunque haya fallado o se haya cancelado.

`php artisan sincronizacion:mensual` realiza la misma comprobación del scheduler;
respeta la activación, el horario, la exclusión de ejecuciones y la unicidad del período.
Al instalar el panel, se omite la programación diaria anterior y sus trabajos
automáticos todavía en cola, incluso si se desactiva la mensual desde la aplicación.

#### Ejecutor genérico e historial por endpoint

**Sincronización** permite importar pendientes. El ejecutor
genérico no tiene importadores configurados y no se muestra en la interfaz; sus corridas
usan el servicio `worker`.

La programación anterior del ejecutor genérico es diaria y se configura en `back/.env`. La hora es de Montevideo y
el servicio `scheduler` tiene que estar levantado:

```sh
SINCRONIZACION_AUTOMATICA=false # mantener desactivada al usar la mensual
SINCRONIZACION_HORA=03:00
```

Para depurar sin la cola, el comando corre en el mismo proceso y muestra el resultado por endpoint:

```sh
docker compose exec api php artisan sincronizacion:ejecutar --ahora
```

Cada endpoint se lee mediante un importador registrado en `back/config/sincronizacion.php`.
Mientras no haya ninguno, la sincronización responde «No hay importadores configurados todavía.».

Esta programación corresponde al ejecutor genérico: no programa las importaciones
de pendientes. Mantenerla desactivada hasta configurar sus importadores.

#### Integración institucional vigente

La herramienta temporal **Pruebas de API** fue retirada el 03/11/2026, junto con
su interfaz, endpoints y configuración exclusiva. La importación y consulta de
datos institucionales se realizan desde **Sincronización** y **Cartera**.

La [demostración de la API institucional](docs/reuniones/demo-api-institucional.md)
se conserva como evidencia histórica del explorador retirado.

Integración persistente del Sprint 2: [mapeo de pendientes e identidad — iteración 1](docs/modelado/cartera-institucional-iteracion-1.md).
Define la importación parcial de hasta 100 pendientes por origen y los ajustes
de compatibilidad con Cartera. El [esquema y el importador interno — iteración 2](docs/modelado/cartera-institucional-iteracion-2.md)
ya están implementados y probados con respuestas simuladas. La ejecución desde la
interfaz y su seguimiento en tiempo real están disponibles en la iteración 3;
la adaptación de Cartera a los datos institucionales está implementada en la iteración 4.

### Seguimiento por cortes

**Seguimiento** compara un grupo fijo de padrones entre dos fechas. La muestra se
arma por selección individual o por rango de inicio de la mora, y guarda un corte
inicial, uno automático al cierre de cada mes y los que se pidan a mano. Los
cuatrimestres son los cierres de abril, agosto y diciembre. Como la API solo entrega
la foto del momento, los meses anteriores a la muestra no se pueden reconstruir.
Criterios y límites: [cortes de seguimiento](docs/modelado/cortes-seguimiento.md).

## Arquitectura

Aplicación web de tres capas desplegada como contenedores Docker sobre la infraestructura
de la Intendencia: SPA en **React** con **shadcn/ui** sobre **Tailwind CSS**, API REST en
**Laravel**, base de datos **PostgreSQL** y despliegue local con **Docker Compose**.
**Nginx** es el punto de entrada único: sirve la SPA, termina HTTPS/WSS y deriva
las solicitudes a PHP-FPM y las conexiones WebSocket a **Laravel Reverb**.
El cliente **pusher-js**, compatible con el protocolo de Reverb, recibe en React
los eventos privados de sincronización usando exclusivamente WebSocket. API,
workers, scheduler y Reverb se ejecutan en contenedores
separados de la misma aplicación Laravel, con colas persistidas en PostgreSQL.
El detalle está en [docs/modelado/arquitectura.md](docs/modelado/arquitectura.md).

## Documentación

Entregable: [Informe de Fase I y Fase II](docs/informe.pdf) ([fuente LaTeX](docs/informe.tex)).
Se genera con la herramienta de documentación con LLM local a partir de los documentos de
`docs/`; no se edita a mano.

El informe actual es un **borrador pendiente de alineación** con las fuentes vigentes
(ver `DOC-01` en el registro). No utilizar sus afirmaciones nuevas como requisitos confirmados.

### Desarrollo por incrementos

- [Registro central de definiciones pendientes y supuestos](docs/definiciones-pendientes.md):
  preguntas, evidencia conocida, criterios provisionales propuestos, impacto y momento de resolución.
- [Agenda de reuniones](docs/reuniones/preguntas-proxima-reunion.md): selección de temas
  por incremento, referenciados mediante IDs del registro.
- [Revisión de arquitectura del 12/10/2026](docs/revision-arquitectura-2026-10-12.md): trece
  candidatos de profundización con evidencia, qué entra ahora y qué se difiere, y los bugs
  encontrados de paso.

Antes de implementar una capacidad, revisar sus pendientes y registrar las decisiones
provisionales adoptadas. Las propuestas del registro no son acuerdos del cliente.

### Fuentes (insumo del cliente y relevamiento)

- [Política de gestión de la morosidad (fuente funcional autoritativa)](docs/fuentes/politica-gestion-morosidad-2026-09-10.md)
- [Relevamiento consolidado](docs/fuentes/relevamiento-inicial.md)
- [Relevamiento de requerimientos](docs/fuentes/relevamiento-requerimientos.md)

### Modelado

- [Arquitectura del sistema (stack y despliegue)](docs/modelado/arquitectura.md)
- [Estructura de carpetas recomendada (backend, frontend e infraestructura)](docs/modelado/estructura-carpetas.md)
- [Diagrama técnico de contenedores y comunicaciones (draw.io)](docs/modelado/arquitectura-tecnica.drawio) (también en Mermaid dentro del documento de arquitectura)
- [Diagrama técnico en LaTeX/TikZ](docs/modelado/arquitectura-tecnica.tex) ([PDF](docs/modelado/arquitectura-tecnica.pdf), documento independiente en A3 horizontal)
- [Diagrama de arquitectura lógica (draw.io)](docs/modelado/arquitectura-logica.drawio)
- [Modelo de dominio](docs/modelado/modelo-dominio.md) (exportación de `uml.drawio.xml`)
- [Casos de uso](docs/modelado/casos-de-uso.md) (diagramas de secuencia en `dss.drawio.xml`)
- [Referencia de la API institucional (Geo Tributo y SUCIVE)](docs/modelado/api-institucional.md)

### Reuniones

- [Minuta de la reunión del 04/09/2026](docs/reuniones/2026-09-04.md)
- [Agenda de definiciones para próximas reuniones](docs/reuniones/preguntas-proxima-reunion.md)

### Seguridad

- [Plan de Desarrollo Seguro (SSDLC)](docs/seguridad/plan-ssdlc.md)
- [Modelo de amenazas](docs/seguridad/modelo-amenazas.md)
- [Matriz de riesgos de seguridad](docs/seguridad/matriz-riesgos.md)

## Herramientas para diagramas

- [draw.io / diagrams.net](https://app.diagrams.net/) (archivos editables `.drawio`)
- [Mermaid](https://mermaid.js.org/) (diagramas integrados en Markdown)
- [Excalidraw](https://excalidraw.com/)
- [Mermaid to Excalidraw](https://mermaid-to-excalidraw.vercel.app/)
