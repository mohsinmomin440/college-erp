param(
    [int]$Port = 8000,
    [string]$MySqlBin = "C:\xampp\mysql\bin\mysqld.exe"
)

$ErrorActionPreference = "Stop"
$Root = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path
Set-Location $Root

$cloudflaredCmd = Get-Command cloudflared -ErrorAction SilentlyContinue
$localCloudflared = Join-Path $env:LOCALAPPDATA "Programs\cloudflared\cloudflared.exe"
$cloudflaredExe = if ($cloudflaredCmd) {
    $cloudflaredCmd.Source
} elseif (Test-Path $localCloudflared) {
    $localCloudflared
} else {
    Write-Host "Downloading cloudflared.exe to $localCloudflared..." -ForegroundColor Cyan
    New-Item -ItemType Directory -Force -Path (Split-Path $localCloudflared -Parent) | Out-Null
    Invoke-WebRequest -Uri "https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe" -OutFile $localCloudflared
    $localCloudflared
}

if (-not (Test-Path "public\build\manifest.json")) {
    Write-Host "Building Vite assets..." -ForegroundColor Cyan
    npm run build
}

$mysqlRunning = (Test-NetConnection -ComputerName 127.0.0.1 -Port 3306 -WarningAction SilentlyContinue).TcpTestSucceeded
$startedMySql = $null
if (-not $mysqlRunning) {
    if (-not (Test-Path $MySqlBin)) {
        Write-Error "MySQL is not running on 127.0.0.1:3306 and $MySqlBin was not found."
    }
    Write-Host "Starting local MySQL..." -ForegroundColor Cyan
    $mysqlRoot = Split-Path (Split-Path $MySqlBin -Parent) -Parent
    $startedMySql = Start-Process -FilePath $MySqlBin -ArgumentList "--defaults-file=mysql\bin\my.ini", "--standalone" -WorkingDirectory $mysqlRoot -WindowStyle Hidden -PassThru
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Seconds 1
        if ((Test-NetConnection -ComputerName 127.0.0.1 -Port 3306 -WarningAction SilentlyContinue).TcpTestSucceeded) {
            break
        }
    }
}

Write-Host "Starting Laravel server, queue worker, and scheduler..." -ForegroundColor Cyan
$webProc = Start-Process -FilePath "php" -ArgumentList "artisan", "serve", "--host=127.0.0.1", "--port=$Port" -WorkingDirectory $Root -WindowStyle Hidden -PassThru
$queueProc = Start-Process -FilePath "php" -ArgumentList "artisan", "queue:work", "--sleep=3", "--tries=3" -WorkingDirectory $Root -WindowStyle Hidden -PassThru
$schedProc = Start-Process -FilePath "php" -ArgumentList "artisan", "schedule:work" -WorkingDirectory $Root -WindowStyle Hidden -PassThru

try {
    Write-Host "Opening Cloudflare Quick Tunnel for http://127.0.0.1:$Port (Ctrl+C to stop)..." -ForegroundColor Green
    & $cloudflaredExe tunnel --url "http://127.0.0.1:$Port"
} finally {
    Write-Host "`nStopping local processes..." -ForegroundColor Yellow
    foreach ($proc in @($webProc, $queueProc, $schedProc, $startedMySql)) {
        if ($proc -and -not $proc.HasExited) {
            Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
        }
    }
}
