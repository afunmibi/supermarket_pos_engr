# Builds the cPanel upload package for T-O Glamour POS.
#
# Usage (from anywhere):
#   powershell -ExecutionPolicy Bypass -File scripts\package_production.ps1
#
# Output:
#   dist\toglamour-pos-production-YYYY-MM-DD.zip
#   dist\toglamour-pos-build-YYYY-MM-DD.zip
#
# The script is self-contained: it never reads a previous zip. It copies the
# current vendor folder, prunes dev packages with Composer, verifies that no
# secrets or SQL dumps ended up inside the web roots, then zips the result.

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem

$projectRoot = Split-Path $PSScriptRoot -Parent
$date = Get-Date -Format 'yyyy-MM-dd'
$stamp = Get-Date -Format 'yyyyMMdd'
$distDir = Join-Path $projectRoot 'dist'
$zipPath = Join-Path $distDir "toglamour-pos-production-$date.zip"
$buildZipPath = Join-Path $distDir "toglamour-pos-build-$date.zip"

$stagingBase = Join-Path $env:TEMP ("toglamour_pkg_" + [Guid]::NewGuid().ToString('N').Substring(0, 8))
$pkgRoot = Join-Path $stagingBase "toglamour-production-$stamp"
$appRoot = Join-Path $pkgRoot "supermarket_pos_engr"
$publicHtmlRoot = Join-Path $pkgRoot "public_html"

function Copy-Folder {
    param([string]$Source, [string]$Destination)
    New-Item -ItemType Directory -Path $Destination -Force | Out-Null
    Copy-Item (Join-Path $Source '*') -Destination $Destination -Recurse -Force
}

# Windows PowerShell's `Set-Content -Encoding utf8` writes a BOM, which PHP
# prints before the response body and Apache rejects inside .htaccess. Always
# write generated config files as UTF-8 without a BOM.
function Write-TextFileNoBom {
    param([string]$Path, [string]$Content)
    $encoding = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($Path, $Content, $encoding)
}

New-Item -ItemType Directory -Path $distDir -Force | Out-Null
New-Item -ItemType Directory -Path $appRoot -Force | Out-Null
New-Item -ItemType Directory -Path $publicHtmlRoot -Force | Out-Null

Write-Host "Staging: $pkgRoot"

# ---------------------------------------------------------------------------
# 1. Public web root (public_html)
# ---------------------------------------------------------------------------
Write-Host 'Populating public_html...'
Copy-Item (Join-Path $projectRoot 'public\favicon.ico') -Destination $publicHtmlRoot -Force
Copy-Item (Join-Path $projectRoot 'public\robots.txt') -Destination $publicHtmlRoot -Force

# Front controller with a fallback for an app folder placed beside public_html.
$publicIndex = @'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The app folder is normally uploaded inside public_html as
// "supermarket_pos_engr". If it is placed beside public_html instead, the
// fallback below keeps this front controller working.
$appPath = __DIR__.'/supermarket_pos_engr';
if (! is_dir($appPath)) {
    $appPath = dirname(__DIR__).'/supermarket_pos_engr';
}

if (file_exists($maintenance = $appPath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appPath.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appPath.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
'@
Write-TextFileNoBom (Join-Path $publicHtmlRoot 'index.php') $publicIndex

# Use the project .htaccess: Laravel routing, gzip, cache headers and a block
# on .env / .sql / log files.
Copy-Item (Join-Path $projectRoot 'public\.htaccess') -Destination (Join-Path $publicHtmlRoot '.htaccess') -Force
Copy-Item (Join-Path $projectRoot 'public\build') -Destination (Join-Path $publicHtmlRoot 'build') -Recurse -Force
Copy-Folder (Join-Path $projectRoot 'storage\app\public') (Join-Path $publicHtmlRoot 'storage')

# ---------------------------------------------------------------------------
# 2. Laravel application folder (not web-accessible)
# ---------------------------------------------------------------------------
Write-Host 'Populating supermarket_pos_engr...'

foreach ($file in 'artisan', 'composer.json', 'composer.lock', '.env.production.example') {
    Copy-Item (Join-Path $projectRoot $file) -Destination $appRoot -Force
}

# Deny all direct web requests to the application folder.
$appHtaccess = @'
# The Laravel application lives inside public_html in this layout. The real
# web root is public_html, so nothing in this folder should be served directly.
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
'@
Write-TextFileNoBom (Join-Path $appRoot '.htaccess') $appHtaccess

foreach ($folder in 'app', 'config', 'resources', 'routes') {
    Copy-Item (Join-Path $projectRoot $folder) -Destination $appRoot -Recurse -Force
}

# Bootstrap: code only, plus an empty, writable cache directory.
New-Item -ItemType Directory -Path (Join-Path $appRoot 'bootstrap\cache') -Force | Out-Null
Copy-Item (Join-Path $projectRoot 'bootstrap\app.php') -Destination (Join-Path $appRoot 'bootstrap') -Force
Copy-Item (Join-Path $projectRoot 'bootstrap\providers.php') -Destination (Join-Path $appRoot 'bootstrap') -Force
if (Test-Path (Join-Path $projectRoot 'bootstrap\cache\.gitignore')) {
    Copy-Item (Join-Path $projectRoot 'bootstrap\cache\.gitignore') -Destination (Join-Path $appRoot 'bootstrap\cache') -Force
}

# Database code only: no local dumps, no SQLite demo file.
$dbDest = Join-Path $appRoot 'database'
New-Item -ItemType Directory -Path $dbDest -Force | Out-Null
foreach ($folder in 'factories', 'migrations', 'seeders') {
    Copy-Item (Join-Path $projectRoot "database\$folder") -Destination $dbDest -Recurse -Force
}
if (Test-Path (Join-Path $projectRoot 'database\.gitignore')) {
    Copy-Item (Join-Path $projectRoot 'database\.gitignore') -Destination $dbDest -Force
}

# Public folder inside the app: needed for Laravel's Vite manifest lookup and
# for hosts that point the document root at app/public instead.
$appPublicDest = Join-Path $appRoot 'public'
New-Item -ItemType Directory -Path $appPublicDest -Force | Out-Null
foreach ($file in 'favicon.ico', 'robots.txt', '.htaccess', 'index.php') {
    Copy-Item (Join-Path $projectRoot "public\$file") -Destination $appPublicDest -Force
}
Copy-Item (Join-Path $projectRoot 'public\build') -Destination (Join-Path $appPublicDest 'build') -Recurse -Force

# Storage skeleton: writable directories, bundled public files, no logs or
# cached views from the development machine.
$appStorageDest = Join-Path $appRoot 'storage'
foreach ($dir in 'app\public', 'app\private', 'framework\cache\data', 'framework\sessions', 'framework\views', 'framework\testing', 'logs') {
    New-Item -ItemType Directory -Path (Join-Path $appStorageDest $dir) -Force | Out-Null
}
Copy-Folder (Join-Path $projectRoot 'storage\app\public') (Join-Path $appStorageDest 'app\public')
if (Test-Path (Join-Path $projectRoot 'storage\app\private\.gitignore')) {
    Copy-Item (Join-Path $projectRoot 'storage\app\private\.gitignore') -Destination (Join-Path $appStorageDest 'app\private') -Force
}
foreach ($gitignore in 'storage\framework\.gitignore', 'storage\logs\.gitignore') {
    $source = Join-Path $projectRoot $gitignore
    if (Test-Path $source) {
        Copy-Item $source -Destination (Split-Path (Join-Path $appStorageDest ($gitignore -replace '^storage\\', '')) -Parent) -Force
    }
}

# ---------------------------------------------------------------------------
# 3. Composer vendor: copy, then prune dev-only packages
# ---------------------------------------------------------------------------
Write-Host 'Copying vendor (this may take a minute)...'
Copy-Item (Join-Path $projectRoot 'vendor') -Destination $appRoot -Recurse -Force

$composerPhar = Join-Path $env:LOCALAPPDATA 'ComposerSetup\bin\composer.phar'
$phpCandidates = @('C:\xampp\php\php.exe', (Get-Command php -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -ErrorAction SilentlyContinue))
$phpExe = $phpCandidates | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1

if (-not $phpExe) { throw 'PHP CLI not found. Install PHP or add it to PATH.' }
if (-not (Test-Path $composerPhar)) {
    $composerPhar = (Get-Command composer -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -ErrorAction SilentlyContinue)
}
if (-not $composerPhar) { throw 'Composer not found. Install Composer first.' }

# PHP 8.5 from XAMPP has fileinfo; the global PHP may not.
$composerPhp = $phpExe
if (Test-Path 'C:\xampp\php\php.exe') { $composerPhp = 'C:\xampp\php\php.exe' }

Write-Host "Pruning dev packages with $composerPhp..."
Push-Location $appRoot
$previousErrorAction = $ErrorActionPreference
try {
    # Composer writes progress to stderr. Windows PowerShell treats that as a
    # terminating error when ErrorActionPreference is Stop, so relax it here
    # and check the real exit code afterwards.
    $ErrorActionPreference = 'Continue'
    & $composerPhp $composerPhar install --no-dev --no-interaction --no-scripts --optimize-autoloader --prefer-dist 2>&1 |
        ForEach-Object { Write-Host $_ }
    $composerExit = $LASTEXITCODE
}
finally {
    $ErrorActionPreference = $previousErrorAction
    Pop-Location
}
if ($composerExit -ne 0) { throw "composer install --no-dev failed with exit code $composerExit" }

# ---------------------------------------------------------------------------
# 4. Docs and optional first-install SQL
# ---------------------------------------------------------------------------
Copy-Item (Join-Path $projectRoot 'DEPLOYMENT-README.txt') -Destination $pkgRoot -Force
$sqlSource = Join-Path $projectRoot 'database_ready_for_upload.sql'
if (Test-Path $sqlSource) {
    Copy-Item $sqlSource -Destination (Join-Path $pkgRoot 'database-ready-for-upload.sql') -Force
}

# ---------------------------------------------------------------------------
# 5. Verification
# ---------------------------------------------------------------------------
Write-Host 'Verifying package...'

$manifestPath = Join-Path $publicHtmlRoot 'build\manifest.json'
if (-not (Test-Path $manifestPath)) { throw 'public_html/build/manifest.json is missing.' }

$manifest = Get-Content $manifestPath -Raw | ConvertFrom-Json
$missingAssets = @()
foreach ($prop in $manifest.PSObject.Properties) {
    $entry = $prop.Value
    foreach ($key in 'file', 'css', 'assets') {
        $values = @()
        if ($entry.$key) { $values = @($entry.$key) }
        foreach ($asset in $values) {
            if ($asset -like 'assets/*' -and -not (Test-Path (Join-Path $publicHtmlRoot "build\$asset"))) {
                $missingAssets += "$($prop.Name) -> $asset"
            }
        }
    }
}
if ($missingAssets.Count -gt 0) {
    throw "Vite manifest references missing files:`n$($missingAssets -join "`n")"
}

$posAsset = $manifest.'resources/js/pages/sales/POS.jsx'.file
if (-not (Test-Path (Join-Path $publicHtmlRoot "build\$posAsset"))) {
    throw 'The POS bundle referenced by the manifest is missing.'
}

$appHtaccessPath = Join-Path $appRoot '.htaccess'
if (-not (Test-Path $appHtaccessPath)) { throw 'The application .htaccess protection is missing.' }

# A UTF-8 BOM in a PHP front controller leaks into every response (breaking
# JSON APIs) and a BOM in .htaccess makes Apache reject the file.
foreach ($textFile in @((Join-Path $publicHtmlRoot 'index.php'), $appHtaccessPath)) {
    $bytes = [System.IO.File]::ReadAllBytes($textFile)
    if ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF) {
        throw "UTF-8 BOM found in $textFile"
    }
}

$leaks = @()
Get-ChildItem $pkgRoot -Recurse -Force | ForEach-Object {
    $relative = $_.FullName.Substring($pkgRoot.Length).TrimStart('\')
    if ($_.Name -eq '.env') { $leaks += $relative }
    if ($_.Name -eq 'deploy_helper.php') { $leaks += $relative }
    if ($_.Name -eq 'node_modules' -or $_.Name -eq '.git' -or $_.Name -eq 'tests') { $leaks += $relative }
    if ($_.Name -eq '.phpunit.result.cache' -or $_.Name -eq 'hot') { $leaks += $relative }
    if ($_.Extension -eq '.sql' -and $_.DirectoryName -ne $pkgRoot) { $leaks += $relative }
    if ($relative -match '^supermarket_pos_engr\\vendor\\(fakerphp|phpunit|mockery|nunomaduro\\collision|sebastian|phar-io|myclabs)(\\|$)') { $leaks += $relative }
    if ($relative -match '^supermarket_pos_engr\\vendor\\laravel\\(boost|pail|pint|pao|mcp|roster|agent-detector)(\\|$)') { $leaks += $relative }
}
if ($leaks.Count -gt 0) {
    throw "Forbidden files found in package:`n$($leaks -join "`n")"
}

$devMarkers = @('fakerphp', 'phpunit', 'laravel\boost', 'nunomaduro\collision')
foreach ($marker in $devMarkers) {
    if (Test-Path (Join-Path $appRoot "vendor\$marker")) {
        throw "Dev package still present in vendor: $marker"
    }
}

# ---------------------------------------------------------------------------
# 6. Zip
# ---------------------------------------------------------------------------
if (Test-Path $zipPath) { Remove-Item $zipPath -Force }
Write-Host 'Creating full production zip...'
[System.IO.Compression.ZipFile]::CreateFromDirectory($stagingBase, $zipPath, [System.IO.Compression.CompressionLevel]::Optimal, $false)

$buildStaging = Join-Path $env:TEMP ("toglamour_build_" + [Guid]::NewGuid().ToString('N').Substring(0, 8))
New-Item -ItemType Directory -Path (Join-Path $buildStaging 'build') -Force | Out-Null
Copy-Item (Join-Path $publicHtmlRoot 'build\*') -Destination (Join-Path $buildStaging 'build') -Recurse -Force
if (Test-Path $buildZipPath) { Remove-Item $buildZipPath -Force }
Write-Host 'Creating build-only zip...'
[System.IO.Compression.ZipFile]::CreateFromDirectory($buildStaging, $buildZipPath, [System.IO.Compression.CompressionLevel]::Optimal, $false)

Remove-Item $buildStaging -Recurse -Force
Remove-Item $stagingBase -Recurse -Force

$full = Get-Item $zipPath
$build = Get-Item $buildZipPath
$hash = Get-FileHash $zipPath -Algorithm SHA256

Write-Host ''
Write-Host '========================================='
Write-Host 'Production packages created'
Write-Host "Full package:  $($full.FullName)"
Write-Host "               $([math]::Round($full.Length / 1MB, 2)) MB"
Write-Host "               SHA256 $($hash.Hash)"
Write-Host "Build package: $($build.FullName)"
Write-Host "               $([math]::Round($build.Length / 1KB, 2)) KB"
Write-Host '========================================='
