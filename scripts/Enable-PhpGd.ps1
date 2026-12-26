$ErrorActionPreference = 'Stop'
$phpModules = @(& php -m)
if ($LASTEXITCODE -ne 0) { throw 'PHP CLI tidak dapat dijalankan.' }
if ($phpModules -notcontains 'gd') {
    $extensionLine = & php -i | Select-String '^extension_dir => '
    $extensionDirectory = ([string]$extensionLine -split ' => ')[1]
    if (-not $extensionDirectory) { throw 'Direktori ekstensi PHP tidak ditemukan.' }
    if (-not [System.IO.Path]::IsPathRooted($extensionDirectory)) {
        $extensionDirectory = Join-Path (Split-Path -Parent (Get-Command php).Source) $extensionDirectory
    }
    if (-not (Test-Path -LiteralPath (Join-Path $extensionDirectory 'php_gd.dll'))) {
        throw 'Ekstensi GD diperlukan untuk demo dan PDF. Aktifkan GD pada PHP CLI yang digunakan.'
    }
    $scanDirectory = Join-Path (Split-Path -Parent $PSScriptRoot) '.tools/php-ini'
    New-Item -ItemType Directory -Path $scanDirectory -Force | Out-Null
    Set-Content -LiteralPath (Join-Path $scanDirectory 'gd.ini') -Value 'extension=gd' -Encoding ASCII
    # An empty component preserves PHP's default scan directory; existing configuration stays intact.
    $env:PHP_INI_SCAN_DIR = [string]$env:PHP_INI_SCAN_DIR + [System.IO.Path]::PathSeparator + $scanDirectory
    $phpModules = @(& php -m)
    if ($LASTEXITCODE -ne 0 -or $phpModules -notcontains 'gd') { throw 'GD belum berhasil dimuat. Periksa konfigurasi PHP CLI.' }
}
