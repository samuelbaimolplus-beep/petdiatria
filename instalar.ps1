[CmdletBinding()]
param(
    [switch]$SkipTools
)

$ErrorActionPreference = 'Stop'
$ProjectRoot = $PSScriptRoot

function Assert-Administrator {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = [Security.Principal.WindowsPrincipal]::new($identity)
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Abre PowerShell como administrador para instalar herramientas y vuelve a ejecutar instalar.ps1.'
    }
}

function Install-WingetPackage([string]$Id) {
    if (-not (Get-Command winget -ErrorAction SilentlyContinue)) {
        throw 'WinGet no está disponible. Instala App Installer desde Microsoft Store.'
    }

    winget install --id $Id -e --source winget --accept-source-agreements --accept-package-agreements
    if ($LASTEXITCODE -ne 0 -and $LASTEXITCODE -ne 2316632107) {
        throw "No se pudo instalar $Id. Código: $LASTEXITCODE"
    }
}

function Test-InstalledPackage([string]$Id) {
    if ($Id -eq 'Git.Git') {
        return $null -ne (Get-Command git -ErrorAction SilentlyContinue)
    }

    if ($Id -eq 'Docker.DockerDesktop') {
        return Test-Path (Join-Path $env:ProgramFiles 'Docker\Docker\Docker Desktop.exe')
    }

    return $false
}

function Assert-Command([string]$Name) {
    if (-not (Get-Command $Name -ErrorAction SilentlyContinue)) {
        throw "No se encuentra $Name. Abre una PowerShell nueva y vuelve a ejecutar instalar.ps1 -SkipTools."
    }
}

function Invoke-Docker([string[]]$Arguments) {
    & docker @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "Falló Docker con el comando: docker $($Arguments -join ' ')"
    }
}

function Set-EnvValue([string]$Content, [string]$Name, [string]$Value) {
    $pattern = "(?m)^$([regex]::Escape($Name))=.*$"
    if ([regex]::IsMatch($Content, $pattern)) {
        $replacement = "$Name=$Value" -replace '\$', '$$'
        return [regex]::Replace($Content, $pattern, $replacement)
    }

    return "$($Content.TrimEnd())`r`n$Name=$Value`r`n"
}

function ConvertTo-PlainText([Security.SecureString]$Value) {
    $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value)
    try {
        return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)
    }
    finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)
    }
}

function Wait-ForDocker {
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        & docker info *> $null
        if ($LASTEXITCODE -eq 0) {
            return
        }

        Start-Sleep -Seconds 2
    }

    throw 'Docker Desktop no respondió. Ábrelo, espera a que el motor esté listo y vuelve a ejecutar instalar.ps1 -SkipTools.'
}

if (-not (Test-Path (Join-Path $ProjectRoot 'docker-compose.yml')) -or -not (Test-Path (Join-Path $ProjectRoot 'artisan'))) {
    throw 'Ejecuta este instalador desde la raíz del proyecto Petdiatria.'
}

if (-not $SkipTools) {
    Assert-Administrator

    $installedTool = $false
    foreach ($package in @('Git.Git', 'Docker.DockerDesktop')) {
        if (-not (Test-InstalledPackage $package)) {
            Install-WingetPackage $package
            $installedTool = $true
        }
    }

    if (-not (Get-Command wsl.exe -ErrorAction SilentlyContinue)) {
        wsl.exe --install -d Ubuntu
        if ($LASTEXITCODE -ne 0) {
            throw 'WSL/Ubuntu no pudo instalarse. Reinicia Windows si lo solicita y vuelve a ejecutar instalar.ps1 -SkipTools.'
        }
        throw 'Ubuntu se está instalando. Reinicia Windows, crea el usuario de Ubuntu y vuelve a ejecutar instalar.ps1 -SkipTools.'
    }

    if ($installedTool) {
        throw 'Se instalaron herramientas nuevas. Abre una PowerShell nueva como administrador y vuelve a ejecutar instalar.ps1 -SkipTools.'
    }

    $wslDistributions = @(wsl.exe --list --quiet 2>$null)
    if (-not ($wslDistributions -match 'Ubuntu')) {
        wsl.exe --install -d Ubuntu
        if ($LASTEXITCODE -ne 0) {
            throw 'WSL no pudo instalar Ubuntu. Reinicia Windows si lo solicita y vuelve a ejecutar instalar.ps1 -SkipTools.'
        }
        throw 'Ubuntu se está instalando. Reinicia Windows, crea el usuario de Ubuntu y vuelve a ejecutar instalar.ps1 -SkipTools.'
    }
}

Assert-Command docker
Assert-Command wsl.exe

$envFile = Join-Path $ProjectRoot '.env'
if (-not (Test-Path $envFile)) {
    Copy-Item (Join-Path $ProjectRoot '.env.example') $envFile
}

$envContent = [System.IO.File]::ReadAllText($envFile)
$envContent = Set-EnvValue $envContent 'DB_CONNECTION' 'pgsql'
$envContent = Set-EnvValue $envContent 'DB_PORT' '5432'
$envContent = Set-EnvValue $envContent 'DB_DATABASE' 'petdiatria'
$envContent = Set-EnvValue $envContent 'DB_HOST' 'host.docker.internal'
if (-not [regex]::IsMatch($envContent, '(?m)^DB_USERNAME=.*$')) {
    $envContent = Set-EnvValue $envContent 'DB_USERNAME' 'postgres'
}

$passwordMatch = [regex]::Match($envContent, '(?m)^DB_PASSWORD=(.*)$')
if (-not $passwordMatch.Success -or [string]::IsNullOrWhiteSpace($passwordMatch.Groups[1].Value) -or $passwordMatch.Groups[1].Value -eq 'change-me') {
    $securePassword = Read-Host 'Escribe la contraseña del usuario PostgreSQL configurado en .env' -AsSecureString
    if ($securePassword.Length -eq 0) {
        throw 'La contraseña de PostgreSQL es obligatoria. No se modificó la base de datos.'
    }

    $databasePassword = ConvertTo-PlainText $securePassword
    $escapedPassword = $databasePassword.Replace('\', '\\').Replace('$', '\$').Replace('"', '\"')
    $envContent = Set-EnvValue $envContent 'DB_PASSWORD' ('"' + $escapedPassword + '"')
    $databasePassword = $null
    $escapedPassword = $null
}

$portMatch = [regex]::Match($envContent, '(?m)^APP_PORT=(\d+)$')
$appPort = if ($portMatch.Success) { $portMatch.Groups[1].Value } else { '8000' }
$envContent = Set-EnvValue $envContent 'APP_PORT' $appPort

$appUrlMatch = [regex]::Match($envContent, '(?m)^APP_URL=(.*)$')
if (-not $appUrlMatch.Success -or [string]::IsNullOrWhiteSpace($appUrlMatch.Groups[1].Value) -or $appUrlMatch.Groups[1].Value -eq 'http://localhost:8000') {
    $envContent = Set-EnvValue $envContent 'APP_URL' "http://localhost:$appPort"
}

[System.IO.File]::WriteAllText($envFile, $envContent, [System.Text.UTF8Encoding]::new($false))

$appPortListener = Get-NetTCPConnection -State Listen -LocalPort ([int] $appPort) -ErrorAction SilentlyContinue
if ($appPortListener) {
    throw "El puerto web $appPort ya está ocupado. Cierra el proceso que lo usa o configura otro APP_PORT en .env y vuelve a ejecutar el instalador."
}

$dockerDesktop = Join-Path $env:ProgramFiles 'Docker\Docker\Docker Desktop.exe'
if ((Test-Path $dockerDesktop) -and -not (docker info 2>$null)) {
    Start-Process $dockerDesktop -WindowStyle Hidden
}
Wait-ForDocker

Push-Location $ProjectRoot
try {
    Invoke-Docker @('run', '--rm', '-v', "${ProjectRoot}:/var/www/html", '-w', '/var/www/html', 'laravelsail/php84-composer:latest', 'composer', 'install', '--ignore-platform-reqs', '--no-interaction')
    Invoke-Docker @('compose', 'config', '--quiet')

    $appKeyMatch = [regex]::Match($envContent, '(?m)^APP_KEY=(.*)$')
    if (-not $appKeyMatch.Success -or [string]::IsNullOrWhiteSpace($appKeyMatch.Groups[1].Value)) {
        Invoke-Docker @('run', '--rm', '-v', "${ProjectRoot}:/var/www/html", '-w', '/var/www/html', 'laravelsail/php84-composer:latest', 'php', 'artisan', 'key:generate', '--ansi')
    }

    Invoke-Docker @('compose', 'up', '-d', '--build', '--wait')
    try {
        Invoke-Docker @('compose', 'exec', '-T', 'laravel.test', 'php', 'artisan', 'db:show', '--database=pgsql')
    }
    catch {
        throw 'El contenedor no puede acceder al PostgreSQL del host en 127.0.0.1:5432. Revisa listen_addresses, pg_hba.conf y el firewall de Windows para el origen de Docker Desktop. No se ejecutaron migraciones ni seeders.'
    }

    Invoke-Docker @('compose', 'exec', '-T', 'laravel.test', 'php', 'artisan', 'migrate', '--force')

    $hasBusinessData = & docker compose exec -T laravel.test php artisan tinker --execute 'dump(DB::table("usuarios")->exists() || DB::table("personas")->exists() || DB::table("pacientes")->exists());'
    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudo comprobar si petdiatria ya contiene datos; no se ejecutaron seeders.'
    }
    if (($hasBusinessData -join "`n") -notmatch '(?m)^\s*true\s*$') {
        Invoke-Docker @('compose', 'exec', '-T', 'laravel.test', 'php', 'artisan', 'db:seed', '--force')
    }

    Invoke-Docker @('compose', 'exec', '-T', 'laravel.test', 'npm', 'install', '--no-audit', '--no-fund')
    Invoke-Docker @('compose', 'exec', '-T', 'laravel.test', 'npm', 'run', 'build')

    Write-Host "Petdiatria está disponible en http://localhost:$appPort"
    Write-Host 'La aplicación usa PostgreSQL del host en el puerto 5432 y la base petdiatria.'
}
finally {
    Pop-Location
}
