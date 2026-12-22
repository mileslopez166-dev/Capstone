param(
    [string]$Php = 'php',
    [string]$Python = 'python',
    [string]$Node = 'node',
    [string]$FixtureScript = 'scripts/qa/classification-recovery-fixture.php',
    [string]$BrowserScript = 'tests/Browser/classification-recovery.cjs',
    [string]$OutputDirectory = '',
    [switch]$KeepTestDatabase
)

$ErrorActionPreference = 'Stop'
$taskRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$taskRuntime = Join-Path $taskRoot 'storage/app/classification-recovery-runtime.json'
$taskProcesses = [System.Collections.Generic.List[System.Diagnostics.Process]]::new()
$taskOriginalEnvironment = @{}
$taskExit = 1
$taskFixtureCreated = $false
Push-Location $taskRoot
try {
    & $Php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'
    if ($LASTEXITCODE -ne 0) { throw 'Use PHP 8.3 or later for the evidence runner.' }
    foreach ($taskPort in @(8097, 8098, 8099)) {
        $taskSocket = [System.Net.Sockets.TcpClient]::new()
        try {
            if ($taskSocket.ConnectAsync('127.0.0.1', $taskPort).Wait(200) -and $taskSocket.Connected) { throw "Port $taskPort is already in use." }
        } catch [System.AggregateException] {
            # Connection refused means the local QA port is available.
        } finally { $taskSocket.Dispose() }
    }
    & $Php $FixtureScript setup
    if ($LASTEXITCODE -ne 0) { throw 'Controlled fixture setup failed.' }
    $taskFixtureCreated = $true
    $taskConfig = Get-Content -LiteralPath $taskRuntime -Raw | ConvertFrom-Json
    foreach ($taskProperty in $taskConfig.environment.PSObject.Properties) {
        $taskOriginalEnvironment[$taskProperty.Name] = [Environment]::GetEnvironmentVariable($taskProperty.Name, 'Process')
        [Environment]::SetEnvironmentVariable($taskProperty.Name, [string]$taskProperty.Value, 'Process')
    }
    $taskOutput = if ($OutputDirectory) { [System.IO.Path]::GetFullPath($OutputDirectory) } else { Join-Path $taskRoot ('shareable/classification-recovery-evidence/' + [DateTime]::UtcNow.ToString('yyyyMMdd-HHmmss')) }
    New-Item -ItemType Directory -Path $taskOutput -Force | Out-Null
    foreach ($taskName in @('PGAALS_EVIDENCE_OUTPUT', 'PGAALS_PHP')) {
        $taskOriginalEnvironment[$taskName] = [Environment]::GetEnvironmentVariable($taskName, 'Process')
    }
    [Environment]::SetEnvironmentVariable('PGAALS_EVIDENCE_OUTPUT', $taskOutput, 'Process')
    [Environment]::SetEnvironmentVariable('PGAALS_PHP', $Php, 'Process')
    $taskPublic = Join-Path $taskRoot 'public'
    $taskRouter = Join-Path $taskRoot 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
    foreach ($taskPort in @(8097, 8098)) {
        $taskProcess = Start-Process -FilePath $Php -ArgumentList @('-S', "127.0.0.1:$taskPort", '-t', $taskPublic, $taskRouter) -WorkingDirectory $taskPublic -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskRoot "storage/logs/evidence-web-$taskPort.log") -RedirectStandardError (Join-Path $taskRoot "storage/logs/evidence-web-$taskPort-error.log")
        $taskProcesses.Add($taskProcess)
    }
    $taskProcess = Start-Process -FilePath $Python -ArgumentList @((Join-Path $taskRoot 'scripts/qa/controlled_ml_fixture.py')) -WorkingDirectory $taskRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskRoot 'storage/logs/evidence-ml.log') -RedirectStandardError (Join-Path $taskRoot 'storage/logs/evidence-ml-error.log')
    $taskProcesses.Add($taskProcess)
    $taskReady = $false
    foreach ($taskTry in 1..20) {
        try {
            $taskResponse = Invoke-WebRequest -Uri 'http://127.0.0.1:8097/login' -UseBasicParsing -TimeoutSec 3
            if ($taskResponse.StatusCode -eq 200) { $taskReady = $true; break }
        } catch { Start-Sleep -Milliseconds 500 }
    }
    if (-not $taskReady) { throw 'The controlled application server did not start.' }
    & $Node $BrowserScript
    $taskExit = $LASTEXITCODE
    Write-Output "Evidence output: $taskOutput"
} finally {
    foreach ($taskProcess in $taskProcesses) {
        if (-not $taskProcess.HasExited) { Stop-Process -Id $taskProcess.Id -ErrorAction SilentlyContinue }
    }
    if ($taskFixtureCreated -and -not $KeepTestDatabase) {
        & $Php $FixtureScript cleanup
    }
    foreach ($taskName in $taskOriginalEnvironment.Keys) {
        [Environment]::SetEnvironmentVariable($taskName, $taskOriginalEnvironment[$taskName], 'Process')
    }
    Pop-Location
}
exit $taskExit
