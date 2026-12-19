# GEOFlow AI 爬虫采集端部署包（客户生产机）

本目录用于将客户生产服务器（独立单站机或同机多站共享机）上的 AI 爬虫访问日志，以**零业务侵入、极低内存占用、磁盘上限熔断**的方式汇聚到 GEOFlow 中心聚合平台。

## 一、核心原则

1. **全机共享一份爬虫日志**：同一台服务器无论托管 1 个还是 30 个客户站点，全局只写一份 `ai_bot_all.log`（JSON 格式），靠日志内的 `host` 字段在 GEOFlow 中心端自动按白名单归属到对应客户站点，未登记域名或公网 IP 直扫自动进入隔离桶。
2. **双写不破坏原日志**：在需要纳管的站点 `server {}` 块内追加 1 行 `include` 即可，站点原有 `access_log` 保持不变。
3. **客户机安全熔断**：
   - `logrotate` / 计划任务每日切割，最多保留 7 天。
   - Vector 磁盘缓冲锁死 `256MB`，满队列策略 `drop_newest`——宁可丢弃监控日志，绝不撑爆客户业务盘或阻塞 Nginx。

## 二、前置准备（在 GEOFlow 中心端）

1. 通过运维 API（`POST /api/v1/crawler-monitor/admin/servers`）或命令行注册当前服务器并获取一次性 `ingest_token`：
   ```bash
   php artisan geoflow:crawler-server-create srv-aliyun-hn-01 "华南宝塔共享机01" --env=linux_baota --ip=1.2.3.4
   ```
2. 通过 `POST /api/v1/crawler-monitor/admin/sites` 登记该机承载的客户站点域名（含 `www.` 与裸域别名）及可选的 `niucloud site_id`。

## 三、三套端侧接入方式

### 1. Linux 宝塔 Nginx（推荐，实时聚合）

```bash
chmod +x install-linux-baota.sh
sudo ./install-linux-baota.sh \
  --server-code "srv-aliyun-hn-01" \
  --token "gfc_你的独立上报Token" \
  --endpoint "https://geo.yourdomain.com/api/v1/crawler-telemetry/ingest"
```

在需要纳入监控的每个客户站点 Nginx 配置 `server {}` 块中，紧挨原 `access_log` 下方追加 1 行并重载 Nginx：
```nginx
include /www/server/nginx/conf/snippets/ai_bot_include.conf;
```

### 2. Windows 宝塔 Nginx（PowerShell）

以管理员身份打开 PowerShell：
```powershell
powershell -ExecutionPolicy Bypass -File .\install-windows-baota.ps1 `
  -ServerCode "srv-win-bt-01" `
  -Token "gfc_你的独立上报Token" `
  -Endpoint "https://geo.yourdomain.com/api/v1/crawler-telemetry/ingest"
```

在需要监控的客户站点 Nginx `server {}` 块中追加 1 行并重载 Nginx：
```nginx
include D:/BtSoft/nginx/conf/snippets/ai_bot_include.conf;
```

### 3. 零常驻进程降级版（1C2G 低配机或强管控政企服务器）

不安装 Vector，仅配置 Nginx 爬虫分流与按天切割，再通过计划任务每天凌晨把昨日切割好的日志切片 Gzip 推送到 GEOFlow 同一接收网关：

* Linux Cron（每天 00:15 执行）：
  ```bash
  15 0 * * * /bin/bash /opt/geoflow-crawler/push-daily-fallback.sh \
    --server-code "srv-lowspec-01" \
    --token "gfc_你的独立上报Token" \
    --endpoint "https://geo.yourdomain.com/api/v1/crawler-telemetry/ingest" \
    --log-file "/www/wwwlogs/ai_bot_all.log.1" >> /var/log/geoflow-crawler-push.log 2>&1
  ```
* Windows 计划任务：调用 `push-daily-fallback.ps1`。

## 四、上线前必查项（CDN / 真实 IP）

若客户站点前方套了阿里云 CDN、EdgeOne 或 Cloudflare，请先确认 Nginx 已配置 `set_real_ip_from` 与 `real_ip_header X-Forwarded-For;`，避免上报的全是 CDN 回源节点 IP。

## 五、端到端冒烟验证

在任意终端模拟一次 `GPTBot` 访问已接入站点：
```bash
curl -s -o /dev/null -A "Mozilla/5.0 AppleWebKit/537.36 (compatible; GPTBot/1.2)" https://你的客户域名/robots.txt
```
15 秒后在 GEOFlow 查询 `GET /api/v1/crawler-monitor/admin/overview?period=1d` 或客户后台接口 `GET /api/v1/crawler-monitor/overview?period=1d`，即可看到该条抓取记录与站点归属统计。
