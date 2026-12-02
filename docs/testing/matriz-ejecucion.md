# Matriz de ejecución

Resultados reales de los casos del Plan de Testing v1.0 (secciones 5 y 6),
ejecutados el 2 de diciembre de 2026 en la rama `testing/plan-de-testing`,
commit `026009f`.

- Backend: stack de desarrollo, base `mora_test`; cada caso se corre con
  `php artisan test --group=<ID>`.
- E2E y rendimiento: entorno aislado `mora-e2e` en el puerto 8090.

La salida de cada ejecución está en `evidencias/despues/`. Los defectos se
registran en [registro-defectos.md](registro-defectos.md).

## Casos priorizados (§5)

| ID | Caso | Prioridad | Nivel | Pruebas que lo cubren | Resultado | Evidencia / incidencia |
|---|---|---|---|---|---|---|
| AUTH-01 | Inicio de sesión válido | Crítica | Integración, E2E | `AutenticacionTest::test_login_valido_inicia_sesion`, E2E-01 | Aprobado | `matriz-por-id.txt`, `e2e.txt` |
| AUTH-02 | Credenciales incorrectas | Crítica | Integración, componente | `AutenticacionTest` (clave incorrecta, email inexistente, usuario inactivo), `LoginPage.test.tsx` | Aprobado | `matriz-por-id.txt`, `front-componentes.txt` |
| AUTH-03 | Acceso sin permiso `ver_cartera` | Crítica | Integración, E2E | 7 tests en `CarteraTest`, `ContribuyentesPadronesTest`, `GestionesHistorialTest`, `AutorizacionInterfazTest`, `RolesPermisosTest`, `AutenticacionTest`; E2E-04 | Aprobado | DEF-002 (cerrado) |
| CAR-01 | Listado y paginación de cartera | Alta | Integración, componente | `CarteraTest::test_paginacion_sin_omisiones_ni_duplicados` (45 deudas empatadas), `Paginacion.test.tsx` | Aprobado | Mutación sin desempate por `id`: el test falla |
| CAR-02 | Filtros por tributo, fuente, mora y estado | Crítica | Integración, componente, E2E | `CarteraTest::test_filtra_por_tributo_fuente_y_estado` y 5 más, `FiltrosCartera.test.tsx`, E2E-02 | Aprobado | Mutación sin filtro de fuente: el test falla |
| CAR-03 | Búsqueda de contribuyente o padrón | Alta | Integración, E2E | `CarteraTest`, `ContribuyentesPadronesTest` (3 tests), E2E-02 | Aprobado | `matriz-por-id.txt` |
| CAR-04 | Resumen de deuda vencida | Crítica | Integración | `CarteraTest::test_el_resumen_agrega_por_segmento`, `ReporteCarteraTest` (2 tests) | Aprobado | `matriz-por-id.txt` |
| CAR-05 | Ficha de deuda y facturas | Crítica | Integración, E2E | `CarteraTest`, `ContribuyentesPadronesTest`, `FacturasTest` (4 tests), E2E-02 | Aprobado | `matriz-por-id.txt` |
| GES-01 | Registro de acción de gestión | Crítica | Integración, E2E | `MoraConfigurableTest::test_acciones_consideran_todas_las_clases_y_revalidan_al_registrar` (deuda y usuario persistidos), E2E-03 | Aprobado | `matriz-por-id.txt` |
| GES-02 | Validación de acción permitida | Crítica | Integración | `MoraConfigurableTest`, `TiposAccionTest` (2), `AutorizacionInterfazTest` | Aprobado | `matriz-por-id.txt` |
| GES-03 | Historial de gestiones | Crítica | Integración, E2E | `GestionesHistorialTest` (2), `CarteraTest::test_la_fila_expone_la_ultima_gestion`, E2E-03 | Aprobado | `matriz-por-id.txt` |
| SIN-01 | Primera importación | Crítica | Integración | `ImportadorPendientesTest` (2), `SincronizacionTest::test_ejecutar_encola_la_sincronizacion` | Aprobado | `matriz-por-id.txt` |
| SIN-02 | Sincronización repetida | Crítica | Integración | 5 tests en `ImportadorPendientesTest`, `SincronizacionMensualTest`, `SincronizacionTiempoRealTest`, `SincronizacionTest` | Aprobado | `matriz-por-id.txt` |
| SIN-03 | API externa indisponible | Crítica | Integración (`Http::fake`) | 6 tests: error 500, fallo en segunda página, HTML, redirecciones y respuesta 200 sin `data` | Aprobado | `matriz-por-id.txt` |
| SIN-04 | Actualización de deuda | Crítica | Integración | `ImportadorPendientesTest::test_actualizar_la_deuda_conserva_sus_gestiones_locales` y 2 más | Aprobado | `matriz-por-id.txt` |
| PAG-01 | Consulta de convenios y pagos | Alta | Integración | 5 tests en `CarteraTest`, `ReporteCarteraTest`, `ContribuyentesPadronesTest`, `CobrosSeguimientoTest` | Aprobado | `matriz-por-id.txt` |
| UI-01 | Estados de carga, vacío y error | Alta | Componente, E2E | `TablaCartera.test.tsx` (carga y `SinResultados`), `LoginPage.test.tsx` (error de conexión), E2E-02 (búsqueda sin coincidencias en la página de cartera: mensaje de estado vacío y sin tabla) | Aprobado | `front-componentes.txt`, `e2e.txt`; mutación sin la rama de estado vacío de `CarteraPage`: E2E-02 falla |
| AUD-01 | Auditoría de cambios relevantes | Crítica | Integración | 6 tests en `AuditoriaRegistroTest` y `AuditoriaTest` | Aprobado | `matriz-por-id.txt` |

## Escenarios de extremo a extremo (§6)

| ID | Escenario | Implementación | Resultado | Evidencia |
|---|---|---|---|---|
| E2E-01 | Iniciar sesión, consultar cartera y cerrar sesión | `front/e2e/cartera.spec.ts` | Aprobado | `e2e.txt` |
| E2E-02 | Buscar contribuyente, filtrar y abrir la ficha | `front/e2e/cartera.spec.ts` | Aprobado | `e2e.txt` |
| E2E-03 | Registrar una acción y verla en el historial | `front/e2e/gestiones.spec.ts` | Aprobado | `e2e.txt` |
| E2E-04 | Operación sin autorización bloqueada | `front/e2e/permisos.spec.ts` | Aprobado | `e2e.txt`; encontró DEF-002 |
| E2E-05 | Sincronización completa en entorno controlado | Integración, como admite el plan: `SincronizacionMensualTest::test_worker_real_ejecuta_la_mensual_y_no_repite_trabajos_duplicados` | Aprobado | `matriz-por-id.txt` |

## Otros niveles

| ID | Prueba | Resultado | Evidencia |
|---|---|---|---|
| PERF-01 | k6: 10 usuarios durante 1 minuto sobre 20.004 deudas; cartera, resumen y gestiones | Aprobado: p95 de cartera 786,59 ms (umbral 1 s), resumen 1,12 s (umbral 1,5 s), gestiones 590 ms (umbral 1 s), 0 % de errores en 1.124 peticiones | `k6.txt`, `k6-resultado.json` |
| SEG | Controles de seguridad (SAST, secretos, SCA, imágenes, DAST) | Realizados antes de este plan | `docs/seguridad/` |
| COB | Cobertura de código (meta orientativa del 70 % en servicios críticos) | Total 87,7 %. Cartera 99,1 %, Auditoría 100 %, Sincronización 93,7 % e integración institucional 93 % superan la meta; Gestiones queda en 28,4 % (ver informe final) | `cobertura-resumen.txt`, `phpunit-cobertura.xml` |
