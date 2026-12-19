#!/usr/bin/env bash
# GEOFlow AI 爬虫采集端 — Linux 宝塔（及标准 Nginx）一键部署脚本
# 特性：零业务侵入、nginx -t 校验失败自动回滚、256MB 磁盘缓冲上限熔断

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

SERVER_CODE=""
INGEST_TOKEN=""
INGEST_ENDPOINT=""
NGINX_CONF_DIR="/www/server/nginx/conf"
NGINX_BIN="/www/server/nginx/sbin/nginx"
LOG_PATH="/www/wwwlogs/ai_bot_all.log"
VECTOR_DATA_DIR="/var/lib/vector/geoflow-crawler"
VECTOR_CONFIG_DIR="/etc/geoflow-crawler"
SKIP_VECTOR=0

usage() {
    cat <<EOF
用法:
  sudo bash $0 --server-code <CODE> --token <TOKEN> --endpoint <URL> [选项]

必填参数:
  --server-code   GEOFlow 中注册的服务器标识（如 srv-aliyun-hn-01）
  --token         该服务器专属 ingest_token
  --endpoint      GEOFlow 接收网关地址（如 https://geo.example.com/api/v1/crawler-telemetry/ingest）

可选参数:
  --nginx-conf-dir  Nginx conf 目录（默认 /www/server/nginx/conf）
  --nginx-bin       Nginx 可执行文件路径（默认 /www/server/nginx/sbin/nginx）
  --log-path        全机 AI 爬虫汇总日志路径（默认 /www/wwwlogs/ai_bot_all.log）
  --skip-vector     仅安装 Nginx 分流与 logrotate（用于零常驻降级版）
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --server-code)    SERVER_CODE="$2"; shift 2 ;;
        --token)          INGEST_TOKEN="$2"; shift 2 ;;
        --endpoint)       INGEST_ENDPOINT="$2"; shift 2 ;;
        --nginx-conf-dir) NGINX_CONF_DIR="$2"; shift 2 ;;
        --nginx-bin)      NGINX_BIN="$2"; shift 2 ;;
        --log-path)       LOG_PATH="$2"; shift 2 ;;
        --skip-vector)    SKIP_VECTOR=1; shift 1 ;;
        -h|--help)        usage; exit 0 ;;
        *)                echo "未知参数: $1" >&2; usage; exit 1 ;;
    esac
done

if [[ -z "$SERVER_CODE" || -z "$INGEST_TOKEN" || -z "$INGEST_ENDPOINT" ]]; then
    echo "错误：--server-code、--token 和 --endpoint 均为必填项。" >&2
    usage
    exit 1
fi

if [[ ! -x "$NGINX_BIN" ]]; then
    if command -v nginx >/dev/null 2>&1; then
        NGINX_BIN="$(command -v nginx)"
    else
        echo "错误：未找到 nginx 可执行文件（$NGINX_BIN），请通过 --nginx-bin 指定。" >&2
        exit 1
    fi
fi

if [[ ! -f "${NGINX_CONF_DIR}/nginx.conf" ]]; then
    echo "错误：未找到 ${NGINX_CONF_DIR}/nginx.conf，请通过 --nginx-conf-dir 指定。" >&2
    exit 1
fi

echo "[1/5] 部署 Nginx 全局 AI 爬虫分流规则与站点挂载片段..."
mkdir -p "${NGINX_CONF_DIR}/snippets" "$(dirname "$LOG_PATH")"

COMMON_TARGET="${NGINX_CONF_DIR}/snippets/00_ai_bot_common.conf"
INCLUDE_TARGET="${NGINX_CONF_DIR}/snippets/ai_bot_include.conf"
NGINX_MAIN="${NGINX_CONF_DIR}/nginx.conf"
BACKUP_MAIN="${NGINX_MAIN}.geoflow.bak.$(date +%Y%m%d%H%M%S)"

cp "${SCRIPT_DIR}/nginx/00_ai_bot_common.conf" "$COMMON_TARGET"
printf '# 由 GEOFlow 自动生成：在目标站点 server {} 块内 include 此文件\naccess_log %s ai_bot_json if=$is_ai_bot;\n' "$LOG_PATH" > "$INCLUDE_TARGET"

touch "$LOG_PATH"
chmod 0644 "$LOG_PATH"

if ! grep -Fq "snippets/00_ai_bot_common.conf" "$NGINX_MAIN"; then
    cp "$NGINX_MAIN" "$BACKUP_MAIN"
    awk -v inc="    include ${COMMON_TARGET};" '
        !inserted && /^[[:space:]]*http[[:space:]]*\{/ {
            print
            print inc
            inserted = 1
            next
        }
        { print }
    ' "$BACKUP_MAIN" > "$NGINX_MAIN"
fi

echo "[2/5] 校验 Nginx 配置语法（失败将自动回滚）..."
if ! "$NGINX_BIN" -t; then
    echo "错误：nginx -t 校验失败，正在回滚 nginx.conf..." >&2
    if [[ -f "$BACKUP_MAIN" ]]; then
        mv "$BACKUP_MAIN" "$NGINX_MAIN"
    fi
    exit 1
fi

"$NGINX_BIN" -s reload
echo "Nginx 重载成功。"

echo "[3/5] 配置 logrotate 每日自动切割（最多保留 7 天）..."
if [[ -d /etc/logrotate.d ]]; then
    sed "s|/www/wwwlogs/ai_bot_all.log|${LOG_PATH}|g" "${SCRIPT_DIR}/nginx/logrotate-ai-bot" > /etc/logrotate.d/geoflow-ai-bot
    chmod 0644 /etc/logrotate.d/geoflow-ai-bot
fi

if [[ "$SKIP_VECTOR" -eq 1 ]]; then
    echo "[完成] 已按 --skip-vector 模式仅完成 Nginx 分流与日志切割。"
    echo "下一步：在各客户站点 server {} 中追加：include ${INCLUDE_TARGET}; 并配置 push-daily-fallback.sh 定时任务。"
    exit 0
fi

echo "[4/5] 渲染 Vector 采集配置（含 256MB 磁盘缓冲上限熔断）..."
mkdir -p "$VECTOR_CONFIG_DIR" "$VECTOR_DATA_DIR"
VECTOR_TOML="${VECTOR_CONFIG_DIR}/vector.toml"

sed \
    -e "s|__DATA_DIR__|${VECTOR_DATA_DIR}|g" \
    -e "s|__LOG_PATH__|${LOG_PATH}|g" \
    -e "s|__SERVER_CODE__|${SERVER_CODE}|g" \
    -e "s|__INGEST_ENDPOINT__|${INGEST_ENDPOINT}|g" \
    -e "s|__INGEST_TOKEN__|${INGEST_TOKEN}|g" \
    "${SCRIPT_DIR}/vector/vector.linux.toml.template" > "$VECTOR_TOML"
chmod 0600 "$VECTOR_TOML"

echo "[5/5] 检查 Vector 二进制并注册 systemd 服务..."
VECTOR_BIN="$(command -v vector || true)"
if [[ -z "$VECTOR_BIN" ]]; then
    echo "提示：系统尚未安装 vector，正在尝试官方安装脚本（若内网受限请手动放置 vector 二进制至 /usr/local/bin/vector）..."
    curl --proto '=https' --tlsv1.2 -sSfL https://sh.vector.dev | bash -s -- -y --prefix /usr/local
    VECTOR_BIN="/usr/local/bin/vector"
fi

"$VECTOR_BIN" validate --no-environment "$VECTOR_TOML"

cat > /etc/systemd/system/geoflow-crawler-vector.service <<EOF
[Unit]
Description=GEOFlow AI Crawler Log Shipper (Vector)
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
ExecStart=${VECTOR_BIN} --config ${VECTOR_TOML}
Restart=always
RestartSec=5
MemoryMax=128M
CPUQuota=20%

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable --now geoflow-crawler-vector.service

echo ""
echo "============================================================"
echo "部署完成！"
echo "1. 服务状态：systemctl status geoflow-crawler-vector --no-pager"
echo "2. 在需要纳管的客户站点 server {} 块中追加以下 1 行并 reload Nginx："
echo "   include ${INCLUDE_TARGET};"
echo "============================================================"
