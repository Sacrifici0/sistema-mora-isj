# Informe de infraestructura de producción

**Sistema de Gestión de Morosidad**

| Dato | Valor |
|---|---|
| Fecha de relevamiento | 02/12/2026 02:09 UTC |
| Servidor | `utec2@192.168.0.115` |
| Carpeta de despliegue | `/home/utec2/sistema-mora-imsj` |
| URL de la aplicación | `https://192.168.0.115/sistema-mora-imsj/` |
| Versión desplegada | Imágenes con etiqueta `390d905db27cafcce22433a500e4130230c2b233`, el commit «Proxy: redirecciones relativas y cifrados TLS 1.2 con secreto perfecto hacia adelante» |
| Salida original | [`infraestructura-produccion.txt`](infraestructura-produccion.txt) |

## 1. Esquema de la infraestructura

```mermaid
flowchart TB
    usuario["Usuario<br/>(navegador)"]
    fortigate["FortiGate<br/>192.168.0.254<br/>VPN institucional"]

    subgraph vm["VM 192.168.0.115 · Ubuntu 24.04.4 LTS · KVM · 1 vCPU · 3,8 GiB RAM"]
        ufw["ufw<br/>22 solo desde .254 y .56<br/>80 y 443 abiertos"]

        subgraph docker["Docker 29.1.3 · proyecto sistema-mora-imsj · red sistema-mora-imsj_default"]
            proxy["proxy (nginx)<br/>80 → 8080: redirige a HTTPS<br/>443 → 8443: TLS 1.2/1.3"]
            api["api<br/>PHP-FPM :9000<br/>Laravel"]
            reverb["reverb<br/>WebSockets :8080"]
            worker["worker<br/>cola default"]
            winst["worker-institucional<br/>cola institucional"]
            wcob["worker-cobros<br/>cola institucional-cobros"]
            sched["scheduler<br/>schedule:work"]
            db[("db<br/>PostgreSQL 17<br/>:5432 interno")]
        end

        vol[("Volumen<br/>sistema-mora-imsj_pgdata")]
        env["./.env (solo lectura)<br/>./certs (solo lectura)"]
    end

    usuario -- "HTTPS" --> fortigate
    fortigate -- "443" --> proxy
    fortigate -. "SSH 22" .-> ufw
    proxy -- "/sistema-mora-imsj/api, /sanctum<br/>FastCGI" --> api
    proxy -- "/sistema-mora-imsj/app/<br/>WebSocket" --> reverb
    api --> db
    worker --> db
    winst --> db
    wcob --> db
    sched --> db
    reverb --> db
    api -. "eventos" .-> reverb
    db --- vol
    env -.- docker
```

Todos los contenedores de Laravel (`api`, `worker`, `worker-institucional`, `worker-cobros`,
`scheduler` y `reverb`) usan la misma imagen `sistema-mora-isj-api` y montan el mismo `.env`.
Las colas, la caché y las sesiones se guardan en PostgreSQL. No hay Redis.

## 2. Sistema operativo y recursos

| Recurso | Valor |
|---|---|
| Sistema operativo | Ubuntu 24.04.4 LTS (Noble Numbat) |
| Virtualización | KVM, CPU «QEMU Virtual CPU version 2.5+» |
| CPU | 1 vCPU x86_64 |
| Memoria | 3,8 GiB total; 1,0 GiB en uso; 2,8 GiB disponibles |
| Swap | 3,8 GiB, prácticamente sin uso (1,5 MiB) |
| Disco raíz (LVM) | 48 GB total; 12 GB usados (25 %); 35 GB libres |
| `/boot` | 2,0 GB total; 200 MB usados (11 %) |

Vulnerabilidades de CPU que el kernel informa sin mitigar: MDS («no microcode»), Spec store
bypass y MMIO stale data. Las mitigaciones dependen del microcode y la configuración del
hipervisor, no de la VM.

## 3. Docker

| Componente | Versión |
|---|---|
| Docker Engine | 29.1.3 (paquete de Ubuntu) |
| Docker Compose | 2.40.3 |
| Proyecto | `sistema-mora-imsj`, `running(8)`, archivo `compose.prod.yaml` |

## 4. Servicios desplegados

Los 8 contenedores estaban levantados desde hacía 9 días. Todos tienen `restart: unless-stopped`.

| Servicio | Imagen | Comando | Puertos |
|---|---|---|---|
| `proxy` | `sistema-mora-isj-web:390d905…` | nginx | 80→8080 y 443→8443 publicados |
| `api` | `sistema-mora-isj-api:390d905…` | PHP-FPM | 9000 interno |
| `worker` | `sistema-mora-isj-api:390d905…` | `queue:work --tries=3` | — |
| `worker-institucional` | `sistema-mora-isj-api:390d905…` | `queue:work institucional --queue=institucional --tries=1 --timeout=600 --memory=256`, `memory_limit=512M` | — |
| `worker-cobros` | `sistema-mora-isj-api:390d905…` | `queue:work institucional --queue=institucional-cobros --tries=1 --timeout=600` | — |
| `scheduler` | `sistema-mora-isj-api:390d905…` | `schedule:work` | — |
| `reverb` | `sistema-mora-isj-api:390d905…` | `reverb:start --host=0.0.0.0 --port=8080` | 8080 interno |
| `db` | `postgres:17-alpine` | PostgreSQL | 5432 interno; estado *healthy* |

Los dos workers institucionales tienen `stop_grace_period: 21630s` (6 horas) para no cortar
una sincronización larga en un reinicio.

### Imágenes

| Repositorio | Etiqueta | Tamaño |
|---|---|---|
| `ghcr.io/sacrifici0/sistema-mora-isj-api` | `390d905…` | 232 MB |
| `ghcr.io/sacrifici0/sistema-mora-isj-web` | `390d905…` | 31,9 MB |
| `postgres` | `17-alpine` | 117 MB |

### Redes y volúmenes

- Red: `sistema-mora-imsj_default` (bridge). Además están las redes por defecto de Docker (`bridge`, `host` y `none`).
- Volumen: `sistema-mora-imsj_pgdata` con los datos de PostgreSQL.
- Montajes del host: `./.env` en los contenedores de Laravel y `./certs` en el proxy, ambos en solo lectura.

## 5. Proxy (nginx)

| Aspecto | Configuración |
|---|---|
| HTTP (8080) | Redirección 301 a HTTPS |
| HTTPS (8443) | HTTP/2, TLS 1.2 y 1.3, certificado autofirmado en `/etc/nginx/certs` |
| Cifrados TLS 1.2 | Perfil *intermediate* de Mozilla: solo ECDHE con AES-GCM o ChaCha20-Poly1305 |
| `server_tokens` | `off` |
| Tamaño máximo de subida | 20 MB |
| Usuario | Sin root, por eso escucha en 8080 y 8443 dentro del contenedor |

Ruteo:

| Ruta | Destino |
|---|---|
| `/` | 302 a `/sistema-mora-imsj/` |
| `/sistema-mora-imsj/api/…` y `/sistema-mora-imsj/sanctum/…` | `api:9000` por FastCGI, timeout de 120 s |
| `/sistema-mora-imsj/app/` | `reverb:8080` por WebSocket, timeout de 60 min |
| `/sistema-mora-imsj/assets/…` | Archivos estáticos con caché de 1 año (`immutable`) |
| `/sistema-mora-imsj/…` | SPA, con `index.html` como respaldo |

Cabeceras de seguridad: `Content-Security-Policy` (sin scripts inline), `X-Frame-Options: DENY`,
`X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`,
`Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy` y `Cross-Origin-Embedder-Policy`.

## 6. Configuración de la aplicación

| Variable | Valor |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://192.168.0.115/sistema-mora-imsj` |
| `DB_CONNECTION` / `DB_HOST` / `DB_PORT` | `pgsql` / `db` / `5432` |
| `SESSION_DRIVER` | `database` |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `database` |
| `BROADCAST_CONNECTION` | `reverb` |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | `reverb` / `8080` / `http` (tráfico interno; afuera lo cifra el proxy) |

El relevamiento no muestra secretos: no incluye `APP_KEY`, las contraseñas ni las claves de Reverb.

## 7. Colas

| Conexión | Driver | Tabla | Cola | `retry_after` | Consumida por |
|---|---|---|---|---|---|
| `database` (por defecto) | database | `jobs` | `default` | 90 s | `worker` |
| `institucional` | database | `jobs` | `institucional` | 21 660 s | `worker-institucional` |
| `institucional` | database | `jobs` | `institucional-cobros` | 21 660 s | `worker-cobros` |

Los lotes se guardan en `job_batches` y los trabajos fallidos en `failed_jobs` (PostgreSQL).

## 8. Tareas programadas

| Cron | Comando | Frecuencia |
|---|---|---|
| `0 0 1 * *` | `auditoria:particiones` | El primer día de cada mes, a las 00:00 |
| `* * * * *` | `sincronizacion:recuperar` | Cada minuto |
| `* * * * *` | `revisiones:encolar-cobros` | Cada minuto |
| `* * * * *` | `sincronizacion:mensual` | Cada minuto |
| `0 6 * * *` | `sincronizacion:ejecutar` | Todos los días a las 06:00 |
| `30 2 * * *` | `cortes:generar` | Todos los días a las 02:30 |

## 9. Seguridad de red

Según [`hardening-vm.md`](../../hardening-vm.md); este relevamiento no lo verificó:

- ufw deniega todo lo entrante por defecto. El puerto 22 solo se acepta desde `192.168.0.254` (FortiGate, VPN) y `192.168.0.56` (equipo de la LAN); 80 y 443 están abiertos.
- SSH solo acepta clave para las conexiones que llegan por la VPN.
- Docker publica 80 y 443 con sus propias reglas de iptables. PostgreSQL (5432), PHP-FPM (9000) y Reverb (8080) no están publicados en el host.

## 10. Observaciones

1. **Versión del código:** la carpeta de despliegue no es un repositorio git, así que la versión se identifica por la etiqueta de las imágenes (`TAG` en el `.env`).
2. **Capacidad:** con 1 vCPU, los 8 procesos comparten un solo núcleo. Durante una sincronización larga, el worker institucional compite con la API.
3. **Sin réplica:** hay una sola instancia de cada servicio y la base de datos vive en un volumen local. La disponibilidad y los datos dependen de esta única VM.
