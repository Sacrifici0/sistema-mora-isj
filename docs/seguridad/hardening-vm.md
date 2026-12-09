# HTTPS y SSH en la VM de desarrollo

Paso a paso para servir la aplicación por HTTPS con un certificado autofirmado y dejar SSH
accesible solo desde la VPN. Aplica a la VM `192.168.0.115` (Ubuntu 24.04, usuario `utec2`,
carpeta `~/sistema-mora-imsj`). Cubre SEG-CIF-01.

Decisiones tomadas: certificado autofirmado, HTTPS en el 443 con el 80 redirigiendo y ufw con
el 22 abierto solo desde la VPN. Seguí el orden: cada paso se verifica desde una sesión **nueva**
antes de cerrar la que ya está abierta, así un error no deja la VM sin acceso.

## 0. Antes de empezar

Orígenes de SSH según `journalctl -u ssh` (22/11/2026):

- `192.168.0.254`: la FortiGate. Todas las conexiones por la VPN llegan con esta IP (la VPN hace
  NAT; la IP del túnel, `10.99.0.x`, no llega a la VM). Permitirla habilita a cualquier usuario de
  la VPN institucional; para acotarlo hace falta una regla en la FortiGate.
- `192.168.0.56`: un equipo de la LAN que entra con contraseña. No se sabe de quién es; se le
  mantiene el acceso para no dejar sin conectividad al cliente.

Dejar abierta una sesión SSH a la VM durante todo el procedimiento.

## 1. Clave SSH para `utec2`

Desde la PC, dentro del contenedor `vpn`:

```sh
docker exec -it vpn sh -c "ssh-keygen -t ed25519 -N '' -f /root/.ssh/id_ed25519 && ssh-copy-id utec2@192.168.0.115"
```

Verificar en una sesión nueva que entra **sin pedir contraseña**:

```sh
docker exec -it vpn ssh -o PasswordAuthentication=no utec2@192.168.0.115 'echo ok'
```

> El contenedor `vpn` usa un sistema de archivos efímero: si se recrea, se pierde la clave.
> Guardá una copia de `/root/.ssh/id_ed25519` fuera del contenedor o montá esa carpeta.

## 2. Firewall (ufw)

En la VM:

```sh
sudo apt-get install -y ufw          # en Ubuntu 24.04 suele venir instalado
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow from 192.168.0.254 to any port 22 proto tcp comment 'SSH via VPN (FortiGate)'
sudo ufw allow from 192.168.0.56 to any port 22 proto tcp comment 'SSH equipo LAN'
sudo ufw allow 80/tcp comment 'HTTP (redirige a HTTPS)'
sudo ufw allow 443/tcp comment 'HTTPS'
sudo ufw show added                  # revisar antes de activar
sudo ufw enable
sudo ufw status verbose
```

Verificar desde una sesión nueva (comando del paso 1). Si no entra, desde la sesión abierta:
`sudo ufw disable`.

> Docker publica sus puertos con reglas propias de iptables, que ufw no filtra. Por eso los
> únicos puertos expuestos por contenedores deben ser los que declara `compose.prod.yaml`
> (80 y 443). ufw protege el resto del host, empezando por el 22.

## 3. Endurecer sshd

En la VM, crear `/etc/ssh/sshd_config.d/00-endurecimiento.conf`. El prefijo `00-` importa:
sshd usa el primer valor que encuentra y Ubuntu trae `50-cloud-init.conf`, que puede habilitar
contraseñas.

```sh
sudo tee /etc/ssh/sshd_config.d/00-endurecimiento.conf > /dev/null <<'EOF'
PasswordAuthentication no
KbdInteractiveAuthentication no
# root conserva el acceso con clave que tenga la Intendencia.
PermitRootLogin prohibit-password
MaxAuthTries 3
LoginGraceTime 30
X11Forwarding no

# El equipo 192.168.0.56 de la LAN entra con contraseña; no cortarle el acceso.
Match Address 192.168.0.56
    PasswordAuthentication yes
EOF
sudo sshd -t && sudo systemctl reload ssh
sudo sshd -T | grep -Ei 'passwordauthentication|permitrootlogin|maxauthtries'
sudo sshd -T -C addr=192.168.0.56,user=utec2,host=x | grep -i passwordauthentication   # yes
```

`root` tiene claves autorizadas que no cargó el equipo (probablemente de la Intendencia), por eso
no se usa `PermitRootLogin no` ni `AllowUsers`. Quien entre por la VPN necesita su clave en
`~/.ssh/authorized_keys` de `utec2`.

Verificar en una sesión nueva que entra con clave y que la contraseña ya no funciona:

```sh
docker exec -it vpn ssh utec2@192.168.0.115 'echo ok'
docker exec -it vpn ssh -o PubkeyAuthentication=no utec2@192.168.0.115   # debe dar "Permission denied"
```

Si algo falla, desde la sesión abierta: `sudo rm /etc/ssh/sshd_config.d/00-endurecimiento.conf && sudo systemctl reload ssh`.

## 4. Publicar los cambios del repositorio

Recién ahora se suben a `main` los cambios de TLS (`infra/nginx/prod.conf`, `compose.prod.yaml`,
`infra/nginx/Dockerfile`, workflow y README). La imagen web nueva **no arranca sin certificado**,
así que no hay que bajarla en la VM hasta completar el paso 5.

Esperar a que termine el workflow «Imágenes» en GitHub Actions.

## 5. Certificado y configuración en la VM

```sh
cd ~/sistema-mora-imsj
cp compose.prod.yaml compose.prod.yaml.bak && cp .env .env.bak
# Copiar el compose.prod.yaml nuevo del repositorio (scp o curl del archivo en main).

mkdir -p certs
openssl req -x509 -newkey rsa:2048 -nodes -days 825 -subj "/CN=Sistema de Morosidad IMSJ" \
  -addext "subjectAltName=IP:192.168.0.115,IP:127.0.0.1,DNS:localhost" \
  -addext "basicConstraints=critical,CA:FALSE" -addext "keyUsage=critical,digitalSignature,keyEncipherment" \
  -addext "extendedKeyUsage=serverAuth" -keyout certs/tls.key -out certs/tls.crt
sudo chown 101 certs/tls.key && sudo chmod 600 certs/tls.key   # 101 = usuario nginx de la imagen
```

En el `.env`:

```sh
APP_URL=https://192.168.0.115
SESSION_SECURE_COOKIE=true
# Si SANCTUM_STATEFUL_DOMAINS está definida, debe incluir 192.168.0.115 (sin puerto).
# Para entrar por el túnel de la PC en https://127.0.0.1:8443, sumar también 127.0.0.1:8443.
```

Borrar `HOST_PORT` si existe: el compose ahora usa `HTTP_PORT` y `HTTPS_PORT`, con 80 y 443
por defecto. Fijar la versión desplegada con `TAG=<sha o vX.Y.Z>` en el mismo `.env`.

## 6. Levantar y verificar

```sh
docker compose -f compose.prod.yaml pull
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml exec api php artisan config:clear
docker compose -f compose.prod.yaml ps
docker compose -f compose.prod.yaml logs --tail=20 proxy
```

Verificaciones en la VM:

```sh
curl -sI http://127.0.0.1/sistema-mora-imsj/ | head -3     # 301 a https://
curl -skI https://127.0.0.1/sistema-mora-imsj/ | head -3   # 200
openssl s_client -connect 127.0.0.1:443 </dev/null 2>/dev/null | grep -E '^ *(Protocol|Cipher) *:'   # TLSv1.2 o TLSv1.3
sudo ss -tlnp | grep -E ':(22|80|443|5432|9000|8080)\b'    # 22, 80 y 443 abiertos; 5432 solo en 127.0.0.1 (túnel SSH)
```

Desde un navegador de la red: entrar a `https://192.168.0.115/sistema-mora-imsj/`, iniciar
sesión, abrir Sincronización y confirmar que el estado se actualiza en vivo (WebSocket por `wss://`).

## 7. Confiar en el certificado en los equipos

Mientras no haya certificado de la CA institucional, cada navegador muestra una advertencia.
Para quitarla, copiar `certs/tls.crt` a cada equipo e importarlo. El certificado cubre
`192.168.0.115` y `127.0.0.1` (túnel desde la PC de desarrollo) y lleva `CA:FALSE`: confiar en
él no permite firmar certificados de otros sitios.

- **PowerShell**: `Import-Certificate -FilePath tls.crt -CertStoreLocation Cert:\CurrentUser\Root`
  y reiniciar el navegador.

- **Windows**: doble clic en `tls.crt` › Instalar certificado › Equipo local › «Entidades de
  certificación raíz de confianza». Chrome y Edge lo toman de ahí.
- **Firefox**: Ajustes › Privacidad y seguridad › Ver certificados › Autoridades › Importar.

El certificado vence en 825 días. Para renovarlo, repetir el `openssl` del paso 5, reiniciar el
proxy (`docker compose -f compose.prod.yaml restart proxy`) y volver a distribuir el `.crt`.

## 8. Túnel desde la PC de desarrollo

El contenedor `vpn` hoy reenvía `127.0.0.1:8000` al puerto 80 de la VM. Después del cambio, ese
puerto solo devuelve un 301 a `https://127.0.0.1:8000`, que no funciona. Hay que cambiar el
`socat` de `vpn.sh` a `TCP-LISTEN:8443 ... TCP:192.168.0.115:443`, recrear el contenedor con
`-p 127.0.0.1:8443:8443` y entrar por `https://127.0.0.1:8443/sistema-mora-imsj/`.

## Vuelta atrás

```sh
cd ~/sistema-mora-imsj
cp compose.prod.yaml.bak compose.prod.yaml && cp .env.bak .env
TAG=978ae1b9859c2157b7cf80ef8b6b94984fe83cff docker compose -f compose.prod.yaml up -d
```

`978ae1b…` es la versión que corría antes del cambio. Para SSH: borrar
`/etc/ssh/sshd_config.d/00-endurecimiento.conf` y `sudo systemctl reload ssh`; para el firewall,
`sudo ufw disable`.

## Pendiente

- Certificado emitido por la CA institucional y, con él, el header HSTS en Nginx.
- Fail2ban u otra protección contra fuerza bruta: con contraseñas deshabilitadas y SSH solo por
  la VPN, no es urgente.
