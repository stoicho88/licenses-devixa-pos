# Devixa License Server - local install and test on Windows.
# Double-click deploy\windows\start.bat (or: powershell -ExecutionPolicy Bypass -File deploy\windows\start.ps1)
#
#   -Port 8080          port for the local server
#   -Email you@x.de     admin e-mail on first run
#   -Test               only run the tests
#   -Reset              delete the local database and key and start over
param(
    [int]$Port = 8080,
    [string]$Email = 'admin@devixa.local',
    [switch]$Test,
    [switch]$Reset
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$App = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$Runtime = Join-Path $App 'runtime'
$PhpDir = Join-Path $Runtime 'php'
$Php = Join-Path $PhpDir 'php.exe'
$PhpUrl = 'https://windows.php.net/downloads/releases/latest/php-8.3-nts-Win32-vs16-x64-latest.zip'
$Extensions = 'sodium', 'pdo_sqlite', 'sqlite3', 'mbstring', 'zip', 'openssl', 'curl', 'fileinfo'

function Say([string]$text, [string]$color = 'Cyan') { Write-Host "== $text" -ForegroundColor $color }

function Write-Utf8([string]$path, [string]$text) {
    [IO.File]::WriteAllText($path, $text, (New-Object Text.UTF8Encoding $false))
}

function Install-Php {
    if (Test-Path $Php) { return }
    Say "Downloading PHP 8.3 for Windows (~30 MB)..."
    New-Item -ItemType Directory -Force -Path $Runtime | Out-Null
    $zip = Join-Path $Runtime 'php.zip'
    Invoke-WebRequest -Uri $PhpUrl -OutFile $zip -UseBasicParsing
    Expand-Archive -Path $zip -DestinationPath $PhpDir -Force
    Remove-Item $zip

    $ini = Get-Content (Join-Path $PhpDir 'php.ini-development') -Raw
    $ext = (Join-Path $PhpDir 'ext').Replace('\', '/')
    $ini = $ini -replace '(?m)^;?\s*extension_dir\s*=\s*"ext"', "extension_dir = `"$ext`""
    foreach ($e in $Extensions) {
        $ini = $ini -replace "(?m)^;(extension=$e)[ \t]*(?=\r?$)", '$1'
    }
    $ini += "`r`n; Devixa`r`nupload_max_filesize = 300M`r`npost_max_size = 310M`r`ndate.timezone = UTC`r`n"
    Write-Utf8 (Join-Path $PhpDir 'php.ini') $ini
}

function Test-Php {
    $out = & $Php -r "echo PHP_VERSION, ' ', implode(',', array_filter(['sodium','pdo_sqlite','mbstring'], 'extension_loaded'));" 2>&1
    if ($LASTEXITCODE -ne 0 -or -not $out) {
        Say "PHP does not start. Install the Microsoft Visual C++ Redistributable (x64) and run again:" 'Red'
        Write-Host "   https://aka.ms/vs/17/release/vc_redist.x64.exe"
        exit 1
    }
    Say "PHP $out"
    if ($out -notmatch 'sodium' -or $out -notmatch 'pdo_sqlite' -or $out -notmatch 'mbstring') {
        Say "PHP is missing sodium / pdo_sqlite / mbstring. Delete the 'runtime' folder and run again." 'Red'
        exit 1
    }
}

Set-Location $App
Install-Php
Test-Php

if ($Test) {
    & $Php tests/run.php
    exit $LASTEXITCODE
}

$envFile = Join-Path $App '.env'
if ($Reset) {
    Say "Reset: deleting the local database and .env" 'Yellow'
    Remove-Item (Join-Path $App 'storage\license.sqlite*') -ErrorAction SilentlyContinue
    Remove-Item $envFile -ErrorAction SilentlyContinue
}

if (-not (Test-Path $envFile)) {
    $envText = Get-Content (Join-Path $App '.env.example') -Raw
    $envText = $envText -replace '(?m)^APP_URL=.*$', "APP_URL=http://127.0.0.1:$Port"
    $envText = $envText -replace '(?m)^APP_DEBUG=.*$', 'APP_DEBUG=true'
    $envText = $envText -replace '(?m)^TRUSTED_PROXIES=.*$', 'TRUSTED_PROXIES='
    Write-Utf8 $envFile $envText
}

New-Item -ItemType Directory -Force -Path (Join-Path $App 'storage\releases') | Out-Null
$migrated = (& $Php bin/console migrate) -join "`n"
Write-Host $migrated

if (-not (Select-String -Path $envFile -Pattern '^LICENSE_PRIVATE_KEY=.+' -Quiet)) {
    & $Php bin/console keygen
}
if ($migrated -match 'Applied') {
    Say "Admin for the local panel:" 'Green'
    & $Php bin/console admin:create $Email
    Write-Host "   (write the password down; new one any time: runtime\php\php.exe bin\console admin:create $Email NewPassword123)"
}

Write-Host ""
Say "Public key for a local test POS (.env of the POS):" 'Green'
& $Php bin/console public-key
Write-Host "   LICENSE_SERVER_URL=http://127.0.0.1:$Port"
Write-Host ""
Say "Panel:  http://127.0.0.1:$Port/admin      (Ctrl+C stops the server)" 'Green'
Start-Process "http://127.0.0.1:$Port/admin"
& $Php -S "127.0.0.1:$Port" -t public
