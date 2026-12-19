<#
.SYNOPSIS
    GEOFlow AI 爬虫采集端 — Windows 零常驻进程降级版每日推送脚本
.DESCRIPTION
    将昨日切割好的 ai_bot_all.log.YYYYMMDD 按 500 行分片并以 Gzip 压缩推送至 GEOFlow 接收网关。
#>
param(
    [Parameter(Mandatory = $true)]
    [string]$ServerCode,

    [Parameter(Mandatory = $true)]
    [string]$Token,

    [Parameter(Mandatory = $true)]
    [string]$Endpoint,

    [string]$LogFile = "",
    [int]$ChunkLines = 500
)

$ErrorActionPreference = "Stop"

if ([string]::IsNullOrWhiteSpace($LogFile)) {
    $Yesterday = (Get-Date).AddDays(-1).ToString("yyyyMMdd")
    $LogFile = "D:\BtSoft\wwwlogs\ai_bot_all.log.$Yesterday"
}

if (-not (Test-Path $LogFile)) {
    Write-Host "[SKIP] 日志文件不存在：$LogFile"
    exit 0
}

function Send-GzipChunk {
    param([string[]]$Lines)

    $PayloadText = ($Lines -join "`n") + "`n"
    $RawBytes = [System.Text.Encoding]::UTF8.GetBytes($PayloadText)

    $MemStream = New-Object System.IO.MemoryStream
    $GzipStream = New-Object System.IO.Compression.GzipStream($MemStream, [System.IO.Compression.CompressionMode]::Compress)
    $GzipStream.Write($RawBytes, 0, $RawBytes.Length)
    $GzipStream.Close()
    $CompressedBytes = $MemStream.ToArray()
    $MemStream.Dispose()

    $Headers = @{
        "Authorization"         = "Bearer $Token"
        "X-Crawler-Server-Code" = $ServerCode
        "Content-Encoding"      = "gzip"
    }

    $Response = Invoke-WebRequest `
        -Uri $Endpoint `
        -Method Post `
        -Headers $Headers `
        -ContentType "application/x-ndjson" `
        -Body $CompressedBytes `
        -TimeoutSec 30 `
        -UseBasicParsing

    if ($Response.StatusCode -ne 202 -and $Response.StatusCode -ne 200) {
        throw "推送失败，HTTP 状态码：$($Response.StatusCode)"
    }
}

$Buffer = New-Object System.Collections.Generic.List[string]
$ChunksSent = 0

$Reader = [System.IO.File]::OpenText($LogFile)
try {
    while ($null -ne ($Line = $Reader.ReadLine())) {
        $Trimmed = $Line.Trim()
        if ($Trimmed -eq "") { continue }
        $Buffer.Add($Trimmed)
        if ($Buffer.Count -ge $ChunkLines) {
            Send-GzipChunk -Lines $Buffer.ToArray()
            $ChunksSent++
            $Buffer.Clear()
        }
    }
    if ($Buffer.Count -gt 0) {
        Send-GzipChunk -Lines $Buffer.ToArray()
        $ChunksSent++
    }
} finally {
    $Reader.Dispose()
}

Write-Host "[OK] 服务器 $ServerCode 推送完成，共 $ChunksSent 个分片（来源：$LogFile）。"
