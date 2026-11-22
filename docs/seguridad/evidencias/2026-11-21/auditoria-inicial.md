# Auditoría de seguridad inicial

| Dato | Valor |
|---|---|
| Fecha | 2026-11-21 |
| Commit auditado | `de9bbf0` (rama `development`) |
| Alcance | Repositorio completo (código, historial, dependencias, Dockerfiles, compose), imágenes de producción construidas desde ese commit, entorno local (`http://localhost:8080`) y VM del cliente (`192.168.0.115`, a través de la VPN) |
| Autorización | Pedido explícito del responsable del proyecto en la sesión del 2026-11-21. En la VM solo se permitieron pruebas pasivas y activas sin sesión, para no modificar datos reales |
| Fuera de alcance | `servicios.sanjose.gub.uy`, GeoPagos, SUCIVE y pruebas de denegación de servicio |
| Evidencias | Carpeta [`inicial/`](inicial/) |

## Herramientas

| Herramienta | Versión | Uso | Evidencia |
|---|---|---|---|
| Gitleaks | 8.30.1 | Secretos en el árbol y en los 158 commits del historial | `gitleaks.json` |
| Trivy | 0.76.2 | SCA y mala configuración del repo (`fs`), imágenes `api` y `web`, SBOM CycloneDX | `trivy-fs.json`, `trivy-image-*.json`, `sbom.cdx.json` |
| composer audit / npm audit | Composer 2, npm 10 | Control cruzado de la SCA | `composer-audit.json`, `npm-audit.json` |
| SonarQube Community | 26.11.0 | SAST de `back/app`, `back/routes`, `back/config`, `back/database` y `front/src` (21 356 líneas) | `sonar-issues.json`, `sonar-medidas.json` |
| Nmap | 7.98 | Top 1000 puertos TCP con detección de versión, después los 65 535 puertos de la VM | `nmap-vm-*.txt` |
| OWASP ZAP | 2.17.0 | Baseline pasivo y escaneo activo sin sesión sobre la VM. Sobre el stack de producción construido desde `de9bbf0` y levantado en local: baseline con las reglas del CI y escaneo activo de API con sesión de Administrador (46 endpoints GET más el login) | `zap/` |

## Resumen

| Herramienta | Critical | High | Medium | Low | Falsos positivos |
|---|---|---|---|---|---|
| Gitleaks | 0 | 0 | 0 | 0 | 14 |
| Trivy fs (dependencias) | 0 | 0 | 0 | 0 | 0 |
| Trivy fs (configuración) | 0 | 2 | 0 | 2 | 0 |
| Trivy imagen `api` | 0 | 1 | 0 | 0 | 0 |
| Trivy imagen `web` | 0 | 4 | 8 | 4 | 0 |
| composer audit | 0 | 1 | 1 (sin severidad) | 0 | 0 |
| npm audit (prod) | 0 | 0 | 0 | 0 | 0 |
| SonarQube | 0 vulnerabilidades, 0 hotspots; 5 bugs (4 críticos de confiabilidad), 11 code smells. Quality gate: PASSED | | | | |
| Nmap VM | Abiertos 22/tcp (OpenSSH 9.6p1) y 80/tcp (nginx 1.31.9). 443 cerrado | | | | |
| ZAP VM | 0 | 0 | 4 | 6 | 3 |
| ZAP local, baseline con reglas de CI | 5 FAIL (headers y versión) | | | | |
| ZAP local (API con sesión) | 0 | 1 | 1 | 4 | 1 |

En el escaneo activo de ZAP no aparecieron inyecciones (SQL, XSS, SSTI, comandos ni path traversal) ni errores 500, ni en la VM ni en el entorno local: 134 y 114 reglas pasaron, respectivamente.

La primera corrida del escaneo con sesión (`zap/local-api-sin-sesion-efectiva.*`) no llegó a autenticarse: ZAP partía la opción `-z` por espacios y la cookie de sesión no viajaba, así que el API respondió 401. Se repitió con la cookie sin espacios (`zap/local-api-activo-sesion.*`): sin 401, solo 404, 422 de validación, 419 y 405. Además, la autorización por rol se verificó a mano: Analista y Notificador reciben 403 en `/api/configuracion/usuarios`, y Notificador también en `/api/auditoria`.

## Hallazgos

| ID | Herramienta | Severidad | Hallazgo | Evaluación |
|---|---|---|---|---|
| HAL-20261121-01 | Gitleaks | — | 14 coincidencias `generic-api-key` en `back/tests/Feature/{UsuariosApiTest,SeguridadCuentaTest,AuthSeederTest}.php` | Falso positivo: son contraseñas inventadas para probar validaciones |
| HAL-20261121-02 | composer audit | High | `symfony/yaml` 8.0.15: CVE-2026-109413 (recursión sin límite) y CVE-2026-123792 (tiempos de parseo exponenciales) | Real. Solo la usa `laravel/sail` (desarrollo); `composer audit --no-dev` sale limpio |
| HAL-20261121-03 | Trivy imagen | High | `libxml2` 2.13.9-r2 (CVE-2026-86144) en `api` y `web` | Real; hay arreglo (2.13.9-r3) |
| HAL-20261121-04 | Trivy imagen | High | `libxslt` 1.1.43-r3 (CVE-2026-125350, CVE-2026-87636, CVE-2026-9947) en `web`, más 8 Medium y 4 Low de Alpine | Real; hay arreglo |
| HAL-20261121-05 | Trivy config | High | DS-0002: la imagen PHP de producción corre como root (sin `USER`) | Real |
| HAL-20261121-06 | Trivy config | High | DS-0002: la imagen nginx corre como root | Real |
| HAL-20261121-07 | Trivy config | Low | DS-0026: los Dockerfiles no tienen `HEALTHCHECK` | Aceptado: la salud se controla desde compose |
| HAL-20261121-08 | ZAP | Medium | Faltan headers de seguridad en la VM: CSP, anti-clickjacking, `X-Content-Type-Options`, `Permissions-Policy`, COOP/COEP/CORP | Real |
| HAL-20261121-09 | ZAP / Nmap | Low | Divulgación de versión: `Server: nginx/1.31.9` (VM) y `X-Powered-By: PHP/8.4.28` (API) | Real |
| HAL-20261121-10 | ZAP | Medium | El API responde `Access-Control-Allow-Origin: *` (CORS por defecto de Laravel, sin `config/cors.php`) | Real. La SPA es same-origin y no necesita CORS |
| HAL-20261121-11 | ZAP | High | "nginx Version with Known Vulnerabilities": nginx 1.31.8 del entorno de desarrollo | Real para la imagen base sin actualizar; se resuelve con imágenes actualizadas y `server_tokens off` |
| HAL-20261121-12 | ZAP / Nmap | Medium | La VM se sirve solo por HTTP: el 443 está cerrado y no hay TLS | Real. Incumple SEG-CIF-01. Requiere un cambio en el servidor |
| HAL-20261121-13 | Nmap | Informativo | SSH (22/tcp) expuesto en la red de la VM | A revisar: solo se alcanza por la VPN. Conviene restringirlo por origen en el FortiGate |
| HAL-20261121-14 | Revisión manual | Medium | `compose.prod.yaml` usa `secret` como contraseña por defecto de PostgreSQL si falta `DB_PASSWORD` | Real |
| HAL-20261121-15 | Revisión manual | Low | `.dockerignore` no excluye el `.env` de la raíz | Real (sin impacto actual: los Dockerfiles no lo copian) |
| HAL-20261121-16 | SonarQube | Bug crítico / mayor | Variable por referencia sin `unset` tras `foreach` (`EjecucionesSincronizacion.php:166`), promesa sin manejar (`AuditoriaPage.tsx:38`), 3 `sort()` sin comparador | Real (confiabilidad, no seguridad) |
| HAL-20261121-17 | ZAP | Medium / Info | "Bypassing 403" en `/assets%20/`, "Suspicious Comments" en el bundle, cookie `XSRF-TOKEN` sin HttpOnly | Falsos positivos: el primero es el fallback de la SPA, el segundo es código minificado de una librería, y Sanctum necesita que JS lea `XSRF-TOKEN` (la cookie de sesión sí es HttpOnly) |
| HAL-20261121-18 | ZAP | Bloqueado | No se pudo hacer el baseline con sesión en la VM: la API rechazó las credenciales del usuario de prueba («Las credenciales no son válidas.») | No se reintentó, para no activar el bloqueo por intentos |

## Veredicto por requisito

| Requisito | Veredicto | Motivo |
|---|---|---|
| SEG-SDL-01 (SAST) | Cumple parcialmente | Sin vulnerabilidades ni hotspots, pero sin SAST en CI y con 5 bugs abiertos |
| SEG-SDL-02 (SCA) | No cumple | Hay High sin tratar en dependencias e imágenes (HAL-02, 03, 04) y no hay SCA en CI |
| SEG-SDL-03 (DAST) | Cumple parcialmente | DAST ejecutado por primera vez; los hallazgos siguen abiertos |
| SEG-CIF-01 (TLS) | No cumple | La VM solo sirve HTTP (HAL-12) |
| SEG-CIF-02 (secretos) | Cumple | Ningún secreto real en el árbol ni en el historial |
| SEG-OPS-01 (hardening) | No cumple | Contenedores como root, headers ausentes, versiones expuestas, contraseña por defecto (HAL-05, 06, 08, 09, 14) |
