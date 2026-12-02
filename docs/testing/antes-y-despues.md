# Estado de testing: antes y después

Comparación del estado de las pruebas antes y después de ejecutar el
[plan de implementación](../superpowers/plans/2026-12-02-plan-de-testing.md)
del Plan de Testing v1.0. Las salidas completas están en `evidencias/antes/` y
`evidencias/despues/`.

El «antes» se midió el 2 de diciembre de 2026 sobre el commit `3e75f28`, con el
stack de desarrollo (`docker compose`, base `mora_test`). El «después», el mismo
día sobre `026009f`; la cobertura se midió en el entorno aislado `mora-e2e`, con
pcov.

| Indicador | Antes | Después | Diferencia |
|---|---|---|---|
| Commit | `3e75f28` | `026009f` | 10 commits en `testing/plan-de-testing` |
| Tests PHPUnit (total) | 483 | 496 | +13 |
| Aprobados / fallidos / omitidos | 482 / 1 / 0 | 496 / 0 / 0 | DEF-001 corregido |
| Tests unitarios (suite Unit) | 28 (2 archivos, uno de ejemplo) | 30 (3 archivos) | +2 (`CatalogoPermisosTest`) |
| Tests del front con `node --test` | 33 (33 aprobados) | 33 (33 aprobados) | Sin cambios |
| Tests de componentes (Vitest + RTL) | 0 | 9 en 4 archivos | +9 |
| Tests E2E (Playwright) | 0 | 4 (E2E-01 a E2E-04) | +4; E2E-05 por integración |
| Prueba de rendimiento (k6) | No existe | `infra/k6/cartera.js`, umbrales cumplidos | Nueva |
| Cobertura total | Sin medir: la imagen dev no tiene pcov ni xdebug | 87,7 % | Medida por primera vez (pcov en el entorno aislado y en CI) |
| Cobertura de `Cartera`, `Gestiones`, `Sincronizacion` y `Auditoria` | Sin medir | 99,1 % / 28,4 % / 93,7 % / 100 % | Gestiones por debajo de la meta del 70 % |
| IDs de la matriz con test asociado (de los 18 casos de §5) | 0 etiquetados; sin test explícito: AUTH-01, AUTH-02, CAR-01 | 18 de 18 etiquetados y aprobados | Al etiquetar aparecieron más huecos: filtros de tributo, fuente y estado (CAR-02), gestiones conservadas al actualizar (SIN-04) y deuda y usuario de la acción (GES-01); todos cubiertos |
| CI de pruebas en PR | No (solo `seguridad.yml` e `imagenes.yml`) | `pruebas.yml` con jobs backend, frontend y e2e | Versionado; falta su primer run en GitHub |
| Matriz de ejecución, registro de defectos e informe | No | Sí, en `docs/testing/` | Nuevos |

## Fallos encontrados en la línea base

- `AuthSeederTest::test_actualizacion_de_instalacion_existente_no_reasigna_roles_ni_exige_cambio_password`:
  espera que el administrador de una instalación existente tenga solo
  `ver_cartera` y los permisos protegidos, pero `AuthSeeder` ahora agrega
  `exportar` y `ver_seguimiento` a propósito. El test quedó desactualizado.
  Registrado como DEF-001.

## Defectos encontrados al ejecutar el plan

- DEF-002: la API respondía 500 a una petición sin sesión que no pedía JSON.
  Lo encontró E2E-04 y quedó corregido. Detalle en
  [registro-defectos.md](registro-defectos.md).
