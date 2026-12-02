# Estado de testing: antes y después

Comparación del estado de las pruebas antes y después de ejecutar el
[plan de implementación](../superpowers/plans/2026-12-02-plan-de-testing.md)
del Plan de Testing v1.0. Las salidas completas están en `evidencias/antes/` y
`evidencias/despues/`.

El «antes» se midió el 2 de diciembre de 2026 sobre el commit `3e75f28`, con el
stack de desarrollo (`docker compose`, base `mora_test`).

| Indicador | Antes | Después | Diferencia |
|---|---|---|---|
| Commit | `3e75f28` | | |
| Tests PHPUnit (total) | 483 | | |
| Aprobados / fallidos / omitidos | 482 / 1 / 0 | | |
| Tests unitarios (suite Unit) | 28 (2 archivos, uno de ejemplo) | | |
| Tests del front con `node --test` | 33 (33 aprobados) | | |
| Tests de componentes (Vitest + RTL) | 0 | | |
| Tests E2E (Playwright) | 0 | | |
| Prueba de rendimiento (k6) | No existe | | |
| Cobertura total | Sin medir: la imagen dev no tiene pcov ni xdebug | | |
| Cobertura de `Cartera`, `Gestiones`, `Sincronizacion` y `Auditoria` | Sin medir | | |
| IDs de la matriz con test asociado (de los 18 casos de §5) | 0 etiquetados; sin test explícito: AUTH-01, AUTH-02, CAR-01 | | |
| CI de pruebas en PR | No (solo `seguridad.yml` e `imagenes.yml`) | | |
| Matriz de ejecución, registro de defectos e informe | No | | |

## Fallos encontrados en la línea base

- `AuthSeederTest::test_actualizacion_de_instalacion_existente_no_reasigna_roles_ni_exige_cambio_password`:
  espera que el administrador de una instalación existente tenga solo
  `ver_cartera` y los permisos protegidos, pero `AuthSeeder` ahora agrega
  `exportar` y `ver_seguimiento` a propósito. El test quedó desactualizado.
  Registrado como DEF-001.
