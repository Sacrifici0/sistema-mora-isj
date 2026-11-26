# Prueba de acceso a Sistema Mora por VPN

**Estado al 25/11/2026:** desde la red del trabajo no se estableció la VPN. La prueba se detuvo antes de validar las credenciales o consultar la aplicación. **Pendiente:** repetir desde casa con la misma PC y el mismo perfil.

## Qué se probó

La URL publicada es `https://192.168.0.115/sistema-mora-imsj`. La VM tiene una IP privada. Esta prueba comprueba el acceso desde un cliente VPN externo; no reproduce el acceso desde una PC de la red interna de la Intendencia.

1. FortiClient falló al pulsar «Conectar». No se dispone del mensaje de error de ese intento.
2. La captura de FortiClient indica VPN IPsec, gateway `190.64.129.242`, clave precompartida y autenticación de usuario XAuth. Los ajustes avanzados no se ven. El perfil de prueba usa IKEv1 en *Main Mode*; no está confirmado que sea el modo que espera el gateway.
3. Se construyó `mora-vpn-prueba` en Docker Desktop y se verificó que strongSwan 5.9.8 carga el perfil y el complemento XAuth. El contenedor consulta la URL por HTTPS solo después de establecer el túnel.
4. Desde el trabajo, el cliente registró el envío del primer mensaje a `190.64.129.242` por UDP 500 y cinco retransmisiones, sin registrar ninguna respuesta. Esto es compatible con una restricción de red, pero no permite distinguirla de un problema del gateway o de configuración. Tampoco indica que la contraseña sea incorrecta ni que la app esté caída.

## Cómo retomar desde casa

Con Docker Desktop iniciado, ejecutá en PowerShell:

```powershell
docker run --rm -it --cap-add NET_ADMIN --tmpfs /run mora-vpn-prueba
```

Si la imagen no está disponible, construíla desde la raíz del repositorio con `docker build -t mora-vpn-prueba ./infra/vpn-prueba` y repetí el comando anterior.

Ingresá primero la clave precompartida vigente y después la contraseña del **usuario VPN**, no la de SSH. No se muestran al escribirlas. El archivo de secretos se crea en memoria dentro del contenedor. La consulta HTTPS también se hace dentro del contenedor; no hace falta abrir el navegador.

### Guardar las claves en esta PC (opcional)

Desde la raíz del repositorio en PowerShell:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\infra\vpn-prueba\guardar-claves.ps1
$archivo = Join-Path $env:LOCALAPPDATA 'MoraVPN\credenciales.txt'
docker run --rm --cap-add NET_ADMIN --tmpfs /run --mount "type=bind,source=$archivo,target=/run/credenciales-vpn,readonly" mora-vpn-prueba
```

El primer comando pide ambas claves una sola vez. Se guardan sin cifrar, fuera del repositorio, con permisos para tu cuenta de Windows. Repetí el primer comando para cambiarlas o usá `Remove-Item -LiteralPath $archivo` para borrarlas. Sin el montaje, sigue disponible el ingreso interactivo con `-it`.

## Cómo interpretar el próximo intento

| Resultado | Interpretación y próximo paso |
|---|---|
| Solo `sending retransmit`, igual que en el trabajo | Consultá a quien tenga un perfil funcional si hoy logra conectarse al mismo gateway y si usa *Main Mode* o *Aggressive Mode*. |
| Aparece `received packet` desde el gateway | Esta vez hubo respuesta. Si no se establece el túnel, anotá el mensaje posterior para identificar en qué etapa se detuvo. |
| `VPN conectada`, pero HTTPS agota el tiempo de espera | El túnel se estableció. Revisá la ruta y los permisos desde la VPN hacia `192.168.0.115:443`, y que el servidor escuche en ese puerto. |
| Error de certificado | Se alcanzó un servicio HTTPS. Verificá el nombre cubierto por el certificado y si el cliente confía en la autoridad emisora. |
| `Código HTTP: 200` o `3xx` | El servidor respondió a la URL o devolvió una redirección. La prueba no valida el inicio de sesión ni sigue la redirección. |
| `Código HTTP: 404` o `5xx` | Se alcanzó el servidor web. Para un `404`, revisá la ruta publicada; ante un `5xx`, revisá los registros del servidor y de la app. |

Si aparece `000`, no es un estado HTTP del servidor: leé el error de `curl` que lo acompaña. Para comparar ambas redes, anotá fecha y hora, red utilizada, si hubo respuesta del gateway y último mensaje o código HTTP. No incluyas claves ni contraseñas.
