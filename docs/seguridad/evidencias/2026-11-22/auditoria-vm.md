# Verificación de seguridad en la VM tras el despliegue

| Dato | Valor |
|---|---|
| Fecha | 2026-11-22 |
| Versión desplegada | `390d905` (imágenes `ghcr.io/sacrifici0/sistema-mora-isj-{api,web}`) |
| Alcance | Pendientes de la [auditoría posterior del 21/11](../2026-11-21/auditoria-posterior.md) que dependían del despliegue en la VM `192.168.0.115`: TLS, SSH, hardening desplegado y DAST |
| Método | Escaneos desde la VPN (contenedores con la red del contenedor `vpn`, origen visto por la VM: `192.168.0.254`). En la VM, solo pruebas sin sesión, para no modificar datos reales |
| Procedimiento aplicado | [`docs/seguridad/hardening-vm.md`](../../hardening-vm.md) |

## Herramientas

| Herramienta | Versión | Uso | Evidencia |
|---|---|---|---|
| Nmap | 7.98 | 65 535 puertos TCP; servicios en 22, 80 y 443 con `ssl-enum-ciphers`, `ssl-cert`, `http-headers`, `ssh2-enum-algos` y `ssh-auth-methods` | `nmap-vm-todos.txt`, `nmap-vm-servicios.txt` |
| OWASP ZAP | 2.17.0 | Baseline con las reglas del CI y escaneo activo sin sesión sobre `https://192.168.0.115/sistema-mora-imsj/` | `zap/` |
| Trivy | 0.76.2 | Imágenes que corren en la VM, copiadas con `docker save` | `trivy-image-*.json` |
| Revisión manual | — | Headers, CORS, cookies, ufw, sshd, actualizaciones y usuarios de los contenedores | Este informe |

## Hallazgo nuevo y corrección

| ID | Severidad | Hallazgo | Estado |
|---|---|---|---|
| HAL-20261122-01 | Medium | `https://192.168.0.115/` redirigía a `https://192.168.0.115:8443/...`: nginx armaba la URL absoluta con su puerto interno, que no está publicado. Quien entraba a la raíz del sitio quedaba sin conexión, y el spider de ZAP no podía recorrer la app | Corregido en `390d905` con `absolute_redirect off` en `infra/nginx/prod.conf`. El CI verifica que `/` redirija a `/sistema-mora-imsj/` |
| HAL-20261122-02 | Low | TLS 1.2 aceptaba intercambio RSA estático (`TLS_RSA_*`, sin secreto perfecto hacia adelante) y modos CBC | Corregido en `390d905`: perfil «intermediate» de Mozilla (ECDHE con GCM o ChaCha20) |

## Resultados

| Control | Resultado |
|---|---|
| Puertos (65 535 TCP) | Abiertos solo 22, 80 y 443. Antes: 22 y 80 |
| HTTP | El 80 responde 301 a `https://` |
| TLS | TLS 1.2 y 1.3; TLS 1.1 rechazado. 6 cifrados, todos con ECDHE o X25519MLKEM768 y AEAD; calificación A de Nmap. Certificado autofirmado RSA 2048 / SHA-256 para `192.168.0.115` y `127.0.0.1`, `CA:FALSE`, vence el 24/02/2029 |
| WebSocket | Reverb responde 101 por `wss://` |
| Headers | CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP, COEP y CORP presentes. `Server: nginx` sin versión y sin `X-Powered-By` |
| CORS | Un `OPTIONS` desde otro origen no recibe headers `Access-Control-*` |
| Cookies | Sesión con `secure`, `httponly` y `samesite=lax`; `XSRF-TOKEN` con `secure` (sin `httponly`, la lee Sanctum) |
| CSRF | El login sin token devuelve 419 desde los dos orígenes configurados |
| SSH | Desde la VPN solo ofrece `publickey`. ufw: 22 permitido solo desde `192.168.0.254` (VPN) y `192.168.0.56` (equipo LAN que entra con contraseña, por `Match Address`). `PermitRootLogin prohibit-password`, `MaxAuthTries 3` |
| Sistema | `unattended-upgrades` activo, sin actualizaciones de seguridad pendientes |
| Contenedores | `api`, workers, scheduler y Reverb corren como `www-data`; el proxy como `nginx`. PostgreSQL usa la imagen oficial (el servidor corre como `postgres`) |
| Trivy imágenes `390d905` | `api`: 0 vulnerabilidades. `web`: 0 vulnerabilidades |
| ZAP baseline | 0 FAIL, 6 WARN, 62 reglas pasaron |
| ZAP activo sin sesión | 0 FAIL, 4 WARN, 139 reglas pasaron. Sin inyecciones ni errores 500 |

### Alertas de ZAP

| Alerta | Riesgo | Tratamiento |
|---|---|---|
| CSP: `style-src 'unsafe-inline'` (10055) | Medium | Aceptada: Radix la necesita para estilos dinámicos (igual que en la auditoría del 21/11) |
| Bypassing 403 (40038) en `/assets%20/` | Medium | Falso positivo (HAL-20261121-17): responde el fallback de la SPA |
| Proxy Disclosure (40025) | Medium | Aceptada: solo identifica `nginx`, sin versión, lo mismo que expone el header `Server` |
| Falta `Strict-Transport-Security` (10035) | Low | Aceptada mientras la app se publique por IP: los navegadores ignoran HSTS en hosts que son direcciones IP (RFC 6797, 8.1.1). Se agrega con el nombre y el certificado institucionales |
| Suspicious Comments, Modern Web Application, Cache-control, Non-Storable Content | Informativo | Sin acción: código minificado de librerías y comportamiento esperado de la SPA |

## Veredicto por requisito

| Requisito | Antes (21/11) | Ahora | Motivo |
|---|---|---|---|
| SEG-CIF-01 (TLS) | No cumple | Cumple | HTTPS/WSS en la VM, HTTP solo redirige, servicios internos sin puertos publicados. Pendiente menor: certificado de la CA institucional y HSTS con un nombre de host |
| SEG-OPS-01 (hardening) | Cumple parcialmente | Cumple | Correcciones desplegadas y verificadas en la VM, SSH restringido por origen y solo con clave |
| SEG-SDL-03 (DAST) | Cumple parcialmente | Cumple parcialmente | ZAP sin FAIL en la VM. Falta el escaneo con sesión en la VM (HAL-20261121-18): requiere un usuario de prueba acordado, para no operar con cuentas reales |
| HAL-20261121-12 (sin TLS) | Abierto | Cerrado | Ver SEG-CIF-01 |
| HAL-20261121-13 (SSH expuesto) | A revisar | Cerrado | ufw por origen y solo clave pública. Mejora posible: acotar en la FortiGate el acceso al 22 a los usuarios del grupo, porque `192.168.0.254` agrupa a toda la VPN |

## Pendientes

- Escaneo de ZAP con sesión en la VM con un usuario de prueba acordado (SEG-SDL-03, HAL-20261121-18).
- Certificado emitido por la CA de la Intendencia para un nombre de host, y con él HSTS.
- Identificar al equipo `192.168.0.56` y, si corresponde, pasarlo a clave pública para apagar del todo el ingreso con contraseña.
- Pedir a la Intendencia que cambie la contraseña de `utec2`, que circuló por chat junto con las credenciales de la VPN y de la API institucional.
