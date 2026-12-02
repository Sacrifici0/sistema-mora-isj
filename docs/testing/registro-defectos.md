# Registro de defectos

Incidencias encontradas al ejecutar el Plan de Testing v1.0 (sección 8). Las
severidades siguen la tabla del plan: Crítica, Alta, Media y Baja.

## DEF-001: expectativa desactualizada en `AuthSeederTest`

| Campo | Detalle |
|---|---|
| Módulo | Seguridad (roles y permisos) |
| Entorno | Desarrollo local, `docker compose`, base `mora_test` |
| Versión / commit | `3e75f28` (línea base) |
| Precondiciones | Instalación existente con el rol ADMINISTRADOR ya creado |
| Pasos | `php artisan test --filter=AuthSeederTest` |
| Resultado esperado | El test pasa |
| Resultado obtenido | Falla: espera que el administrador tenga solo `ver_cartera` y los permisos protegidos, pero `AuthSeeder` también le asigna `exportar` y `ver_seguimiento` |
| Severidad | Baja: el código hace lo correcto (el comentario del seeder lo pide así) y el test quedó viejo |
| Responsable | Equipo |
| Estado | Cerrado en `ccff83a` (se actualizó la expectativa del test) |

## DEF-002: la API responde 500 sin sesión si la petición no pide JSON

| Campo | Detalle |
|---|---|
| Módulo | Autenticación (API) |
| Entorno | Entorno aislado `mora-e2e`, puerto 8090 |
| Versión / commit | `6a4bed7` |
| Precondiciones | Petición sin sesión reconocida por Sanctum y sin `Accept: application/json` |
| Pasos | `curl -i http://localhost:8090/api/auditoria` sin cabeceras, o una petición directa de Playwright (E2E-04) |
| Resultado esperado | 401 sin información interna |
| Resultado obtenido | 500 `Route [login] not defined`. Con `APP_DEBUG=true` la respuesta incluye la traza; en producción es un 500 genérico. No expone datos de negocio |
| Severidad | Media: la operación queda protegida, pero responde un error de servidor y puede exponer la traza en ambientes con depuración activa |
| Responsable | Equipo |
| Estado | Cerrado en `8619ff9` (`redirectGuestsTo` sin redirección y errores de `api/*` siempre en JSON). Test de regresión: `AutenticacionTest::test_api_sin_sesion_responde_401_aunque_no_pida_json` |
