# Prueba de integración aislada. Requiere Docker y PowerShell.
# Ejecutar desde la raíz: powershell -ExecutionPolicy Bypass -File infra/tests/local-startup.ps1
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false)
$OutputEncoding = [Console]::OutputEncoding
$root = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$project = 'mora-startup-' + [Guid]::NewGuid().ToString('N').Substring(0, 12)
$temporaryRoot = if ($env:OPENCODE_TEST_TEMP) { $env:OPENCODE_TEST_TEMP } else { [IO.Path]::GetTempPath() }
$workspace = Join-Path $temporaryRoot $project
$utf8 = New-Object System.Text.UTF8Encoding($false)
$compose = @('compose', '--project-name', $project, '--project-directory', $workspace,
    '--env-file', (Join-Path $workspace '.env'), '-f', (Join-Path $workspace 'compose.yaml'),
    '-f', (Join-Path $workspace 'compose.test.yaml'))

function Invoke-Compose {
    & docker @compose @args
    if ($LASTEXITCODE -ne 0) { throw "Falló Docker Compose: $args" }
}

function Assert-Value($actual, $expected, $message) {
    if (($actual -join "`n").Trim() -ne $expected) { throw $message }
}

function Get-EnvironmentHash {
    return (Get-FileHash (Join-Path $workspace 'back/.env') -Algorithm SHA256).Hash
}

function Assert-InitializationBlocked {
    & docker @compose up -d --no-build api worker scheduler reverb
    if ($LASTEXITCODE -eq 0) { throw 'El arranque debió fallar.' }
    foreach ($service in @('api', 'worker', 'scheduler', 'reverb')) {
        $running = Invoke-Compose ps --status running --services $service
        if ($running) { throw "El servicio $service arrancó aunque falló la inicialización." }
    }
}

try {
    New-Item -ItemType Directory -Path (Join-Path $workspace 'back/bootstrap') -Force | Out-Null
    foreach ($name in @('compose.yaml', '.dockerignore', '.env.example', 'infra')) {
        Copy-Item (Join-Path $root $name) $workspace -Recurse
    }
    Copy-Item (Join-Path $root '.env.example') (Join-Path $workspace '.env')
    # Nunca copiar credenciales, dependencias o cachés compiladas de la instalación real.
    Get-ChildItem (Join-Path $root 'back') -Force |
        Where-Object { $_.Name -notin @('vendor', 'storage', 'bootstrap') -and ($_.Name -notlike '.env*' -or $_.Name -eq '.env.example') } |
        Copy-Item -Destination (Join-Path $workspace 'back') -Recurse
    Get-ChildItem (Join-Path $root 'back/bootstrap') -Force |
        Where-Object { $_.Name -ne 'cache' } |
        Copy-Item -Destination (Join-Path $workspace 'back/bootstrap') -Recurse

    [IO.File]::WriteAllText((Join-Path $workspace 'compose.test.yaml'), @"
x-test-php: &test-php
  image: ${project}-php
  user: "1000:1000"
services:
  init:
    <<: *test-php
  api:
    <<: *test-php
  worker:
    <<: *test-php
  scheduler:
    <<: *test-php
  reverb:
    <<: *test-php
  db:
    environment:
      POSTGRES_DB: mora
      POSTGRES_USER: mora
      POSTGRES_PASSWORD: secret
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U mora"]
"@, $utf8)

    Write-Host 'Validando y construyendo el entorno aislado…'
    Invoke-Compose config --quiet
    Invoke-Compose build init

    Write-Host 'Probando el primer arranque y las migraciones sin seeder…'
    Invoke-Compose up -d --no-build api worker scheduler reverb
    $users = Invoke-Compose exec -T db psql -U mora -d mora -Atc 'SELECT count(*) FROM users'
    Assert-Value $users '0' 'El primer arranque no debe crear usuarios de demostración.'
    $migrations = Invoke-Compose exec -T db psql -U mora -d mora -Atc 'SELECT count(*) > 0 FROM migrations'
    Assert-Value $migrations 't' 'No se ejecutaron las migraciones.'
    if (!(Select-String -Path (Join-Path $workspace 'back/.env') -Pattern '^APP_KEY=base64:.+')) {
        throw 'No se generó APP_KEY.'
    }
    $environmentHash = Get-EnvironmentHash

    Write-Host 'Probando datos opcionales y conservación de la instalación…'
    Invoke-Compose exec -T api php artisan db:seed --no-interaction
    Invoke-Compose down
    Invoke-Compose up -d --no-build api worker scheduler reverb
    Assert-Value (Get-EnvironmentHash) $environmentHash 'Se modificó la configuración o APP_KEY.'
    $users = Invoke-Compose exec -T db psql -U mora -d mora -Atc 'SELECT count(*) FROM users'
    Assert-Value $users '4' 'No se conservaron los usuarios o se repitió el seeder.'
    $debts = Invoke-Compose exec -T db psql -U mora -d mora -Atc 'SELECT count(*) FROM deudas'
    Assert-Value $debts '60' 'No se conservaron los datos de demostración.'

    Write-Host 'Probando la recuperación de un autoloader faltante…'
    Invoke-Compose down
    Remove-Item -LiteralPath (Join-Path $workspace 'back/vendor/autoload.php')
    Invoke-Compose up -d --no-build api worker scheduler reverb
    if (!(Test-Path (Join-Path $workspace 'back/vendor/autoload.php'))) { throw 'No se regeneró el autoloader.' }
    Assert-Value (Get-EnvironmentHash) $environmentHash 'La recuperación modificó el entorno.'

    Write-Host 'Probando una dependencia instalada con archivos faltantes…'
    Invoke-Compose down
    $stubs = Join-Path $workspace 'back/vendor/symfony/polyfill-php85/Resources/stubs'
    if (!(Test-Path $stubs)) { throw 'Actualizar la prueba: no se encontró la dependencia usada como caso de corrupción.' }
    Move-Item -LiteralPath $stubs -Destination "$stubs-incompleto"
    Assert-InitializationBlocked
    Move-Item -LiteralPath "$stubs-incompleto" -Destination $stubs
    Invoke-Compose up -d --no-build api worker scheduler reverb

    Write-Host 'Probando el bloqueo cuando Composer falla…'
    Invoke-Compose down
    $composerFile = Join-Path $workspace 'back/composer.json'
    $originalComposer = [IO.File]::ReadAllText($composerFile)
    [IO.File]::WriteAllText($composerFile, '{', $utf8)
    Assert-InitializationBlocked
    [IO.File]::WriteAllText($composerFile, $originalComposer, $utf8)
    Invoke-Compose up -d --no-build api worker scheduler reverb
    Assert-Value (Get-EnvironmentHash) $environmentHash 'La reparación modificó el entorno.'
    foreach ($service in @('api', 'worker', 'scheduler', 'reverb')) {
        # Además del estado de Compose, verificar que el proceso acepta exec.
        Invoke-Compose exec -T $service php --version
    }
    Write-Host 'Pruebas de arranque completadas correctamente.'
}
finally {
    if (Test-Path (Join-Path $workspace 'compose.test.yaml')) {
        & docker @compose logs --no-color --tail=40 init api worker scheduler reverb
        # Solo elimina contenedores y volúmenes del proyecto de prueba con nombre aleatorio.
        & docker @compose down --volumes --remove-orphans
    }
    # Se conserva la copia temporal para diagnóstico; nunca se borra el proyecto real.
    Write-Host "Copia de prueba: $workspace"
}
