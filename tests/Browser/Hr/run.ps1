param(
    [string] $PlaywrightModule,
    [string] $BrowserExecutable,
    [int] $Port = 8786
)

$ErrorActionPreference = 'Stop'
$fixtureRoot = Join-Path ([IO.Path]::GetTempPath()) ('kaphongerp-hr-browser-fixture-' + [guid]::NewGuid().ToString('N'))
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
$env:APP_CONFIG_CACHE = Join-Path $fixtureRoot 'unused-config-cache.php'
$env:DB_CONNECTION = 'sqlite'
$env:DB_URL = '(null)'
$env:DB_DATABASE = Join-Path $fixtureRoot 'hr-browser.sqlite'
$env:SESSION_DRIVER = 'database'
$env:SESSION_SECURE_COOKIE = 'false'
$env:CACHE_STORE = 'array'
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
$runner = Start-Process @launch

try {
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
    if (!$runner.HasExited) { Stop-Process -InputObject $runner }
    Write-Output "Isolated browser fixture and logs: $fixtureRoot"
}

exit $result
