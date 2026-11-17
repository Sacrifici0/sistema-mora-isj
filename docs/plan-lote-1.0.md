# Lote UX/UI + correcciones — Sistema de Gestión de Morosidad

## Context

El cliente (Intendencia de San José) necesita que el gestor vea rápido a quién
gestionar y qué hacer, con trazabilidad legal y una sincronización confiable con
Geo Tributo y SUCIVE. Hoy la app tiene:
- textos pedagógicos de más ("AI slop");
- pestañas sin URL;
- una sincronización que se corta;
- estilos inconsistentes, sobre todo en Usuarios y Roles.

Este lote corrige la lista de tareas del equipo e incorpora las mejores
decisiones de las apps de referencia (HighRadius, BillingPlatform,
CreditorWatch, Kolleno, Tyler/Catalis), filtradas por la identidad de la app
(sobria, institucional, densa en datos) y por el relevamiento
(`docs/fuentes/relevamiento-requerimientos.md`).

El trabajo se reparte entre 5 agentes en paralelo que reportan al PM **Jehova**.

## Decisiones tomadas

| Tema | Decisión |
|---|---|
| Ruteo | **Todo con URL** (sigue React + react-router 8). Cada subsección tiene su ruta. Filtros, búsqueda y página van en query params. Los paneles de detalle también tienen ruta. Se eligió esta opción y no la multipágina porque da el mismo producto final con menos riesgo. |
| Geo Tributo | **Dato + interfaz.** Una migración renombra `fuentes.nombre` de `GeoPagos` a `Geo Tributo`. Una constante PHP reemplaza los ~10 textos repetidos. Las rutas de la API externa (`facturas/*`, `contribuyentes-geopagos`) **no** se tocan. |
| Diagnóstico | **Se elimina de la UI.** El backend del ejecutor genérico queda y se limpia más adelante. |
| Tipografía | **Bricolage Grotesque** para títulos y marca (reemplaza Catamaran), **Figtree** para la UI y las tablas (reemplaza IBM Plex Sans) e **IBM Plex Mono** para padrones e importes. Se cargan con `@fontsource` y se define una escala tipográfica explícita en `globals.css`. |

## Features adoptadas de los referentes

1. **Resumen de cartera tipo KPI** (HighRadius/Kolleno). Reemplaza el párrafo
   largo del header por 3 o 4 cifras y una sola barra apilada por segmento.
   Lo implementa Austin.
2. **Acción sugerida por fila** (BillingPlatform). Responde al requisito 2.3 del
   relevamiento: "visualizar qué acción debe realizar según la política". Se
   arma con la matriz tipos de acción × segmento × canal que ya existe. Lo
   implementa Austin en la fase 2.
3. **Estados con color semántico consistente.** Verde para éxito o activo, ámbar
   para advertencia, rojo para fallo o inactivo. Se usa en Auditoría,
   Configuración y Sincronización. Austin define los tokens y los demás los
   consumen.
4. **Filtros y vistas compartibles por URL** (CreditorWatch). Sale gratis con
   el ruteo. Lo implementa Roberto.
5. **Línea de tiempo en la ficha del contribuyente** (Kolleno/CreditorWatch):
   gestiones y cobros informados en orden cronológico. Lo implementa Franco en
   la fase 2.

No se adoptan, por estar fuera del alcance o no ser una necesidad del cliente:
asignación automática con puntaje de IA, agentes de voz, portal de pago.

## Organización de agentes

Se crea un archivo `.claude/agents/<nombre>.md` por agente, con el mismo formato
que `.claude/agents/isra.md`: frontmatter con `name`, `description`, `tools` y
`model: inherit`, seguido de las instrucciones en español con voseo. Cada agente
de ejecución:
- trabaja sobre el árbol principal, porque Docker monta `./back` y `./front`
  con recarga en caliente y así los cambios se ven en vivo. Solo edita los
  archivos que le corresponden y **no commitea**: Jehova commitea por agente
  al cerrar cada ola;
- corre los tests de back contra su propia base:
  `docker compose exec -T -e DB_DATABASE=mora_test_<nombre> api php artisan test --filter=<Área>`;
- respeta `AGENTS.md` y `front/AGENTS.md` (ortografía, Tooltip en lugar de
  `title`, DatePicker, voseo);
- no toca archivos fuera de su lista sin pedírselo a Jehova;
- al terminar reporta a Jehova con este formato: tareas hechas, archivos tocados,
  verificación realizada (tests o captura), pendientes y bloqueos.

- **jehova.md (PM).** Herramientas: todas, incluido Agent. Lanza a los cinco
  agentes y ordena las olas. Resuelve conflictos de archivos compartidos.
  Mergea las ramas en `main` en este orden: ola 0, luego ola 1, luego ola 2.
  Corre la verificación final y saca la release 1.0 (ola 3). Le reporta al
  usuario. Antes de cerrar invoca
  a Isra si hay cambios en sincronización o autenticación. No implementa
  features.
- **roberto.md**, **austin.md**, **franco.md**, **matias.md** y **pedro.md**:
  herramientas Read, Edit, Write, Grep, Glob y Bash. El alcance de cada uno
  está más abajo.

### Ola 0: bases compartidas (secuencial, antes que el resto)

Se evita que cinco agentes editen los mismos archivos a la vez.

- **Roberto**
  - Agrega soporte de subitems en el sidebar. Para eso suma
    `hijos?: ItemNav[]` a `ItemNav` en `front/src/app/layout/navegacion.ts` y
    los renderiza en `Rail()` de `front/src/app/layout/AppLayout.tsx`. En modo
    contraído usa el Tooltip existente.
  - Crea el hook `useEstadoUrl` en `front/src/shared/lib/`, sobre
    `useSearchParams`, para leer y escribir filtros, `q` y `page` con valores
    por defecto.
  - Agrega las rutas nuevas en `front/src/app/App.tsx`.
- **Austin**
  - Agrega los tokens `--exito` y `--advertencia` (sus variantes `-texto` y
    `/10`) en `front/src/styles/globals.css`. Agrega las variantes `exito`,
    `advertencia` y `peligro` en `front/src/components/ui/badge.tsx`, con forma
    `rounded-sm` por defecto.
  - Cambia las fuentes y la escala tipográfica.
  - Agrega la clase `.tabla-encabezado` que pidió Franco.
  - Crea un componente `Paginacion` en `front/src/shared/ui/` con íconos
    Phosphor, que reemplaza los 3 bloques copiados.
  - Crea la función `formatearDiasMora(d)` en
    `front/src/shared/lib/formato.ts`. Devuelve "N días" si `d` ≤ 365 y
    "N años" si es mayor (por ejemplo "1 año", "2,4 años" o "3 años"; se define
    un decimal).
- **Franco**
  - Crea el componente `FechaHora` en `front/src/shared/ui/`: la fecha arriba
    y la hora debajo, en `text-xs` gris. Lo reutilizan Gestiones, Auditoría y
    Sincronización.
  - Define el estilo único de encabezado de tabla: fondo `bg-muted`, texto
    `text-xs font-semibold`, borde inferior `border-strong` y posición sticky.
    Austin lo agrega en `globals.css` como clase `.tabla-encabezado`, porque
    `globals.css` es suyo en la ola 0. Lo aplican todas las tablas crudas.

### Ola 1: tareas en paralelo (una rama por agente)

#### ROBERTO: General 1, ruteo y sincronización de pendientes
- **Geo Tributo**
  - Migración que renombra la fila de `fuentes`.
  - Constante `Fuentes::GEO_TRIBUTO` / `Fuentes::SUCIVE`, que reemplaza los
    textos en `ImportadorPendientes`, `SincronizarPendientes`,
    `EjecucionesSincronizacion`, `EjecucionesCobros`, `ImportadorCobros`,
    `ClienteInstitucional` (el `match` de origen) e
    `ImportacionCobrosController`.
  - Actualizar los textos del front y los tests (`front/tests/cobros.test.ts`
    y los tests de back que usan `'GeoPagos'`).
- **Subopciones en el sidebar**
  - Sincronización → Pendientes (`/sincronizacion/pendientes`) y Cobros
    (`/sincronizacion/cobros`).
  - Configuración → Clasificaciones de mora, Tipos de acción, Usuarios y Roles
    y permisos, según `pestanasConfiguracion` en
    `front/src/features/configuracion/permisos.ts`.
  - Quitar los `Tabs` de `SincronizacionPage.tsx` y `ConfiguracionPage.tsx`.
  - Quitar Diagnóstico de la UI: el componente `DiagnosticoSincronizacion` y
    sus imports.
  - `puedeAcceder` (`front/src/shared/auth/accesos.ts`) cubre las rutas hijas.
- **Ruteo completo**
  - Cartera, Gestiones, Auditoría y Usuarios leen y escriben filtros, `q` y
    `page` con `useEstadoUrl`.
  - Detalle de gestión en `/gestiones/:id` y detalle de auditoría en
    `/auditoria/:id`: el `PanelLateral` se abre a partir de la ruta.
  - Roberto deja el patrón y se coordina con Franco, Matias y Pedro, que lo
    aplican en sus vistas.
- **Sincronización de pendientes**
  - *Parámetros*: el `POST /sincronizacion/importaciones` acepta
    `limite_por_origen` (entero entre 1 y N, ya no solo 10 en local) y
    `fecha_desde` (opcional). Primero hay que verificar en
    `docs/api/API Documentación y Manual de uso.pdf` (o con `/probar`) que
    `facturas/pendientes` acepte `fecha_desde`. Si no lo acepta, se filtra por
    vencimiento en el importador y la UI lo explica en una línea.
  - Se modifican `ImportacionPendientesController.php`,
    `EjecucionesSincronizacion::iniciar` y `ImportadorPendientes.php`.
  - *F1, causa principal del corte*: en `ClienteInstitucional::paginasParaImportar`
    se deja de abortar cuando `meta.total` cambia entre páginas. En su lugar se
    registra una incidencia y se sigue hasta `has_more=false`. Se mantienen las
    validaciones de formato.
  - *F2*: reintentos con backoff ante timeout, error de conexión o 5xx
    (`retry(3, fn => 1000*n, when: …)`).
  - *F5*: se reemplaza la consulta por fila de contribuyentes legados
    (`ImportadorPendientes.php:164`) por una sola carga por página.
- **Quitar los textos pedagógicos** de las vistas compartidas (sidebar, layout,
  Sincronización) y coordinar la limpieza global (lista de archivos en el
  anexo).

#### AUSTIN: General 2, origen, rendimiento, Cartera, íconos y fuente
- **Selector de origen** en Pendientes: Geo Tributo / SUCIVE / Ambos. Se agrega
  el param `origenes[]` en el mismo controller que toca Roberto. **Se
  coordina**: Roberto hace el backend de parámetros y Austin el control de UI y
  la validación de `origenes`. Sobre los orígenes en producción: sí, son Geo
  Tributo y SUCIVE, servidos por la misma API institucional (ver
  `back/config/services.php`).
- **Rendimiento**
  - División de código por ruta: `lazy()` en `App.tsx` para cada página.
  - Revisar las consultas de `/cartera/resumen` y del listado (índices y N+1)
    en `CarteraController` y su servicio.
  - *F3*: separar los workers de pendientes y de cobros en dos colas
    (`institucional` y `institucional-cobros`). Hace falta un segundo servicio
    `worker-cobros` en `compose.yaml` y en `compose.prod.yaml`, lo que
    **requiere el OK del usuario antes de tocar compose**.
  - *F4*: agregar heartbeat en la proyección de cobros.
- **Rework del header de Cartera** (`ResumenCartera` en
  `front/src/features/cartera/CarteraPage.tsx:176-242`)
  - Una fila de KPIs: deuda vencida, padrones, facturas y sin segmento.
  - Una sola barra apilada por segmento con su leyenda.
  - Las notas largas (líneas 207-208) pasan a un Tooltip con ícono de info.
- **Días de mora**: `formatearDiasMora` en `TablaCartera.tsx:124` y en todos
  los lugares donde se muestran días (grep `días`).
- **Íconos**: Phosphor en todos los controles sin ícono. Austin hace la
  muestra en las vistas compartidas (Buscar, Aplicar, Cancelar, Reintentar,
  Reconectar, Cerrar sesión) y fija la convención en `front/AGENTS.md`. Cada
  agente la aplica en sus propias vistas.
- **Fuente**: lo hecho en la ola 0.
- **Fase 2**: columna "Acción sugerida" en Cartera, con un endpoint o campo
  calculado a partir de la matriz de tipos de acción por segmento.

#### FRANCO: Gestiones
Archivos: `front/src/features/gestiones/`, `HistorialGestionesService.php`.
- La hora va debajo de la fecha, con `FechaHora`
  (`TablaGestiones.tsx:108-112`).
- La columna Contribuyente muestra solo el nombre y el número de padrón. Se
  quitan las líneas "Padrón:" y "CM:", y queda el padrón en mono debajo del
  nombre (líneas 115-133).
- La búsqueda `q` también busca en `numero_padron`
  (`HistorialGestionesService.php:60-70`), como ya promete el placeholder.
- Los encabezados usan `.tabla-encabezado`.
- Se aplica el ruteo: filtros en la URL y detalle en `/gestiones/:id`.
- Se agregan íconos y se quitan los textos pedagógicos.
- **Fase 2**: línea de tiempo en `front/src/features/contribuyentes/ContribuyentePage.tsx`.

#### MATIAS: Auditoría
Archivos: `front/src/features/auditoria/`, `AuditoriaIndexRequest.php`,
`ConsultaAuditoriaService.php`.
- La hora va debajo de la fecha, con `FechaHora`.
- **Color por resultado.** Se usa la variante `exito` para EXITOSA y `peligro`
  para FALLIDA. Para el estado *advertencia*, el backend agrega un nivel
  derivado (sin migración), calculado en `AuditoriaResource`: es advertencia
  cuando la operación fue exitosa pero con incidencias o parcial, por ejemplo
  una ejecución de sincronización "parcial". La regla exacta se define con
  Jehova al implementar.
- **Barra de búsqueda**: se agrega el param `q` en `AuditoriaIndexRequest` y
  un ILIKE sobre `accion`, nombre o correo del usuario, `entidad` y
  `entidad_id`. El input usa el mismo patrón que Gestiones (lupa + Input) y la
  búsqueda queda en la URL.
- **Respuesta para el equipo** sobre la función de Cobros y Diagnóstico en
  producción (va en su reporte):
  - Cobros importa los pagos informados por día y por origen, y muestra el
    último cobro de cada padrón. No modifica saldos.
  - Diagnóstico mostraba el historial del ejecutor genérico, que no tiene
    importadores configurados. Se elimina de la UI.

#### PEDRO: Configuración
Archivos: `front/src/features/configuracion/`, `front/src/features/acciones/`.
- **Días de mora** (`mora/EditorClasificacion.tsx`). Hoy hay un Select
  general/personalizado, dos inputs "último día" y una caja de rangos que se
  repiten entre sí. Se reemplaza por:
  - un solo Switch "Usar rangos generales";
  - si está apagado, un editor en línea de tres tramos con los límites
    editables y el rango resultante dentro del mismo control (Temprana 1–[30],
    Inicial [31]–[90], Tardía 91+).
  - La validación de `formulario.ts` se mantiene.
- **Tipos de acción**
  - Se quita la descripción redundante bajo el nombre
    (`FilaTipoAccion.tsx:131`). Queda en el formulario y en un Tooltip si hace
    falta.
  - Los botones de `BotonAccion` (L61-67) pasan a botones rellenos, con
    variante `default` o `destructive` y su ícono.
  - Estado: un Badge `exito` "Activo" o `peligro` "Inactivo", sin el texto de
    acciones registradas.
  - Se quita el párrafo de `TiposAccionPage.tsx:235`.
- **Usuarios y Roles**: se alinean con el sistema.
  - Filtros con el patrón lupa + popover de Gestiones.
  - Encabezados con `.tabla-encabezado`.
  - Estado con Badge de color.
  - Botones `h-8 rounded-sm`, con acciones de fila en un menú `DropdownMenu`
    con íconos.
  - Errores con el patrón `border-l-2`.
  - Se quitan los subtítulos y las cajas explicativas
    (`RolesPermisosPage.tsx:25,64` y `EditorUsuario.tsx:103-110`).
  - "—" se reemplaza por `SIN_DATO`.

### Ola 2: features de referentes
- Austin: acción sugerida.
- Franco: línea de tiempo.

Arranca cuando Jehova mergea la ola 1.

### Ola 3: release 1.0 y producción (Jehova, después de la verificación final)

Hoy `.github/workflows/imagenes.yml` publica `ghcr.io/sacrifici0/sistema-mora-isj-{api,web}`
con las etiquetas `latest` y `<sha>` en cada push a `main`. No hay tags ni releases.

1. **Workflow**
   - Agregar `tags: ['v*']` al bloque `on.push`.
   - En `build-push-action`, sumar una etiqueta condicional:
     `${{ startsWith(github.ref, 'refs/tags/v') && format('{0}:{1}', steps.nombre.outputs.imagen, github.ref_name) || '' }}`.
   - Así un tag `v1.0.0` publica `:v1.0.0` y además actualiza `:latest`.
     Se commitea en `main` junto con el último merge.
2. **Versión**: actualizar `"version": "1.0.0"` en `front/package.json` (y en
   `back/composer.json` si tiene el campo). En el README, la sección de
   despliegue debe indicar fijar la versión con `TAG=v1.0.0 docker compose -f compose.prod.yaml up -d`.
3. **Confirmación del usuario**. Antes de publicar, Jehova le muestra al usuario:
   - el changelog en español, agrupado por módulo;
   - el SHA que se va a etiquetar.

   Publicar el tag es una acción hacia afuera, así que **no se publica sin su sí**.
4. **Publicar**
   - `git tag -a v1.0.0 -m "Versión 1.0"` y `git push origin main v1.0.0`.
   - Esperar a que el workflow quede en verde (`gh run watch`).
   - `gh release create v1.0.0 --title "Versión 1.0" --notes-file <changelog>`.
   - Sin atribución de Claude en commits ni en la release.
5. **Verificar la imagen**: `docker manifest inspect ghcr.io/sacrifici0/sistema-mora-isj-api:v1.0.0`
   (y la de `-web`), y que `:latest` apunte al mismo digest. El despliegue en
   el servidor (`pull` + `up -d` + `migrate --force`, ya documentado en el
   README) lo hace el equipo: no se toca el servidor sin autorización.

## Anexo: textos pedagógicos a quitar o achicar

Cada agente limpia los textos de su área. Roberto revisa que no quede ninguno.
- `cartera/CarteraPage.tsx:207-208`
- `cartera/components/CobrosInformados.tsx:36,61`
- `DatosPendientes.tsx:52`
- `DetalleDeudaPanel.tsx:114,119,165`
- `contribuyentes/ContribuyentePage.tsx:120`
- `acciones/TiposAccionPage.tsx:235`
- `configuracion/mora/ClasificacionesMoraPage.tsx:105`
- `EditorClasificacion.tsx:184,200`
- `roles/RolesPermisosPage.tsx:25`
- `usuarios/EditorUsuario.tsx:103`
- `auth/CambiarPasswordPage.tsx:43`
- `sincronizacion/*`: `SincronizacionPage.tsx:30,68-70`,
  `CobrosPanel.tsx:46,68,84`, `ImportacionesPanel.tsx:47,80,82` y
  `HistorialImportaciones.tsx:14,79`
- `ConfiguracionPage.tsx:38`

**Regla**: un dato que el usuario necesita para decidir pasa a un Tooltip. Una
explicación de algo obvio se borra.

## Verificación

Cada agente, antes de reportar:
- `docker compose exec api php artisan test` (tests de back de su área);
- `npm --prefix front run build` y `npm --prefix front test`, más el lint si
  existe;
- captura en http://localhost:8080 de cada vista tocada, iniciando sesión con
  el usuario del seeder.

Jehova, al cerrar:
1. Merge en orden y `docker compose up -d --build`.
2. Recorrido en Chrome:
   - El sidebar muestra las subopciones.
   - F5 en `/sincronizacion/cobros?…` y en `/gestiones/12` conserva la vista.
   - Cartera muestra los KPIs y "años" en las moras de más de 365 días.
   - Auditoría muestra colores y la búsqueda funciona.
   - Configuración muestra el editor de mora nuevo y los botones rellenos.
3. Sincronización:
   - Lanzar pendientes con un límite de 50 y con origen = SUCIVE.
   - Verificar el avance por Reverb.
   - Con un test nuevo en `ClienteInstitucionalTest.php`, verificar que un
     cambio de `total` entre páginas ya no aborta.
4. `grep -ri geopagos front/src back/app` sin resultados, salvo las rutas de la
   API externa.
5. Revisión de Isra sobre la rama integrada (sincronización y nuevos params de
   entrada).
