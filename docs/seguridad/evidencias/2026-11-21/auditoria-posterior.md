# Auditoría de seguridad posterior a las correcciones

| Dato | Valor |
|---|---|
| Fecha | 2026-11-21 |
| Código auditado | `de9bbf0` más las correcciones de la rama `seguridad/escaneos` |
| Alcance | El mismo que la [auditoría inicial](auditoria-inicial.md): repositorio, historial, dependencias, imágenes de producción reconstruidas y stack de producción endurecido levantado en local |
| VM del cliente | Sin cambios: las correcciones todavía no se desplegaron. El resultado de la VM es el de la auditoría inicial hasta que se apruebe el despliegue |
| Evidencias | Carpeta [`posterior/`](posterior/) |

Se repitieron los mismos comandos, parámetros y versiones de herramientas que en la auditoría inicial.

## Resumen

| Herramienta | Critical | High | Medium | Low | Notas |
|---|---|---|---|---|---|
| Gitleaks | 0 | 0 | 0 | 0 | `.gitleaks.toml` excluye `generic-api-key` solo en `back/tests/` |
| Trivy fs (dependencias) | 0 | 0 | 0 | 0 | |
| Trivy fs (configuración) | 0 | 0 | 0 | 2 | DS-0026 (sin `HEALTHCHECK`), aceptado |
| Trivy imagen `api` | 0 | 0 | 0 | 0 | Corre como `www-data` (uid 82) |
| Trivy imagen `web` | 0 | 0 | 0 | 0 | Corre como `nginx` (uid 101) |
| composer audit | 0 | 0 | 0 | 0 | `symfony/yaml` actualizado |
| npm audit (prod) | 0 | 0 | 0 | 0 | |
| SonarQube | 0 vulnerabilidades, 0 hotspots, 0 bugs (confiabilidad A), 11 code smells. Quality gate: PASSED | | | | |
| Nmap (stack local) | El stack solo publica el puerto del proxy; nginx responde `Server: nginx`, sin versión | | | | |
| ZAP baseline con reglas de CI | 0 FAIL | | | | Queda un WARN: `style-src 'unsafe-inline'`, que Radix necesita para estilos dinámicos |
| ZAP API con sesión | 0 | 0 | 0 | 2 | Cookie `XSRF-TOKEN` sin HttpOnly (requerida por Sanctum) y `Content-Type` HTML en 404 de nginx; 119 reglas pasaron |

## Correcciones aplicadas

| Hallazgo | Corrección | Archivos |
|---|---|---|
| HAL-20261121-02 | `composer update symfony/yaml` | `back/composer.lock` |
| HAL-20261121-03, 04, 11 | `apk upgrade` en las imágenes de producción | `infra/php/Dockerfile`, `infra/nginx/Dockerfile` |
| HAL-20261121-05 | `USER www-data` en la etapa `prod` | `infra/php/Dockerfile` |
| HAL-20261121-06 | Base `nginxinc/nginx-unprivileged` y escucha en 8080 | `infra/nginx/Dockerfile`, `infra/nginx/prod.conf`, `compose.prod.yaml` |
| HAL-20261121-08 | CSP sin scripts inline, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP, COEP y CORP. El script de tema pasó a un archivo | `infra/nginx/seguridad.conf`, `front/index.html`, `front/public/tema.js` |
| HAL-20261121-09 | `server_tokens off` y `expose_php = Off` | `infra/nginx/prod.conf`, `infra/php/logging.ini` |
| HAL-20261121-10 | CORS desactivado (la app es same-origin) | `back/config/cors.php` |
| HAL-20261121-14 | `DB_PASSWORD` obligatorio en producción | `compose.prod.yaml` |
| HAL-20261121-15 | `.env` de la raíz fuera del contexto de build | `.dockerignore` |
| HAL-20261121-16 | `unset($origen)`, `void navegar(...)`, comparadores explícitos en `sort()` | `EjecucionesSincronizacion.php`, `AuditoriaPage.tsx`, `DetalleAuditoriaPanel.tsx`, `matriz.ts`, `formulario.ts` |

## Verificación funcional

| Prueba | Resultado |
|---|---|
| Tests del backend | 352 tests OK (7147 aserciones) |
| Lint y tests del frontend | oxlint sin errores; 36 tests OK |
| Build de las imágenes de producción | OK. `nginx -t` OK |
| SPA en el navegador con la CSP activa | Login, navegación y WebSocket de Reverb ("Conectado en tiempo real") funcionan, sin violaciones de CSP en consola |
| Autorización por rol | Analista y Notificador reciben 403 en Configuración; Notificador también en Auditoría |

## Veredicto por requisito

| Requisito | Veredicto | Motivo |
|---|---|---|
| SEG-SDL-01 (SAST) | Cumple | SonarQube sin vulnerabilidades, hotspots ni bugs, y en CI con quality gate |
| SEG-SDL-02 (SCA) | Cumple | Sin High ni Critical en dependencias e imágenes; SBOM CycloneDX en cada corrida de CI |
| SEG-SDL-03 (DAST) | Cumple parcialmente | ZAP sin FAIL en el stack corregido y en CI. Falta repetirlo en la VM después del despliegue, y con sesión cuando haya un usuario de prueba válido |
| SEG-CIF-01 (TLS) | No cumple | Requiere certificado y configuración en la VM (HAL-12) |
| SEG-CIF-02 (secretos) | Cumple | Gitleaks limpio en el historial completo y en CI |
| SEG-OPS-01 (hardening) | Cumple parcialmente | Corregido en el código; falta desplegarlo en la VM, y queda pendiente TLS |

## Notas de método

- **Artefacto de red en Windows:** contra `host.docker.internal:8090`, ZAP registró `Server: nginx/1.31.8` en `/`. Ese es el nginx del entorno de desarrollo, no el endurecido (1.31.7, sin versión en el header). Es un artefacto del reenvío de puertos de Docker Desktop en Windows: el mismo baseline corrido dentro de la red del compose (`http://proxy:8080`) da 0 FAIL, y es el que se guarda como evidencia. En CI (Linux) no se presenta.
- **Escaneo con sesión:** se limitó a los endpoints GET y al login. Así no se disparan sincronizaciones contra la API institucional, que está fuera de alcance, ni se cierra la sesión o se modifican usuarios durante el escaneo.
