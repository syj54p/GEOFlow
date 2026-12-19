#Requires -RunAsAdministrator
<#
.SYNOPSIS
    GEOFlow AI 爬虫采集端 — Windows 宝塔 Nginx 一键部署脚本
.DESCRIPTION
    1. 安装 Nginx 公共 AI 爬虫分流规则与站点单行 include 片段，nginx -t 校验失败自动回滚。
    2. 渲染 Vector 采集配置（256MB 磁盘缓冲上限 + drop_newest 熔断）。
    3. 注册每日日志切割计划任务（保留 7 天）与开机自启采集计划任务。
#>
param(
    [Parameter(Mandatory = $true)]
    [string]$ServerCode,

    [Parameter(Mandatory = $true)]
    [string]$Token,

    [Parameter(Mandatory = $true)]
    [string]$Endpoint,

    [string]$BtRoot = "D:\BtSoft",
    [string]$VectorExe = "D:\BtSoft\vector\bin\vector.exe",
    [switch]$SkipVector
)

$ErrorActionPreference = "Stop"

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$NginxDir = Join-Path $BtRoot "nginx"
$NginxConfDir = Join-Path $NginxDir "conf"
$NginxExe = Join-Path $NginxDir "nginx.exe"
$LogDir = Join-Path $BtRoot "wwwlogs"
$LogPathWin = Join-Path $LogDir "ai_bot_all.log"
$LogPathPosix = $LogPathWin -replace '\\', '/'
$SnippetsDir = Join-Path $NginxConfDir "snippets"
$CommonTarget = Join-Path $SnippetsDir "00_ai_bot_common.conf"
$IncludeTarget = Join-Path $SnippetsDir "ai_bot_include.conf"
$CommonTargetPosix = $CommonTarget -replace '\\', '/'
$IncludeTargetPosix = $IncludeTarget -replace '\\', '/'

if (-not (Test-Path $NginxExe)) {
    throw "未找到 Nginx 可执行文件：$NginxExe，请通过 -BtRoot 指定正确宝塔根目录。"
}

Write-Host "[1/4] 写入 Nginx 全局爬虫分流片段..." -ForegroundColor Cyan
New-Item -ItemType Directory -Force -Path $SnippetsDir, $LogDir | Out-Null
Copy-Item -Force (Join-Path $ScriptDir "nginx\00_ai_bot_common.conf") $CommonTarget

$IncludeContent = "# 由 GEOFlow 自动生成：在目标客户站点 server {} 中追加 include`naccess_log $LogPathPosix ai_bot_json if=`$is_ai_bot;`n"
[System.IO.File]::WriteAllText($IncludeTarget, $IncludeContent, (New-Object System.Text.UTF8Encoding($false)))

if (-not (Test-Path $LogPathWin)) {
    New-Item -ItemType File -Force -Path $LogPathWin | Out-Null
}

$NginxMain = Join-Path $NginxConfDir "nginx.conf"
$MainText = [System.IO.File]::ReadAllText($NginxMain)
$BackupMain = "$NginxMain.geoflow.bak.$(Get-Date -Format 'yyyyMMddHHmmss')"

if ($MainText -notmatch "00_ai_bot_common\.conf") {
    Copy-Item -Force $NginxMain $BackupMain
    $Updated = [regex]::Replace(
        $MainText,
        '(?m)^(\s*http\s*\{)',
        "`$1`r`n    include $CommonTargetPosix;",
        1
    )
    [System.IO.File]::WriteAllText($NginxMain, $Updated, (New-Object System.Text.UTF8Encoding($false)))
}

Write-Host "[2/4] 校验并重载 Nginx（失败将自动回滚）..." -ForegroundColor Cyan
Push-Location $NginxDir
try {
    & $NginxExe -t
    if ($LASTEXITCODE -ne 0) {
        if (Test-Path $BackupMain) {
            Move-Item -Force $BackupMain $NginxMain
        }
        throw "nginx -t 校验失败，已回滚 nginx.conf。"
    }
    & $NginxExe -s reload
} finally {
    Pop-Location
}

Write-Host "[3/4] 注册每日 00:05 日志切割计划任务（保留 7 天）..." -ForegroundColor Cyan
$RotateScriptDir = Join-Path $BtRoot "geoflow-crawler"
New-Item -ItemType Directory -Force -Path $RotateScriptDir | Out-Null
$RotateScript = Join-Path $RotateScriptDir "rotate-ai-bot-log.ps1"

@"
`$ErrorActionPreference = 'SilentlyContinue'
`$log = '$LogPathWin'
if (Test-Path `$log) {
    `$stamp = (Get-Date).AddDays(-1).ToString('yyyyMMdd')
    `$archive = "`$log.`$stamp"
    Move-Item -Force `$log `$archive
    Push-Location '$NginxDir'
    & '$NginxExe' -s reopen
    Pop-Location
    Get-ChildItem -Path '$LogDir' -Filter 'ai_bot_all.log.*' |
        Where-Object { `$_.LastWriteTime -lt (Get-Date).AddDays(-7) } |
        Remove-Item -Force
}
"@ | Set-Content -Path $RotateScript -Encoding UTF8

$RotateAction = New-ScheduledTaskAction -Execute "powershell.exe" -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$RotateScript`""
$RotateTrigger = New-ScheduledTaskTrigger -Daily -At "00:05"
Register-ScheduledTask -TaskName "GEOFlow-AiBot-LogRotate" -Action $RotateAction -Trigger $RotateTrigger -RunLevel Highest -Force | Out-Null

if ($SkipVector) {
    Write-Host "[完成] 已按 -SkipVector 模式完成 Nginx 与日志切割配置。请配置 push-daily-fallback.ps1 计划任务。" -ForegroundColor Green
    Write-Host "站点挂载指令：include $IncludeTargetPosix;" -ForegroundColor Yellow
    exit 0
}

Write-Host "[4/4] 生成 Vector 配置并注册开机自启采集任务..." -ForegroundColor Cyan
$VectorDataDir = Join-Path $RotateScriptDir "vector-data"
New-Item -ItemType Directory -Force -Path $VectorDataDir | Out-Null
$VectorToml = Join-Path $RotateScriptDir "vector.toml"

$Template = [System.IO.File]::ReadAllText((Join-Path $ScriptDir "vector\vector.windows.toml.template"))
$Rendered = $Template.
    Replace("__DATA_DIR__", ($VectorDataDir -replace '\\', '/')).
    Replace("__LOG_PATH__", $LogPathPosix).
    Replace("__SERVER_CODE__", $ServerCode).
    Replace("__INGEST_ENDPOINT__", $Endpoint).
    Replace("__INGEST_TOKEN__", $Token)
[System.IO.File]::WriteAllText($VectorToml, $Rendered, (New-Object System.Text.UTF8Encoding($false)))

if (Test-Path $VectorExe) {
    & $VectorExe validate --no-environment $VectorToml
    if ($LASTEXITCODE -ne 0) {
        throw "Vector 配置校验失败：$VectorToml"
    }
    $VecAction = New-ScheduledTaskAction -Execute $VectorExe -Argument "--config `"$VectorToml`""
    $VecTrigger = New-ScheduledTaskTrigger -AtStartup
    $VecSettings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::Zero)
    Register-ScheduledTask -TaskName "GEOFlow-Crawler-Vector" -Action $VecAction -Trigger $VecTrigger -Settings $VecSettings -User "SYSTEM" -RunLevel Highest -Force | Out-Null
    Start-ScheduledTask -TaskName "GEOFlow-Crawler-Vector"
} else {
    Write-Warning "未找到 $VectorExe，已生成配置文件 $VectorToml。请下载 Windows 版 Vector 二进制放入该路径后重新运行本脚本。"
}

Write-Host ""
Write-Host "============================================================" -ForegroundColor Green
Write-Host "部署完成！在需要监控的客户站点 Nginx server {} 块中追加：" -ForegroundColor Green
Write-Host "  include $IncludeTargetPosix;" -ForegroundColor Yellow
Write-Host "然后重载 Nginx 即可。" -ForegroundColor Green
Write-Host "============================================================" -ForegroundColor Green
