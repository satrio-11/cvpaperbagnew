param(
    [string]$ServerAddress = '127.0.0.1',
    [ValidateRange(1024,65535)][int]$Port = 8010
)

$ErrorActionPreference = 'Stop'
Push-Location (Join-Path $PSScriptRoot '..')
try {
    . (Join-Path $PSScriptRoot 'Enable-PhpGd.ps1')
    php scripts/prepare-browser-e2e.php
    if ($LASTEXITCODE -ne 0) { throw 'Fixture pengujian gagal dibuat.' }
    $fixture = Get-Content -LiteralPath 'artifacts/browser-fixture.json' -Raw | ConvertFrom-Json
    $env:APP_ENV = 'testing'
    $env:APP_DEBUG = 'false'
    $env:APP_URL = "http://${ServerAddress}:$Port"
    $env:DEMO_MODE = 'true'
    $env:DB_CONNECTION = 'sqlite'
    $env:DB_DATABASE = $fixture.database
    $env:DB_URL = "sqlite:///$($fixture.database.Replace('\','/'))"
    $env:PRIVATE_STORAGE_PATH = $fixture.private_storage
    $fixtureDirectory = Split-Path -Parent $fixture.database
    $env:APP_CONFIG_CACHE = Join-Path $fixtureDirectory 'config.php'
    $env:APP_ROUTES_CACHE = Join-Path $fixtureDirectory 'routes.php'
    $env:VIEW_COMPILED_PATH = Join-Path $fixtureDirectory 'compiled-views'
    New-Item -ItemType Directory -Path $env:VIEW_COMPILED_PATH -Force | Out-Null
    $env:SESSION_DRIVER = 'database'
    $env:SESSION_CONNECTION = 'sqlite'
    $env:SESSION_COOKIE = "iscp_automated_test_$Port"
    $env:SESSION_DOMAIN = 'null'
    $env:SESSION_SECURE_COOKIE = 'false'
    php artisan serve "--host=$ServerAddress" "--port=$Port" --tries=1 --no-reload
} finally {
    Pop-Location
}
