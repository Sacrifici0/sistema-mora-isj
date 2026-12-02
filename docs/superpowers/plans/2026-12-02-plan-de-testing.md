# Plan de implementación: completar el Plan de Testing

> **Para agentes:** SUB-SKILL REQUERIDO: usar superpowers:subagent-driven-development (recomendado) o superpowers:executing-plans para ejecutar este plan tarea por tarea. Los pasos usan casillas (`- [ ]`) para el seguimiento.

**Objetivo:** cerrar todo lo pendiente del Plan de Testing v1.0 (lo de seguridad ya está hecho): casos faltantes, trazabilidad por ID, CI, pruebas de componentes, E2E, rendimiento y documentación de ejecución.

**Arquitectura:** se reutiliza la suite PHPUnit existente (46 archivos Feature sobre PostgreSQL `mora_test`) y se etiqueta cada test con el ID del caso mediante `#[Group]`, así la matriz se ejecuta por ID. Se suman Vitest + RTL solo para componentes (las pruebas `node --test` existentes quedan como están), Playwright contra un stack Docker aislado (`-p mora-e2e`) con datos sintéticos de un seeder propio, y k6 en contenedor contra ese mismo stack.

**Stack:** Laravel 12 / PHP 8.4 / PHPUnit, PostgreSQL 17, React 19 + Vite 8, Vitest, @testing-library/react, jsdom, @playwright/test, grafana/k6, GitHub Actions.

**Spec:** `C:\Users\Usuario\Downloads\Plan_de_Testing_Gestion_de_Morosidad_ISJ (1).pdf` (secciones 4 a 14).

## Restricciones globales

- Todo texto visible (nombres de tests en documentos, mensajes, títulos de workflows y documentos) en español con tildes, ñ y signos de apertura (AGENTS.md).
- No ejecutar pruebas destructivas sobre datos reales ni sobre la base de desarrollo `mora`: PHPUnit usa `mora_test`; E2E y k6 usan el proyecto Compose `mora-e2e` con volúmenes propios.
- La API externa siempre simulada (`Http::fake`) en las pruebas automatizadas.
- Meta de cobertura: 70 % en servicios críticos, como indicador (no bloquea el merge).
- Usuarios sembrados por `AuthSeeder`, contraseña `password`: `silvana.pereyra@imsj.gub.uy` (ADMINISTRADOR), `martin.cabrera@imsj.gub.uy` (ANALISTA), `lorena.bentancor@imsj.gub.uy` (NOTIFICADOR: solo `ver_cartera` y `registrar_acciones`), `gustavo.methol@imsj.gub.uy` (APROBADOR).
- Commits sin línea de coautoría de Claude.
- Versiones exactas en dependencias nuevas (`npm install -D -E`).

## Puntos a revisar (no cubiertos explícitamente por la spec)

1. Usuario con `estado = inactivo` que intenta iniciar sesión: debe rechazarse igual que credenciales incorrectas. Test en Tarea 1.
2. Paginación de cartera con empates en el campo de orden: ningún registro repetido ni omitido entre páginas. Test en Tarea 1 (CAR-01).
3. API externa que responde 200 con cuerpo incompleto (sin `data` o sin campos obligatorios): no importa nada parcial y deja la sincronización como fallida. Test en Tarea 1 (SIN-03).
4. Filtros combinados sin resultados: la tabla muestra el estado vacío, no una tabla en blanco ni un error. Test en Tarea 4 (UI-01).
5. Usuario sin permiso que navega directo a una URL protegida (sin pasar por el menú): ve `AccesoDenegado` y no se dispara la consulta. Test en Tarea 6 (E2E-04).

---

### Tarea 0: Línea base (el «antes»)

Se hace antes de tocar cualquier archivo, sobre el commit actual de `seguridad/escaneos`.

**Archivos:**
- Crear: `docs/testing/evidencias/antes/` con `phpunit-junit.xml`, `phpunit-cobertura.txt` y `front-node-test.txt`
- Crear: `docs/testing/antes-y-despues.md` (solo la columna «Antes»)

**Interfaces:**
- Produce: `docs/testing/antes-y-despues.md`, con una tabla de filas fijas que la Tarea 8 completa en la columna «Después». Filas: commit; tests PHPUnit (total, aprobados, fallidos, omitidos); tests unitarios; tests del front con `node --test`; tests de componentes; tests E2E; prueba de rendimiento; cobertura total y de `Cartera`, `Gestiones`, `Sincronizacion` y `Auditoria`; IDs de la matriz con test asociado (de los 18 casos de §5); CI de pruebas (sí o no); documentos de ejecución, defectos e informe (sí o no).

- [ ] **Paso 1: registrar el commit** con `git rev-parse --short HEAD` (hoy `3e75f28`).
- [ ] **Paso 2: correr el backend con cobertura** `docker compose exec api php -d pcov.enabled=1 artisan test --coverage-text --log-junit=/var/www/html/storage/antes-junit.xml > docs/testing/evidencias/antes/phpunit-cobertura.txt` y copiar el junit a `evidencias/antes/phpunit-junit.xml`. Si la imagen dev no tiene pcov ni xdebug, correr sin `--coverage-text` y anotar «Cobertura: sin medir (no había driver)». Ese dato también es parte del «antes».
- [ ] **Paso 3: correr el front** `npm test > ../docs/testing/evidencias/antes/front-node-test.txt` desde `front/`.
- [ ] **Paso 4: completar la columna «Antes»** con esos números y lo relevado hoy: 0 tests de componentes, 0 E2E, 0 de rendimiento, sin CI de pruebas, 0 de 18 IDs etiquetados, sin documentos de ejecución. Los fallos que aparezcan se anotan tal cual y no se corrigen en esta tarea.
- [ ] **Paso 5: commit** `Línea base del estado de testing antes del plan`.

### Tarea 1: Casos faltantes del backend (AUTH-01, AUTH-02, CAR-01, SIN-03 incompleta, unitarias)

Hoy no hay test de login válido ni de credenciales incorrectas, ni de paginación de cartera.

**Archivos:**
- Crear: `back/tests/Feature/AutenticacionTest.php`
- Modificar: `back/tests/Feature/CarteraTest.php` (agregar al final)
- Modificar: `back/tests/Feature/ImportadorPendientesTest.php` (agregar al final)
- Crear: `back/tests/Unit/CatalogoPermisosTest.php`

**Interfaces:**
- Consume: `POST /api/login` (`AuthController@login`, throttle 10/min), `GET /api/cartera`, `GET /api/me`, `CatalogoPermisos::todos()`, `::PROTEGIDOS`, `::EDITABLES`.
- Produce: tests con `#[Group('AUTH-01')]`, `#[Group('AUTH-02')]`, `#[Group('CAR-01')]`, `#[Group('SIN-03')]` que la Tarea 2 no vuelve a etiquetar.

- [ ] **Paso 1: escribir `AutenticacionTest`** con `RefreshDatabase`, sembrando `AuthSeeder`:
  - `test_login_valido_inicia_sesion` (`AUTH-01`): POST `/api/login` con `silvana.pereyra@imsj.gub.uy` / `password` → 2xx; luego `GET /api/me` → 200 con ese email.
  - `test_credenciales_incorrectas_no_exponen_informacion` (`AUTH-02`): contraseña errónea → 422; el JSON no contiene `password`, `id` ni el nombre del usuario; `GET /api/me` → 401.
  - `test_email_inexistente_responde_igual_que_clave_incorrecta` (`AUTH-02`): mismo status y mismo mensaje que el caso anterior (sin enumeración de usuarios).
  - `test_usuario_inactivo_no_inicia_sesion` (`AUTH-02`, punto 1): usuario con `estado = 'inactivo'` y clave correcta → rechazado, `/api/me` → 401.
- [ ] **Paso 2: correr** `docker compose exec api php artisan test --filter=AutenticacionTest`. Esperado: PASS si el comportamiento ya es correcto. Si alguno falla, es un defecto real: registrarlo en la Tarea 8 y corregir `AuthController@login`.
- [ ] **Paso 3: agregar a `CarteraTest`** `test_paginacion_sin_omisiones_ni_duplicados` (`CAR-01`, punto 2): crear 45 deudas vencidas con el **mismo** `dias_mora` e importe (empate total en el orden); recorrer todas las páginas de `/api/cartera` siguiendo `meta.last_page`; afirmar que la unión de ids tiene 45 elementos únicos e igual al conjunto creado, y que `meta.total === 45`. Si falla, el arreglo es agregar `id` como desempate final en el `orderBy` de `app/Services/Cartera`.
- [ ] **Paso 4: agregar a `ImportadorPendientesTest`** `test_respuesta_200_incompleta_no_importa_parcial` (`SIN-03`, punto 3): `Http::fake` con 200 y cuerpo `{"foo": []}` y otro con filas sin `cm`; afirmar que no se crean deudas nuevas y que la ejecución queda en estado de error con mensaje. Seguir el patrón de fakes del mismo archivo.
- [ ] **Paso 5: escribir `CatalogoPermisosTest`** (Unit, `PHPUnit\Framework\TestCase`): `test_protegidos_y_editables_estan_en_el_catalogo` (todas las claves de `PROTEGIDOS` y `EDITABLES` existen en `todos()`), `test_incluye_ver_cartera_con_descripcion` (`todos()['ver_cartera']` no vacío).
- [ ] **Paso 6: correr toda la suite** `docker compose exec api php artisan test`. Esperado: 0 fallos.
- [ ] **Paso 7: commit** `Pruebas de autenticación, paginación de cartera y respuesta incompleta de la API`.

### Tarea 2: Trazabilidad de la matriz por ID

**Archivos:**
- Modificar: los tests Feature de la tabla siguiente (solo el atributo `#[Group]` sobre los métodos que prueban el caso, más `use PHPUnit\Framework\Attributes\Group;`).

**Interfaces:**
- Produce: `php artisan test --group=<ID>` ejecuta cada caso. Lo usa la Tarea 8.

| ID | Dónde buscar los métodos |
|---|---|
| AUTH-03 | `CarteraTest` (sin `ver_cartera` → 403), `AutorizacionInterfazTest`, `RolesPermisosTest` |
| CAR-02 | `CarteraTest` (filtros tributo, fuente, mora, estado) |
| CAR-03 | `CarteraTest`, `ContribuyentesPadronesTest` (búsqueda) |
| CAR-04 | `CarteraTest::test_el_resumen_agrega_por_segmento` y demás de resumen; `ReporteCarteraTest` |
| CAR-05 | `CarteraTest` (detalle `/cartera/{deuda}`), `FacturasTest` |
| GES-01 | `GestionesHistorialTest` (alta de acción) |
| GES-02 | `TiposAccionTest`, `GestionesHistorialTest` (acción no permitida → 422) |
| GES-03 | `GestionesHistorialTest` (historial y orden) |
| SIN-01 | `ImportadorPendientesTest`, `SincronizacionTest` (primera importación) |
| SIN-02 | `ImportadorPendientesTest::test_repeticion_actualiza_sin_duplicar_y_ausencia_no_cancela`, `SincronizacionMensualTest::test_recupera_solo_mes_actual_y_no_duplica_ni_tras_un_fallo`, `SincronizacionTiempoRealTest::test_inicio_encola_atomicamente_sin_consultar_api_y_rechaza_duplicados` |
| SIN-03 | `ImportadorPendientesTest::test_fallo_en_segunda_pagina_conserva_lote_confirmado_y_contadores`, `SincronizacionTest::test_el_detalle_incluye_los_errores` |
| SIN-04 | `ImportadorPendientesTest::test_nombre_discrepante_conserva_persona_y_contactos_locales`, `SincronizacionMensualTest::test_migracion_conserva_historial_manual_y_sistema_al_revertir` |
| PAG-01 | tests de convenios en `CarteraTest`, `CobrosSeguimientoTest`, `ModeloCobrosInformadosTest` |
| AUD-01 | `AuditoriaRegistroTest`, `AuditoriaTest` |
| E2E-05 | `SincronizacionMensualTest::test_worker_real_ejecuta_la_mensual_y_no_repite_trabajos_duplicados` (la spec admite prueba de integración si no hay interfaz) |

- [ ] **Paso 1: etiquetar** los métodos de la tabla. Un método puede tener varios `#[Group]`.
- [ ] **Paso 2: verificar que ningún ID quede vacío**: correr `php artisan test --group=<ID>` para cada ID de la tabla y de la Tarea 1. Esperado: al menos 1 test y PASS en cada uno. Si un ID no tiene test que lo cubra realmente (PAG-01 es el candidato), escribirlo en el archivo de la fila siguiendo el patrón de ese archivo.
- [ ] **Paso 3: commit** `Etiquetar pruebas con los IDs de la matriz de testing`.

### Tarea 3: Integración continua de pruebas

**Archivos:**
- Crear: `.github/workflows/pruebas.yml`

**Interfaces:**
- Consume: script `test` del front, y `test:componentes` (Tarea 4) y `e2e` (Tarea 6) cuando existan.
- Produce: jobs `backend` y `frontend` (y `e2e` en la Tarea 6) con disparadores iguales a `seguridad.yml` (`push`/`pull_request` a `main` y `development`, `workflow_dispatch`), `permissions: contents: read`.

- [ ] **Paso 1: job `backend`**: `services.postgres` (`postgres:17-alpine`, `POSTGRES_DB=mora_test`, `POSTGRES_USER=mora`, `POSTGRES_PASSWORD=secret`, healthcheck `pg_isready`, puerto 5432); `shivammathur/setup-php@v2` con `php-version: '8.4'`, `extensions: pgsql, pdo_pgsql`, `coverage: pcov`; `composer install --no-interaction --prefer-dist` en `back/`; `cp .env.example .env && php artisan key:generate`; env `DB_HOST=127.0.0.1`; `php artisan test --coverage-text --coverage-clover=coverage.xml --log-junit=junit.xml`; subir `coverage.xml` y `junit.xml` con `actions/upload-artifact@v4` y `if: always()`.
- [ ] **Paso 2: job `frontend`**: `actions/setup-node@v4` con `node-version: 22` y caché npm sobre `front/package-lock.json`; en `front/`: `npm ci`, `npm run lint`, `npm test`.
- [ ] **Paso 3: probar** con `gh workflow run pruebas.yml --ref <rama>` después de pushear la rama, o abriendo el PR. Esperado: ambos jobs en verde. Anotar en la matriz el % de cobertura de `app/Services/Cartera`, `Gestiones`, `Sincronizacion` y `Auditoria` que imprime `--coverage-text`.
- [ ] **Paso 4: commit** `CI: ejecutar PHPUnit y pruebas del front en cada PR`.
- [ ] **Paso 5 (manual, lo hace el usuario en GitHub):** en las reglas de rama de `main` y `development`, marcar `backend` y `frontend` como checks obligatorios (spec §12).

### Tarea 4: Pruebas de componentes React (Vitest + RTL)

**Archivos:**
- Modificar: `front/package.json` (devDependencies y script `"test:componentes": "vitest run"`)
- Modificar: `front/vite.config.ts` (bloque `test`)
- Crear: `front/src/test/setup.ts`
- Crear: `front/src/features/auth/LoginPage.test.tsx`
- Crear: `front/src/features/cartera/components/FiltrosCartera.test.tsx`
- Crear: `front/src/features/cartera/components/TablaCartera.test.tsx`
- Crear: `front/src/shared/ui/Paginacion.test.tsx`

**Interfaces:**
- Consume: `LoginPage()`, `FiltrosDeCartera({ filtros, clasificaciones, onAplicar })`, `TablaCartera({ filas, cargando, orden, direccion, onOrdenar, onGestionar })`, `Paginacion({ meta, sustantivo, onCambiar, cargando })`, módulo `@/shared/api/http`.
- Produce: script `npm run test:componentes`, que suma la Tarea 3 al job `frontend`.

- [ ] **Paso 1: instalar** `npm install -D -E vitest @testing-library/react @testing-library/user-event @testing-library/jest-dom jsdom` en `front/`.
- [ ] **Paso 2: configurar** en `vite.config.ts` (con `/// <reference types="vitest/config" />`): `test: { environment: 'jsdom', include: ['src/**/*.test.tsx'], setupFiles: ['src/test/setup.ts'] }`. El `include` excluye `tests/*.test.ts`, que siguen corriendo con `node --test`. `setup.ts` importa `@testing-library/jest-dom/vitest`.
- [ ] **Paso 3: escribir los tests** (mockear `@/shared/api/http` con `vi.mock`; envolver en `MemoryRouter` y en el provider de `AuthContext` cuando el componente lo use):
  - `LoginPage.test.tsx` (`AUTH-02`, UI): el mock de login rechaza con un error de validación `{ errors: { email: ['Credenciales incorrectas.'] } }` → se ve el mensaje, `#email` tiene `aria-invalid="true"` y el botón de envío vuelve a estar habilitado.
  - `FiltrosCartera.test.tsx` (`CAR-02`): elegir una clasificación y aplicar → `onAplicar` se llama una vez con un objeto que contiene ese filtro.
  - `TablaCartera.test.tsx` (`UI-01`, punto 4): `cargando: true` → indicador de carga visible y sin filas; `filas: []` y `cargando: false` → mensaje de estado vacío visible; con una fila, clic en «Gestionar» → `onGestionar(id)`.
  - `Paginacion.test.tsx` (`CAR-01`, UI): con `meta` en página 1 de 3, «Siguiente» → `onCambiar(2)`; en la última página, «Siguiente» deshabilitado.
- [ ] **Paso 4: correr** `npm run test:componentes`. Esperado: 4 archivos en PASS. Si un componente no muestra estado vacío o mensaje de error, es un defecto de UI-01: registrarlo (Tarea 8) y corregirlo en el componente.
- [ ] **Paso 5: sumar** `npm run test:componentes` al job `frontend` de `pruebas.yml`.
- [ ] **Paso 6: commit** `Pruebas de componentes con Vitest y Testing Library`.

### Tarea 5: Datos sintéticos y entorno aislado

**Archivos:**
- Crear: `back/database/seeders/DatosPruebaSeeder.php`
- Modificar: `README.md` (sección «Pruebas»)

**Interfaces:**
- Consume: `DatabaseSeeder`, factories (`DeudaFactory::vencida(int $diasMora, float $importe)`, `ContribuyenteFactory`, `PadronFactory`, `FacturaFactory`, `ContactoFactory`, `ConvenioFactory`, `AccionFactory`).
- Produce: `php artisan db:seed --class=DatosPruebaSeeder` (idempotente si se corre después de `migrate:fresh`), con la variable `SEED_DEUDAS` (por defecto 60). Contenido fijo que buscan las Tareas 6 y 7: el contribuyente «Contribuyente E2E» con padrón `E2E-0001` y deudas en los tres segmentos (dias_mora 30, 120 y 400), facturas, un convenio y dos acciones históricas.

- [ ] **Paso 1: escribir el seeder**: llama a `DatabaseSeeder`; crea el contribuyente fijo de arriba (con contacto) y uno sin contacto; luego `SEED_DEUDAS` deudas vencidas repartidas entre los tributos sembrados y los tres rangos de mora, cada una con 1 a 3 facturas.
- [ ] **Paso 2: test** `back/tests/Feature/DatosPruebaSeederTest.php`: `test_siembra_escenarios_representativos` → tras sembrar existe el padrón `E2E-0001`, hay deudas con `dias_mora` en los tres segmentos, al menos un contribuyente sin contactos y un convenio.
- [ ] **Paso 3: levantar el entorno aislado** y documentarlo en el README:
  ```
  HOST_PORT=8090 docker compose -p mora-e2e up -d --wait
  docker compose -p mora-e2e exec -T api php artisan migrate:fresh --force
  docker compose -p mora-e2e exec -T api php artisan db:seed --class=DatosPruebaSeeder --force
  ```
  Esperado: `http://localhost:8090` muestra el login y el volumen `mora-e2e_pgdata` es distinto del de desarrollo.
- [ ] **Paso 4: commit** `Seeder de datos sintéticos y entorno aislado de pruebas`.

### Tarea 6: E2E con Playwright (E2E-01 a E2E-04)

**Archivos:**
- Modificar: `front/package.json` (`@playwright/test` exacto y script `"e2e": "playwright test"`)
- Crear: `front/playwright.config.ts`
- Crear: `front/e2e/sesion.ts` (helper)
- Crear: `front/e2e/cartera.spec.ts`, `front/e2e/gestiones.spec.ts`, `front/e2e/permisos.spec.ts`
- Modificar: `.github/workflows/pruebas.yml` (job `e2e`)

**Interfaces:**
- Consume: el entorno de la Tarea 5 en `http://localhost:8090`; inputs `#email` y `#password` de `LoginPage`.
- Produce: `iniciarSesion(page: Page, email: string): Promise<void>` en `e2e/sesion.ts` (completa con contraseña `password`, envía y espera salir de `/login`).

- [ ] **Paso 1: instalar** `npm install -D -E @playwright/test` y `npx playwright install chromium`. Config: `testDir: 'e2e'`, `use.baseURL = process.env.E2E_URL ?? 'http://localhost:8090'`, solo chromium, `trace: 'retain-on-failure'`, `screenshot: 'only-on-failure'`, reporter `html` (evidencia para §8).
- [ ] **Paso 2: escribir los specs** (los textos exactos del menú y de los botones se leen del front al implementar):
  - `cartera.spec.ts`, **E2E-01**: login como Silvana → se ve la cartera con al menos una fila → cerrar sesión → vuelve a `/login`, y entrar a `/cartera` redirige a `/login`.
  - `cartera.spec.ts`, **E2E-02**: buscar `E2E-0001` → aplicar filtro de segmento tardío → abrir la ficha → se ve «Contribuyente E2E» con sus facturas.
  - `gestiones.spec.ts`, **E2E-03**: login como Lorena → abrir la ficha de `E2E-0001` → registrar una acción disponible con una observación única (`e2e-${Date.now()}`) → en el historial de gestiones aparece primera, con esa observación y el usuario Lorena.
  - `permisos.spec.ts`, **E2E-04** (punto 5): login como Lorena (sin `ver_auditoria`) → `page.goto('/auditoria')` directo → se ve el contenido de `AccesoDenegado` y ninguna request a `/api/auditoria` devuelve 200 (`page.on('response')`).
- [ ] **Paso 3: correr** `npm run e2e` con el entorno de la Tarea 5 levantado. Esperado: 4 tests en PASS.
- [ ] **Paso 4: job `e2e`** en `pruebas.yml` (necesita `backend`): levantar el entorno con los comandos de la Tarea 5 (`UID=1001`, `GID=127`, o los del runner con `id -u` / `id -g`); `npm ci`; `npx playwright install --with-deps chromium`; `npm run e2e`; subir `playwright-report/` con `if: always()`; al final `docker compose -p mora-e2e down -v`.
- [ ] **Paso 5: commit** `E2E con Playwright para los flujos críticos`.

### Tarea 7: Rendimiento con k6

**Archivos:**
- Crear: `infra/k6/cartera.js`
- Modificar: `README.md` (cómo correrlo)

**Interfaces:**
- Consume: el entorno de la Tarea 5 sembrado con `SEED_DEUDAS=20000`; `GET /sanctum/csrf-cookie`, `POST /api/login`, `GET /api/cartera`, `GET /api/cartera/resumen`, `GET /api/gestiones`.

- [ ] **Paso 1: escribir el script**: en `setup()`, pedir la cookie CSRF, hacer login con Silvana enviando la cookie `XSRF-TOKEN` decodificada como header `X-XSRF-TOKEN` y `Referer`/`Origin` del `BASE_URL`, y devolver las cookies; en el default, recorrer cartera paginada con filtros variados, el resumen y gestiones. `options`: `vus: 10`, `duration: '1m'`, `thresholds: { http_req_failed: ['rate<0.01'], 'http_req_duration{name:cartera}': ['p(95)<1000'], 'http_req_duration{name:resumen}': ['p(95)<1500'] }`. Los umbrales son una propuesta y se validan con el equipo, porque la spec no fija valores.
- [ ] **Paso 2: correr** `docker run --rm --network host -v "$PWD/infra/k6:/scripts" -e BASE_URL=http://localhost:8090 grafana/k6:<versión exacta> run --summary-export=/scripts/resultado.json /scripts/cartera.js`. Esperado: umbrales en verde. Si no pasan, registrar el defecto (severidad Media) con `resultado.json` como evidencia.
- [ ] **Paso 3: commit** `Prueba de rendimiento de cartera con k6`. No se agrega a CI por PR: se corre a mano antes de cada entrega.

### Tarea 8: Matriz de ejecución, defectos e informe final

**Archivos:**
- Crear: `docs/testing/matriz-ejecucion.md`
- Crear: `docs/testing/registro-defectos.md`
- Crear: `docs/testing/informe-final.md`

**Interfaces:**
- Consume: `--group` (Tarea 2), artefactos de CI (`junit.xml`, `coverage.xml`, `playwright-report`), `resultado.json` de k6.

- [ ] **Paso 1: matriz**, una fila por caso de §5 más E2E-01 a E2E-05, PERF-01 (k6) y los controles de seguridad ya hechos (referencia a `docs/seguridad`). Columnas: ID, caso, prioridad, nivel (unitaria, integración, componente, E2E, rendimiento), tests o spec que lo cubren, fecha, commit, resultado (Aprobado, Fallido, Bloqueado), evidencia o incidencia.
- [ ] **Paso 2: ejecutar y completar**: `php artisan test --group=<ID>` por cada ID, `npm run test:componentes`, `npm run e2e` y k6. Anotar el resultado real con la fecha y `git rev-parse --short HEAD`.
- [ ] **Paso 3: registro de defectos**, con los campos de §8 (identificador `DEF-NNN`, módulo, entorno, versión/commit, precondiciones, pasos, esperado, obtenido, severidad Crítica, Alta, Media o Baja, responsable, estado). Volcar acá todo lo que haya fallado en las Tareas 1, 4, 6 y 7.
- [ ] **Paso 4: informe final** según §14: fecha y versión probada; casos planificados, ejecutados, aprobados, fallidos y bloqueados; defectos por severidad; cobertura de los servicios críticos frente a la meta del 70 %; limitaciones (no hay pentest externo ni validación contable oficial, como dice el alcance de §3); riesgos residuales; verificación punto por punto de los criterios de salida de §11; decisión de aceptación.
- [ ] **Paso 5: el «después»**: repetir los pasos 2 y 3 de la Tarea 0 guardando en `docs/testing/evidencias/despues/` (agregar `playwright-report/` y el `resultado.json` de k6), completar la columna «Después» de `docs/testing/antes-y-despues.md` y sumar una columna «Diferencia». Incluir esa tabla como sección del informe final.
- [ ] **Paso 6: commit** `Matriz de ejecución, registro de defectos, informe final y comparación antes/después`.

---

**Orden sugerido:** 0 (siempre primero) → 1 → 2 → 3 (la CI queda protegiendo lo que sigue) → 4 → 5 → 6 → 7 → 8. Las Tareas 4 y 5 son independientes y se pueden hacer en paralelo.
