# sistema-mora-isj

Sistema de Gestion de Morosidad para la Intendencia de San Jose, desarrollado en el marco del Proyecto Fin de Carrera 2026 de Tecnologo en Informatica.

## Ambiente de desarrollo

Requiere Docker y Docker Compose v2 actualizado (`docker compose version`). En Windows,
iniciar Docker Desktop con contenedores Linux. No es necesario instalar PHP, Composer,
Node ni PostgreSQL en la PC.

### Primer arranque

Desde la raíz del proyecto, crear el archivo de configuración **solo si no existe**.

PowerShell (Windows):

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Linux/macOS:

```sh
[ -f .env ] || cp .env.example .env
```

En Linux, ajustar `UID` y `GID` en `.env` con los resultados de `id -u` e `id -g`.
En Docker Desktop se pueden conservar los valores predeterminados.

Luego, en cualquiera de los sistemas:

```sh
docker compose up -d --build
```

El servicio `init` espera a PostgreSQL, crea `back/.env` si falta, instala/verifica las
dependencias de Composer, genera `APP_KEY` solo si está vacía y aplica las migraciones
pendientes. No carga datos de demostración. API, worker, scheduler y Reverb esperan a que
termine correctamente; ya no instalan dependencias ni generan claves en paralelo.
La primera instalación necesita acceso a Internet y puede demorar varios minutos.

La aplicación queda en <http://localhost:8080>: Nginx sirve la SPA (Vite con recarga en caliente),
deriva `/api` y `/sanctum` a Laravel y `/app` a Reverb.

### Datos de demostración (opcionales, una sola vez)

Sobre una base recién creada, después de que `init` termine:

```sh
docker compose exec api php artisan db:seed
```

No repetir sobre una base que ya tenga la demostración: el seeder actual no es idempotente
y puede fallar por datos duplicados. El arranque nunca lo ejecuta automáticamente.

Usuarios de demostración que crea el seeder (contraseña `password` en todos):
`silvana.pereyra@imsj.gub.uy` (ADMINISTRADOR), `martin.cabrera@imsj.gub.uy` (ANALISTA),
`lorena.bentancor@imsj.gub.uy` (NOTIFICADOR), `gustavo.methol@imsj.gub.uy` (APROBADOR).
Son datos de desarrollo: no representan usuarios reales de la Intendencia.

### Instalaciones existentes y arranques posteriores

Para incorporar cambios de infraestructura o dependencias, detener los servicios antes de
reconstruir. Esto evita modificar `vendor` mientras los procesos PHP lo están usando:

```sh
docker compose down
docker compose up -d --build
```

`down` sin `-v` conserva la base de datos y los volúmenes. No eliminar volúmenes ni usar
`migrate:fresh` para actualizar. Se conservan `back/.env`, `APP_KEY` y los datos existentes.
Antes de la primera actualización, respaldar la base: el nuevo arranque aplica migraciones
pendientes automáticamente. Una migración con restricciones incompatibles con los datos
existentes puede fallar; revisar el error, no borrar datos para forzar el arranque.

Para levantar el mismo código después de un apagado:

```sh
docker compose up -d
```

Usar `up`, no `start` ni `restart`, para pasar por la coordinación de inicialización.
El servicio `init` terminado con código `0` es normal. Una falla devuelve un error y bloquea
el inicio de los servicios PHP dependientes; no detiene procesos que ya estuvieran corriendo.

### Configuración y diagnóstico

- `.env` de la raíz configura Compose: puerto publicado, PostgreSQL y UID/GID.
- `back/.env` configura Laravel y la API institucional. No se sobrescribe al arrancar.
- Si cambiás `DB_DATABASE`, `DB_USERNAME` o `DB_PASSWORD`, mantenelos alineados en ambos
  archivos. Cambiar el `.env` no cambia las credenciales de un volumen PostgreSQL existente.
- Si cambiás `HOST_PORT`, ajustá también `APP_URL` en `back/.env`.
- No ejecutar varias inicializaciones o instalaciones de Composer simultáneamente sobre
  el mismo directorio `back`.

```sh
docker compose ps -a
docker compose logs --tail=100 -f init
docker compose logs --tail=100 api worker scheduler reverb front
```

Si Composer falla por una descarga, corregir la conexión y volver a ejecutar
`docker compose up -d`. Si informa archivos faltantes o una instalación incompleta de
`vendor`, detener los servicios y eliminar **solo las dependencias descargadas**:

```sh
docker compose down
```

PowerShell:

```powershell
if (Test-Path .\back\vendor) { Remove-Item -LiteralPath .\back\vendor -Recurse -Force }
```

Linux/macOS:

```sh
rm -rf -- back/vendor
```

Después ejecutar `docker compose up -d --build`. No eliminar `composer.lock`, `back/.env`
ni la base de datos; no usar `composer update` como reparación. Si hay errores de permisos,
revisar UID/GID y la escritura en `back/storage` y `back/bootstrap/cache`, sin aplicar
cambios recursivos de propietario indiscriminadamente.

### Producción y pruebas

El servicio `init` es exclusivo de desarrollo. El arranque de producción no cambia:
`docker compose -f compose.prod.yaml up -d --build`; utiliza la SPA compilada dentro de
la imagen de Nginx y requiere su propia configuración y ejecución de migraciones.

Las pruebas (`docker compose exec api php artisan test`) corren sobre la base `mora_test` de
PostgreSQL, que crea `infra/postgres/init.sql` al inicializar el volumen.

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

La conexion con GeoPagos/GeoPat se configura en `back/.env` (las credenciales las provee la
Intendencia y no se versionan). Swagger de pruebas del servicio:
<https://servicios.sanjose.gub.uy/utec_geopagos_service/>.

```sh
INSTITUCIONAL_BASE_URL=https://servicios.sanjose.gub.uy/utec_geopagos_service
INSTITUCIONAL_USUARIO=
INSTITUCIONAL_PASSWORD=
```

Para verificar la conexion sin pasar por la interfaz:

```sh
docker compose exec api php artisan institucional:probar
```

Sin credenciales cargadas, la prueba falla con un mensaje explicito y queda registrada
igual en la tabla `sincronizaciones`. El detalle de la API esta en
[docs/modelado/api-institucional.md](docs/modelado/api-institucional.md).

#### Pruebas manuales de los seis endpoints

Con un administrador que tenga el permiso `sincronizar`, abrir **Pruebas de API**
en el menú o <http://localhost:8080/pruebas-api>. Elegir un endpoint y ejecutar
una consulta a la vez. Los endpoints de facturas canceladas requieren fechas:
la inicial se incluye y la final se excluye. Los demás consultan el conjunto
completo, sin paginación. Límite local de diagnóstico: seis pruebas por minuto.

El resultado muestra el estado HTTP **institucional**, cantidad de registros y
duración total (incluidos los reintentos). Un arreglo vacío es válido. Un HTTP
200 con formato inesperado no se considera una prueba correcta. El HTTP 200
de `/api/pruebas-api/probar` significa que terminó el diagnóstico: su campo
`estado` indica si la consulta externa fue correcta.

Las credenciales permanecen en Laravel. No se devuelve el contenido de los
registros ni cuerpos de error institucionales, y no se actualizan la cartera ni
el historial de sincronizaciones. Esta herramienta temporal no está limitada
por entorno: eliminar su página, rutas y acceso del menú antes de producción.

## Documentacion

Entregable: [Informe de Fase I y Fase II](docs/informe.pdf) ([fuente LaTeX](docs/informe.tex)).
Se genera con la herramienta de documentacion con LLM local a partir de los documentos de
`docs/`; no se edita a mano.

El informe actual es un **borrador pendiente de alineacion** con las fuentes vigentes
(ver `DOC-01` en el registro). No utilizar sus afirmaciones nuevas como requisitos confirmados.

### Desarrollo por incrementos

- [Registro central de definiciones pendientes y supuestos](docs/definiciones-pendientes.md):
  preguntas, evidencia conocida, criterios provisionales propuestos, impacto y momento de resolucion.
- [Agenda de reuniones](docs/reuniones/preguntas-proxima-reunion.md): seleccion de temas
  por incremento, referenciados mediante IDs del registro.
- [Revision de arquitectura del 12/10/2026](docs/revision-arquitectura-2026-10-12.md): trece
  candidatos de profundizacion con evidencia, que entra ahora y que se difiere, y los bugs
  encontrados de paso.

Antes de implementar una capacidad, revisar sus pendientes y registrar las decisiones
provisionales adoptadas. Las propuestas del registro no son acuerdos del cliente.

### Fuentes (insumo del cliente y relevamiento)

- [Politica de gestion de la morosidad (fuente funcional autoritativa)](docs/fuentes/politica-gestion-morosidad-2026-09-10.md)
- [Relevamiento consolidado](docs/fuentes/relevamiento-inicial.md)
- [Relevamiento de requerimientos](docs/fuentes/relevamiento-requerimientos.md)

### Modelado

- [Arquitectura del sistema (stack y despliegue)](docs/modelado/arquitectura.md)
- [Estructura de carpetas recomendada (backend, frontend e infraestructura)](docs/modelado/estructura-carpetas.md)
- [Diagrama tecnico de contenedores y comunicaciones (draw.io)](docs/modelado/arquitectura-tecnica.drawio) (tambien en Mermaid dentro del documento de arquitectura)
- [Diagrama tecnico en LaTeX/TikZ](docs/modelado/arquitectura-tecnica.tex) ([PDF](docs/modelado/arquitectura-tecnica.pdf), documento independiente en A3 horizontal)
- [Diagrama de arquitectura logica (draw.io)](docs/modelado/arquitectura-logica.drawio)
- [Modelo de dominio](docs/modelado/modelo-dominio.md) (exportacion de `uml.drawio.xml`)
- [Casos de uso](docs/modelado/casos-de-uso.md) (diagramas de secuencia en `dss.drawio.xml`)
- [Referencia de la API institucional (GeoPagos y GeoPat)](docs/modelado/api-institucional.md)

### Reuniones

- [Minuta de la reunion del 04/09/2026](docs/reuniones/2026-09-04.md)
- [Agenda de definiciones para proximas reuniones](docs/reuniones/preguntas-proxima-reunion.md)

### Seguridad

- [Plan de Desarrollo Seguro (SSDLC)](docs/seguridad/plan-ssdlc.md)
- [Modelo de amenazas](docs/seguridad/modelo-amenazas.md)
- [Matriz de riesgos de seguridad](docs/seguridad/matriz-riesgos.md)

## Arquitectura

Aplicacion web de tres capas desplegada como contenedores Docker sobre la infraestructura
de la Intendencia: SPA en **React** con **shadcn/ui** sobre **Tailwind CSS**, API REST en
**Laravel**, base de datos **PostgreSQL**, y despliegue local con **Docker Compose**.
**Nginx** es el punto de entrada unico: sirve la SPA, termina HTTPS/WSS y deriva
las solicitudes a PHP-FPM y las conexiones WebSocket a **Laravel Reverb**.
**Laravel Echo** integra en React los eventos de cartera, gestiones, sincronizaciones
y avisos internos. API, worker, scheduler y Reverb se ejecutan en contenedores
separados de la misma aplicacion Laravel, con colas persistidas en PostgreSQL.
El detalle esta en [docs/modelado/arquitectura.md](docs/modelado/arquitectura.md).

## Herramientas para diagramas

- [draw.io / diagrams.net](https://app.diagrams.net/) (archivos editables `.drawio`)
- [Mermaid](https://mermaid.js.org/) (diagramas integrados en Markdown)
- [Excalidraw](https://excalidraw.com/)
- [Mermaid to Excalidraw](https://mermaid-to-excalidraw.vercel.app/)
