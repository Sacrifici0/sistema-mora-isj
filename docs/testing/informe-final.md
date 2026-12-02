# Informe final de testing

Informe de ejecución y cierre del Plan de Testing v1.0 del Sistema de Gestión
de Morosidad (sección 14 del plan).

| Campo | Detalle |
|---|---|
| Fecha | 2 de diciembre de 2026 |
| Versión probada | Rama `testing/plan-de-testing`, commit `026009f` (base: `3e75f28`, versión 1.1.0) |
| Entornos | Desarrollo local (`docker compose`, base `mora_test`) y entorno aislado `mora-e2e` (puerto 8090, datos sintéticos) |
| Detalle por caso | [matriz-ejecucion.md](matriz-ejecucion.md) |
| Defectos | [registro-defectos.md](registro-defectos.md) |

## Resultado

| Tipo | Planificados | Ejecutados | Aprobados | Fallidos | Bloqueados |
|---|---|---|---|---|---|
| Casos priorizados (§5) | 18 | 18 | 18 | 0 | 0 |
| Escenarios E2E (§6) | 5 | 5 | 5 | 0 | 0 |
| Rendimiento (PERF-01) | 1 | 1 | 1 | 0 | 0 |

Suites automatizadas al cierre:

| Suite | Tests | Resultado |
|---|---|---|
| PHPUnit (unitarias e integración) | 496 | 496 aprobados |
| Front, `node --test` | 33 | 33 aprobados |
| Componentes, Vitest + Testing Library | 9 | 9 aprobados |
| E2E, Playwright | 4 | 4 aprobados |
| Rendimiento, k6 | 4 umbrales | 4 cumplidos |

## Defectos por severidad

| Severidad | Encontrados | Cerrados | Abiertos |
|---|---|---|---|
| Crítica | 0 | 0 | 0 |
| Alta | 0 | 0 | 0 |
| Media | 1 (DEF-002) | 1 | 0 |
| Baja | 1 (DEF-001) | 1 | 0 |

- **DEF-002:** la API respondía 500 a una petición sin sesión que no pedía
  JSON. Lo encontró E2E-04 y quedó corregido con un test de regresión.
- **DEF-001:** un test desactualizado respecto del seeder de permisos.

## Cobertura

Medida con pcov sobre `app/`: **87,7 %** de las sentencias (5.243 de 5.979).

| Servicio crítico | Cobertura | Meta orientativa del 70 % |
|---|---|---|
| `Services/Auditoria` | 100 % | Cumple |
| `Services/Cartera` | 99,1 % | Cumple |
| `Services/Sincronizacion` | 93,7 % | Cumple |
| `Integrations/Institucional` | 93 % | Cumple |
| `Services/Gestiones` | 28,4 % | No cumple |

En `Services/Gestiones`, el registro y el historial de gestiones (lo que cubren
GES-01 a GES-03) superan el 75 %. Quedan sin pruebas la edición, la validación
y la observación de gestiones (`ActualizarGestionService` y
`RevisarGestionService`), la consulta de cobros de una gestión y la
configuración del seguimiento de cobros. Esas funciones no forman parte de la
matriz del plan, pero son operaciones de negocio y quedan como riesgo residual.

## Criterios de salida (§11)

| Criterio | Estado |
|---|---|
| 100 % de casos críticos ejecutados y aprobados | Cumple: 14 casos críticos de 14 |
| Sin defectos críticos o altos abiertos | Cumple: no se encontraron |
| Flujos principales validados y evidencias archivadas | Cumple: 5 escenarios E2E; evidencias en `evidencias/despues/` |
| Sin pérdida ni duplicación de datos en sincronización repetida | Cumple: SIN-02 y SIN-04 |
| Permisos, auditoría y trazabilidad verificados | Cumple: AUTH-03, AUD-01, GES-03 y E2E-04 |
| Desviaciones y riesgos residuales documentados | Cumple: secciones siguientes |

## Desviaciones respecto del plan

- **Herramientas:** el front mantiene sus 33 pruebas con `node --test` y suma
  Vitest + Testing Library solo para componentes.
- **E2E-05:** se cubre con una prueba de integración con el worker real, como
  admite el plan si no hay interfaz.
- **Integración continua:** el workflow `.github/workflows/pruebas.yml` (jobs
  backend, frontend y e2e) está versionado pero todavía no corrió en GitHub,
  porque la rama no se publicó. Falta además marcar los checks como
  obligatorios en las reglas de rama de `main` y `development`.
- **Umbrales de rendimiento:** el plan no fija valores. Los de k6 (p95 de 1 s
  para cartera y gestiones, 1,5 s para el resumen, menos de 1 % de errores) son
  una propuesta a validar con el equipo.

## Limitaciones

- No incluye pruebas de penetración profesionales externas ni validación
  contable oficial (fuera de alcance según §3).
- La prueba de rendimiento corrió sobre el stack de desarrollo (con
  `APP_DEBUG` y sin la configuración de producción) en Docker Desktop. Los
  tiempos son una referencia pesimista, no una medición de producción.
- La API externa se probó siempre simulada (`Http::fake`); no se verificó
  contra el servicio real de la Intendencia.
- Solo se probó con Chromium.

## Riesgos residuales

1. Edición, validación y observación de gestiones sin pruebas automatizadas
   (cobertura del 28,4 % en `Services/Gestiones`).
2. El primer run del workflow en GitHub puede necesitar ajustes de entorno
   (extensiones de PHP, UID/GID del runner).
3. El resumen de cartera es la consulta más lenta (p95 de 1,12 s con 20.004
   deudas): conviene vigilarlo si el volumen real es mucho mayor.

## Decisión de aceptación

Se cumplen todos los criterios de salida de §11. **Se propone aceptar la
versión** con los riesgos residuales indicados, y priorizar pruebas para la
edición y validación de gestiones en la próxima iteración.

## Antes y después

La comparación completa está en [antes-y-despues.md](antes-y-despues.md).
