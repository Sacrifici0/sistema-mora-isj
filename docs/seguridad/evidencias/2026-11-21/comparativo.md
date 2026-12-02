# Comparativo de la auditoría de seguridad: antes y después

Resume la [auditoría inicial](auditoria-inicial.md) sobre `de9bbf0` y la [auditoría posterior](auditoria-posterior.md) con las correcciones aplicadas.

## Hallazgos High o Critical por herramienta

| Herramienta | Antes | Después |
|---|---|---|
| Gitleaks (secretos reales) | 0 (14 falsos positivos) | 0 |
| Trivy fs, dependencias | 0 | 0 |
| Trivy fs, configuración | 2 High | 0 |
| Trivy imagen `api` | 1 High | 0 |
| Trivy imagen `web` | 4 High, 8 Medium, 4 Low | 0 |
| composer audit | 1 High, 1 sin severidad | 0 |
| npm audit | 0 | 0 |
| SonarQube | 0 vulnerabilidades, 5 bugs (confiabilidad D) | 0 vulnerabilidades, 0 bugs (confiabilidad A) |
| ZAP baseline, reglas de CI | 5 FAIL | 0 FAIL |
| ZAP API con sesión | 1 High, 1 Medium, 4 Low | 0 High, 0 Medium, 2 Low (falsos positivos aceptados) |

## Estado de cada hallazgo

| ID | Severidad | Estado |
|---|---|---|
| HAL-20261121-01 | — | Falso positivo, documentado en `.gitleaks.toml` |
| HAL-20261121-02 | High | Corregido |
| HAL-20261121-03 | High | Corregido |
| HAL-20261121-04 | High | Corregido |
| HAL-20261121-05 | High | Corregido |
| HAL-20261121-06 | High | Corregido |
| HAL-20261121-07 | Low | Aceptado: la salud se controla desde compose |
| HAL-20261121-08 | Medium | Corregido en el código; **pendiente de desplegar en la VM** |
| HAL-20261121-09 | Low | Corregido en el código; **pendiente de desplegar en la VM** |
| HAL-20261121-10 | Medium | Corregido |
| HAL-20261121-11 | High | Corregido (imagen actualizada y sin versión expuesta) |
| HAL-20261121-12 | Medium | **Pendiente**: TLS en la VM, requiere certificado y aprobación |
| HAL-20261121-13 | Informativo | **Pendiente**: restringir SSH por origen en el FortiGate |
| HAL-20261121-14 | Medium | Corregido. **Antes de desplegar**, el `.env` de la VM tiene que definir `DB_PASSWORD` |
| HAL-20261121-15 | Low | Corregido |
| HAL-20261121-16 | Bug | Corregido |
| HAL-20261121-17 | — | Falsos positivos documentados |
| HAL-20261121-18 | — | **Bloqueado**: hace falta un usuario de prueba válido en la VM |

## Requisitos

| Requisito | Antes | Después |
|---|---|---|
| SEG-SDL-01 (SAST) | Cumple parcialmente | Cumple |
| SEG-SDL-02 (SCA) | No cumple | Cumple |
| SEG-SDL-03 (DAST) | Cumple parcialmente | Cumple parcialmente (falta repetirlo en la VM después del despliegue) |
| SEG-CIF-01 (TLS) | No cumple | No cumple |
| SEG-CIF-02 (secretos) | Cumple | Cumple |
| SEG-OPS-01 (hardening) | No cumple | Cumple parcialmente |

## Riesgos residuales

- **R-01, R-11 ([matriz de riesgos](../../matriz-riesgos.md)):** sin TLS, la VM sigue mandando por HTTP las credenciales y la cookie de sesión. Mitigación parcial: el tráfico solo circula dentro de la VPN.
- **R-10:** el pipeline de seguridad bloquea dependencias, imágenes y secretos con High o Critical. Como las imágenes base usan tags flotantes, cada build puede traer CVE nuevos; el job `imagenes` del CI los detecta antes de publicar.
- **Despliegue en la VM:** con la nueva imagen web, el proxy escucha en el puerto 8080 del contenedor. `compose.prod.yaml` ya lo mapea, pero si el servidor tiene un override propio hay que ajustarlo.

## Integración continua

`.github/workflows/seguridad.yml` corre cinco jobs en cada push y pull request a `main` y `development`:

- `secretos`: Gitleaks;
- `dependencias`: Trivy `fs` y SBOM;
- `imagenes`: Trivy `image`;
- `sast`: SonarQube efímero con quality gate;
- `dast`: stack de producción, Nmap y ZAP baseline.
