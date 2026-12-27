param([int]$Port = 8000, [string]$ServerAddress = 'localhost')
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
. (Join-Path $PSScriptRoot 'scripts/Enable-PhpGd.ps1')
if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) { throw 'Dependensi belum ada. Jalankan composer install terlebih dahulu.' }
if (-not (Test-Path -LiteralPath '.env')) { Copy-Item -LiteralPath '.env.example' -Destination '.env'; php artisan key:generate }
$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:DEMO_MODE = 'true'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $PSScriptRoot 'database/demo.sqlite'
$env:DB_URL = 'null'
$env:APP_URL = 'http://' + $ServerAddress + ':' + $Port
$env:SESSION_DOMAIN = 'null'
$env:PHP_CLI_SERVER_WORKERS = '1'
php artisan config:clear
if ($LASTEXITCODE -ne 0) { throw 'Gagal membersihkan konfigurasi.' }
php artisan demo:setup
if ($LASTEXITCODE -ne 0) { throw 'Gagal menyiapkan database demo.' }
Write-Host ('Akses server: ' + $env:APP_URL) -ForegroundColor Cyan
Write-Host 'Klien LAN: gunakan IP laptop server dan port yang sama. Ctrl+C untuk berhenti.'
php artisan serve --host=0.0.0.0 --port=$Port --no-reload
