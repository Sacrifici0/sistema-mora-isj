#!/bin/bash
set -eu
set -o pipefail
export LC_ALL=C
archivo=/run/credenciales-vpn
if [[ $(findmnt -n -o FSTYPE -T /run) != tmpfs || ( ! -f $archivo && ! -t 0 ) ]]; then
    echo 'Ejecutá la prueba con -it y --tmpfs /run para ingresar las claves en memoria.' >&2
    exit 1
fi
if ! ip xfrm policy list >/dev/null; then
    echo 'Docker no permite usar IPsec (XFRM). Verificá NET_ADMIN y el núcleo Linux de Docker Desktop.' >&2
    exit 1
fi
umask 077
trap 'ipsec stop >/dev/null 2>&1 || :; rm -f /run/ipsec.secrets' EXIT
trap 'exit 130' INT TERM
secreto() {
    local valor
    read -rsp "$1: " valor
    printf '\n' >&2
    [[ -n $valor ]] || { echo 'El valor no puede estar vacío.' >&2; return 1; }
    printf '%s' "$valor" | od -An -v -tx1 | tr -d ' \n'
}
if [[ -f $archivo ]]; then
    mapfile -t valores < "$archivo"
    if (( ${#valores[@]} != 2 )); then
        echo 'El archivo debe contener dos líneas: clave precompartida y contraseña VPN.' >&2
        exit 1
    fi
    for i in 0 1; do
        valores[i]=${valores[i]%$'\r'}
        [[ -n ${valores[i]} ]] || { echo 'Las claves no pueden estar vacías.' >&2; exit 1; }
    done
    psk=$(printf '%s' "${valores[0]}" | od -An -v -tx1 | tr -d ' \n')
    clave=$(printf '%s' "${valores[1]}" | od -An -v -tx1 | tr -d ' \n')
    unset valores
else
    psk=$(secreto 'Clave precompartida del túnel')
    clave=$(secreto 'Contraseña del usuario VPN')
fi
printf ': PSK 0x%s\nutecgrupo2 : XAUTH 0x%s\n' "$psk" "$clave" > /run/ipsec.secrets
unset psk clave
ipsec start
for ((i=0; i<50; i++)); do
    if ipsec statusall 2>/dev/null | grep -q 'intendencia:'; then break; fi
    sleep 0.2
done
if ! timeout 90 ipsec up intendencia || ! ipsec status intendencia | grep -q 'INSTALLED'; then
    echo 'No se estableció el túnel. La app todavía no se probó.' >&2
    exit 1
fi
echo 'VPN conectada. Probando la URL de la app…'
curl --noproxy '*' --silent --show-error --output /dev/null --connect-timeout 10 --max-time 25 \
    --write-out 'Código HTTP: %{http_code}\n' https://192.168.0.115/sistema-mora-imsj
