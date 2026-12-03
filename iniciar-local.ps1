param([int]$Puerto = 8000)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
$env:PHP_INI_SCAN_DIR = Join-Path $PSScriptRoot 'storage/php-qa-conf'
$pgBin = Join-Path $env:ProgramFiles 'PostgreSQL/18/bin'
$pgData = Join-Path $PSScriptRoot 'storage/pgsql-local'
if (!(Test-Path -LiteralPath (Join-Path $pgBin 'pg_ctl.exe'))) {
    throw 'Se requiere PostgreSQL 18. Consulta LEEME_LOCAL.md.'
}
if (!(Test-Path -LiteralPath (Join-Path $pgData 'PG_VERSION'))) {
    throw 'Falta preparar la base local. Consulta LEEME_LOCAL.md.'
}
& (Join-Path $pgBin 'pg_isready.exe') -h 127.0.0.1 -p 5443 -U postgres *> $null
if ($LASTEXITCODE -ne 0) {
    & (Join-Path $pgBin 'pg_ctl.exe') -D $pgData -l (Join-Path $PSScriptRoot 'storage/pgsql-local.log') -o '-h 127.0.0.1 -p 5443' -w start
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo iniciar PostgreSQL local.' }
}
if (!(Test-Path -LiteralPath 'vendor/autoload.php') -or !(Test-Path -LiteralPath 'public/build/manifest.json')) {
    throw 'Faltan dependencias o recursos compilados. Consulta LEEME_LOCAL.md.'
}
& php artisan config:clear
if ($LASTEXITCODE -ne 0) { throw 'No se pudo cargar la aplicacion.' }
Write-Host "La Petdiatria: http://127.0.0.1:$Puerto"
Write-Host 'Cerrar con Ctrl+C. PostgreSQL permanece disponible.'
& php artisan serve --host=127.0.0.1 --port=$Puerto
