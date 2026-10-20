# sistema-mora-isj

Sistema de Gestion de Morosidad para la Intendencia de San Jose, desarrollado en el marco del Proyecto Fin de Carrera 2026 de Tecnologo en Informatica.

## Ambiente de desarrollo

Requiere Docker y Docker Compose.

```sh
cp .env.example .env
docker compose up -d --build
docker compose exec api php artisan migrate
```

La aplicacion queda en <http://localhost:8080>: Nginx sirve la SPA (Vite con recarga en caliente),
deriva `/api` y `/sanctum` a Laravel y `/app` a Reverb. Para el despliegue con la SPA compilada
dentro de la imagen de Nginx: `docker compose -f compose.prod.yaml up -d --build`.

Usuarios de demostracion que crea el seeder (contrasena `password` en todos):
`silvana.pereyra@imsj.gub.uy` (ADMINISTRADOR), `martin.cabrera@imsj.gub.uy` (ANALISTA),
`lorena.bentancor@imsj.gub.uy` (NOTIFICADOR), `gustavo.methol@imsj.gub.uy` (APROBADOR).
Son datos de desarrollo: no representan usuarios reales de la Intendencia.

Las pruebas (`docker compose exec api php artisan test`) corren sobre la base `mora_test` de
PostgreSQL, que crea `infra/postgres/init.sql` al inicializar el volumen.

### API institucional

La conexion con GeoPagos/SUCIVE se configura en `back/.env` (las credenciales las provee la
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
- [Referencia de la API institucional (GeoPagos y SUCIVE)](docs/modelado/api-institucional.md)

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
