<#
.SYNOPSIS
    Runs the Nuzuln load test level after level (100, 200, 500, 1000 ... concurrent users) and keeps
    each level's k6 summary and, for a local server, the machine's CPU and memory while it ran.

.DESCRIPTION
    Each level ramps up to its number of virtual users, holds them, then ramps down (loadtest/scenario.js).
    The run stops at the first level the server cannot carry (more than 10% failed requests or a p95 above
    10 s): the levels after it would only measure a server already on its knees.

    Then: python loadtest/report.py <results folder>  builds the HTML report with its charts.

    Never point this at the institutes' server: it is meant for the demo installation (NUZULN_DEMO=true),
    and the accounts it uses come from loadtest/prepare.php, which refuses anywhere else.

.EXAMPLE
    .\loadtest\run.ps1 -Users $env:TEMP\users.json
.EXAMPLE
    .\loadtest\run.ps1 -Users users.json -BaseUrl https://demo.nuzuln.com -Levels 50,100,200 -Label server -NoMonitor
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory)] [string]$Users,
    [int[]]$Levels = @(100, 200, 500, 1000, 1500, 2000, 3000, 4000, 5000),
    [string]$BaseUrl = 'http://127.0.0.1:8088',
    [string]$Ramp = '30s',
    [string]$Hold = '90s',
    [string]$Label = 'local',
    [string]$OutDir,
    [int]$Cooldown = 20,
    [switch]$NoMonitor
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
if (-not $OutDir) { $OutDir = Join-Path $root "loadtest/results/$(Get-Date -Format 'yyyy-MM-dd_HHmm')-$Label" }
New-Item -ItemType Directory -Force -Path $OutDir | Out-Null
$Users = (Resolve-Path $Users).Path

$cpu = Get-CimInstance Win32_Processor | Select-Object -First 1
$meta = [ordered]@{
    label     = $Label
    base_url  = $BaseUrl
    started   = (Get-Date).ToString('s')
    ramp      = $Ramp
    hold      = $Hold
    cpu       = $cpu.Name.Trim()
    cores     = $cpu.NumberOfCores
    threads   = $cpu.NumberOfLogicalProcessors
    memory_gb = [math]::Round((Get-CimInstance Win32_ComputerSystem).TotalPhysicalMemory / 1GB, 1)
    k6        = (& k6 version | Select-Object -First 1)
    levels    = @()
}

# Samples the machine every 2 s until the stop file appears: total CPU, free memory, and the web server's
# CPU and memory (Apache with PHP inside it), plus k6's own CPU, since it runs on the same machine.
$monitor = {
    param($csv, $stop)
    'time,cpu_total,mem_available_mb,server_cpu,server_mem_mb,k6_cpu' | Set-Content $csv
    $threads = [Environment]::ProcessorCount
    while (-not (Test-Path $stop)) {
        try {
            $s = (Get-Counter -ErrorAction SilentlyContinue -Counter @(
                    '\Processor(_Total)\% Processor Time', '\Memory\Available MBytes',
                    '\Process(httpd*)\% Processor Time', '\Process(httpd*)\Working Set - Private',
                    '\Process(k6*)\% Processor Time')).CounterSamples
            $get = { param($like) ($s | Where-Object Path -Like $like | Measure-Object CookedValue -Sum).Sum }
            [string]::Format([Globalization.CultureInfo]::InvariantCulture, '{0},{1:F1},{2:F0},{3:F1},{4:F0},{5:F1}',
                (Get-Date).ToString('HH:mm:ss'),
                (& $get '*processor(_total)*'), (& $get '*available mbytes'),
                ((& $get '*process(httpd*)\% processor time') / $threads), ((& $get '*process(httpd*)\working set*') / 1MB),
                ((& $get '*process(k6*)\% processor time') / $threads)) | Add-Content $csv
        }
        catch { }
        Start-Sleep -Milliseconds 1000
    }
}

foreach ($vus in $Levels) {
    Write-Host "`n=== $vus concurrent users ($Ramp up, $Hold hold)" -ForegroundColor Cyan
    $summary = Join-Path $OutDir "level-$vus.json"
    $system = Join-Path $OutDir "system-$vus.csv"
    $stop = Join-Path $OutDir ".stop-$vus"

    $job = $null
    if (-not $NoMonitor) { $job = Start-Job -ScriptBlock $monitor -ArgumentList $system, $stop }

    $started = Get-Date
    & k6 run --quiet --summary-export $summary -e USERS=$Users -e VUS=$vus -e BASE_URL=$BaseUrl -e RAMP=$Ramp -e HOLD=$Hold `
        (Join-Path $PSScriptRoot 'scenario.js') 2>&1 | Out-File (Join-Path $OutDir "level-$vus.log") -Encoding utf8
    $exit = $LASTEXITCODE
    $ended = Get-Date

    if ($job) { New-Item -ItemType File -Force $stop | Out-Null; $job | Wait-Job -Timeout 15 | Out-Null; $job | Remove-Job -Force; Remove-Item -Force $stop }

    $meta.levels += [ordered]@{ vus = $vus; started = $started.ToString('s'); ended = $ended.ToString('s'); k6_exit = $exit }
    $meta | ConvertTo-Json -Depth 5 | Set-Content (Join-Path $OutDir 'meta.json') -Encoding utf8

    if (-not (Test-Path $summary)) { Write-Host 'k6 wrote no summary - stopping.' -ForegroundColor Red; break }
    $m = (Get-Content $summary -Raw | ConvertFrom-Json).metrics
    $failed = [double]$m.http_req_failed.value
    $p95 = [double]$m.http_req_duration.'p(95)'
    Write-Host ('failed {0:P2} · p95 {1:N0} ms · {2:N0} req/s' -f $failed, $p95, [double]$m.http_reqs.rate)

    if ($failed -gt 0.10 -or $p95 -gt 10000) {
        Write-Host "The server cannot carry $vus users - the run stops here." -ForegroundColor Yellow
        break
    }
    Start-Sleep -Seconds $Cooldown
}

Write-Host "`nResults: $OutDir`nReport : python loadtest/report.py `"$OutDir`"" -ForegroundColor Green
