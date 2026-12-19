#!/usr/bin/env bash
# GEOFlow AI 爬虫采集端 — 零常驻进程降级版推送脚本（Linux Cron）
# 将昨日切割好的 JSONL 日志按 500 行分片 + Gzip 压缩推送到 GEOFlow 接收网关。

set -euo pipefail

SERVER_CODE=""
INGEST_TOKEN=""
INGEST_ENDPOINT=""
LOG_FILE=""
CHUNK_LINES=500

while [[ $# -gt 0 ]]; do
    case "$1" in
        --server-code) SERVER_CODE="$2"; shift 2 ;;
        --token)       INGEST_TOKEN="$2"; shift 2 ;;
        --endpoint)    INGEST_ENDPOINT="$2"; shift 2 ;;
        --log-file)    LOG_FILE="$2"; shift 2 ;;
        --chunk-lines) CHUNK_LINES="$2"; shift 2 ;;
        *) echo "未知参数: $1" >&2; exit 1 ;;
    esac
done

if [[ -z "$SERVER_CODE" || -z "$INGEST_TOKEN" || -z "$INGEST_ENDPOINT" || -z "$LOG_FILE" ]]; then
    echo "用法: bash $0 --server-code <CODE> --token <TOKEN> --endpoint <URL> --log-file <PATH>" >&2
    exit 1
fi

if [[ ! -f "$LOG_FILE" ]]; then
    echo "[SKIP] 日志文件不存在: $LOG_FILE"
    exit 0
fi

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

if [[ "$LOG_FILE" == *.gz ]]; then
    gzip -dc "$LOG_FILE" | split -l "$CHUNK_LINES" - "$TMP_DIR/chunk_"
else
    split -l "$CHUNK_LINES" "$LOG_FILE" "$TMP_DIR/chunk_"
fi

SENT_CHUNKS=0
for chunk in "$TMP_DIR"/chunk_*; do
    [[ -f "$chunk" && -s "$chunk" ]] || continue
    gzip -c "$chunk" > "${chunk}.gz"
    HTTP_CODE=$(curl -sS -o /dev/null -w "%{http_code}" \
        -X POST "$INGEST_ENDPOINT" \
        -H "Authorization: Bearer ${INGEST_TOKEN}" \
        -H "X-Crawler-Server-Code: ${SERVER_CODE}" \
        -H "Content-Type: application/x-ndjson" \
        -H "Content-Encoding: gzip" \
        --data-binary "@${chunk}.gz" \
        --max-time 30)

    if [[ "$HTTP_CODE" != "202" && "$HTTP_CODE" != "200" ]]; then
        echo "[ERROR] 推送分片失败 (${chunk})，HTTP 状态码: ${HTTP_CODE}" >&2
        exit 1
    fi
    SENT_CHUNKS=$((SENT_CHUNKS + 1))
done

echo "[OK] 服务器 ${SERVER_CODE} 推送完成，共 ${SENT_CHUNKS} 个分片（来源：${LOG_FILE}）。"
