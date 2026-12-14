param(
    [string] $PlaywrightModule,
    [string] $BrowserExecutable,
    [int] $Port = 8786
)

$ErrorActionPreference = 'Stop'
$fixtureId = [guid]::NewGuid().ToString('N')
$fixtureRoot = Join-Path ([IO.Path]::GetTempPath()) ('kaphongerp-hr-browser-fixture-' + $fixtureId)
New-Item -ItemType Directory -Path $fixtureRoot | Out-Null

$env:HR_BROWSER_URL = "http://127.0.0.1:$Port"
$env:HR_BROWSER_ARTIFACTS = $fixtureRoot
$env:HR_BROWSER_PASSWORD = [guid]::NewGuid().ToString('N')
$env:HR_PLAYWRIGHT_MODULE = $PlaywrightModule
$env:HR_BROWSER_EXECUTABLE = $BrowserExecutable
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = $env:HR_BROWSER_URL
$env:APP_KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
$env:APP_CONFIG_CACHE = "bootstrap/cache/browser-$fixtureId-config.php"
$env:APP_ROUTES_CACHE = "bootstrap/cache/browser-$fixtureId-routes.php"
$env:VIEW_COMPILED_PATH = Join-Path $fixtureRoot 'views'
New-Item -ItemType Directory -Path $env:VIEW_COMPILED_PATH | Out-Null
$env:DB_CONNECTION = 'sqlite'
$env:DB_URL = '(null)'
$env:DB_DATABASE = Join-Path $fixtureRoot 'hr-browser.sqlite'
$env:SESSION_DRIVER = 'database'
$env:SESSION_SECURE_COOKIE = 'false'
$env:CACHE_STORE = 'database'
$env:QUEUE_CONNECTION = 'database'
$env:HR_ATTENDANCE_SCHEDULE = 'false'
$env:LOG_CHANNEL = 'null'
$env:HR_DEVICE_NETWORKS = '127.0.0.1/32'

New-Item -ItemType File -Path $env:DB_DATABASE | Out-Null
php tests/Browser/Hr/seed.php
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

$serverRouter = (Resolve-Path 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php').Path
$launch = @{
    FilePath = (Get-Command php.exe).Source
    WorkingDirectory = (Resolve-Path 'public').Path
    ArgumentList = @('-S', "127.0.0.1:$Port", ('"' + $serverRouter + '"'))
    WindowStyle = 'Hidden'
    PassThru = $true
    RedirectStandardOutput = Join-Path $fixtureRoot 'php-out.log'
    RedirectStandardError = Join-Path $fixtureRoot 'php-err.log'
}
$runner = $null
try {
    php artisan route:cache
    if ($LASTEXITCODE -ne 0 -or !(Test-Path -LiteralPath $env:APP_ROUTES_CACHE)) {
        throw 'Failed to cache routes for the isolated browser fixture.'
    }
    $runner = Start-Process @launch
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        if ($runner.HasExited) { throw 'The PHP test router exited.' }
        try {
            if ((Invoke-WebRequest -UseBasicParsing -Uri "$env:HR_BROWSER_URL/up" -TimeoutSec 2).StatusCode -eq 200) { break }
        } catch {
            if ($attempt -eq 19) { throw }
        }
        Start-Sleep -Milliseconds 250
    }

    node tests/Browser/Hr/smoke.mjs
    $result = $LASTEXITCODE
} finally {
    if ($runner -and !$runner.HasExited) { Stop-Process -InputObject $runner }
    php artisan route:clear
    Write-Output "Isolated browser fixture and logs: $fixtureRoot"
}

exit $result
