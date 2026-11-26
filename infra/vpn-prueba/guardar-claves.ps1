$ErrorActionPreference = 'Stop'
$carpeta = Join-Path $env:LOCALAPPDATA 'MoraVPN'
[void][IO.Directory]::CreateDirectory($carpeta)
$archivo = Join-Path $carpeta 'credenciales.txt'
$acl = New-Object System.Security.AccessControl.FileSecurity
$acl.SetAccessRuleProtection($true, $false)
$usuario = [Security.Principal.WindowsIdentity]::GetCurrent().User
$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($usuario, 'FullControl', 'Allow'))
# Aplicar permisos antes de escribir secretos, incluso al actualizar el archivo.
if (!(Test-Path -LiteralPath $archivo)) {
    [IO.File]::Create($archivo).Dispose()
}
Set-Acl -LiteralPath $archivo -AclObject $acl
$lineas = foreach ($mensaje in 'Clave precompartida', 'Clave del usuario VPN') {
    $secreto = Read-Host $mensaje -AsSecureString
    try {
        if (!$secreto.Length) { throw 'Falta la clave.' }
        [Net.NetworkCredential]::new('', $secreto).Password
    } finally { $secreto.Dispose() }
}
[IO.File]::WriteAllLines($archivo, [string[]]$lineas, [Text.UTF8Encoding]::new($false))
Write-Host "Claves guardadas en $archivo"
