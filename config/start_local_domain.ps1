$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$domain = "lunabeautyspa.local"
$hostsPath = Join-Path $env:SystemRoot "System32\drivers\etc\hosts"
$phpBin = if (Test-Path "C:\php\php.exe") { "C:\php\php.exe" } else { "php" }

Write-Host "==================================================" -ForegroundColor Cyan
Write-Host "  KHOI DONG WEBSITE LUNA BEAUTY & SPA" -ForegroundColor Cyan
Write-Host "==================================================" -ForegroundColor Cyan

function Test-HostsMapped([string]$path, [string]$hostName) {
    if (-not (Test-Path $path)) { return $false }
    $content = [System.IO.File]::ReadAllText($path)
    return ($content -match "(?m)^\s*127\.0\.0\.1\s+$([regex]::Escape($hostName))\b")
}

# 1. Dang ky ten mien noi bo vao file hosts neu chua co
if (-not (Test-HostsMapped $hostsPath $domain)) {
    Write-Host "[1/3] Dang dang ky ten mien http://$domain/ vao file hosts cua Windows..." -ForegroundColor Yellow
    Write-Host "      Vui long bam 'Yes' tren hop thoai UAC neu duoc hoi." -ForegroundColor Gray

    $elevCmd = @'
$p = '__HOSTS__'
$c = [System.IO.File]::ReadAllText($p)
if ($c -notmatch '(?m)^\s*127\.0\.0\.1\s+lunabeautyspa\.local\b') {
    $prefix = if ($c.Length -gt 0 -and -not $c.EndsWith("`n")) { "`r`n" } else { "" }
    [System.IO.File]::AppendAllText($p, "${prefix}127.0.0.1 lunabeautyspa.local`r`n", [System.Text.Encoding]::ASCII)
}
'@.Replace('__HOSTS__', $hostsPath.Replace("'", "''"))
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::Unicode.GetBytes($elevCmd))
    try {
        Start-Process powershell -Verb RunAs -Wait -ArgumentList "-NoProfile -ExecutionPolicy Bypass -EncodedCommand $encoded"
    } catch {
        Write-Host "[!] Ban da huy cap quyen Administrator hoac khong the mo UAC." -ForegroundColor Red
    }
}

$useDomain = Test-HostsMapped $hostsPath $domain

# 2. Kiem tra cong 80 co trong khong (de bo :8000), neu ban thi dung 8000
$port = 8000
try {
    $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Any, 80)
    $listener.Start()
    $listener.Stop()
    $port = 80
} catch {
    $port = 8000
}

if ($useDomain) {
    $url = if ($port -eq 80) { "http://$domain/" } else { "http://${domain}:$port/" }
} else {
    Write-Host "[!] Chua them duoc $domain vao file hosts; tam chay voi localhost." -ForegroundColor Yellow
    $url = "http://localhost:$port/"
}

Write-Host "[2/3] Mo trinh duyet tai: $url" -ForegroundColor Green
Write-Host "[3/3] PHP Server dang chay tren cong $port (Nhan Ctrl+C de dung)..." -ForegroundColor Green
Write-Host ""

# Mo trinh duyet sau 1 giay de server san sang
$openCmd = "Start-Sleep -Seconds 1; Start-Process '$url'"
$openEnc = [Convert]::ToBase64String([System.Text.Encoding]::Unicode.GetBytes($openCmd))
Start-Process powershell -WindowStyle Hidden -ArgumentList "-NoProfile -EncodedCommand $openEnc"

# Chay PHP Built-in Server o foreground
& $phpBin -S "0.0.0.0:$port" -t $root
