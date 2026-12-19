<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CrawlerServer;
use Illuminate\Console\Command;

/**
 * 运维命令行工具：快速注册客户生产机采集节点并签发一次性 ingest_token。
 */
class ProvisionCrawlerServerCommand extends Command
{
    protected $signature = 'geoflow:crawler-server-create
        {server_code : 全局唯一服务器标识，如 srv-aliyun-hn-01}
        {name : 服务器展示名称}
        {--env=linux_baota : 运行环境（linux_baota|windows_baota|cron_fallback|custom）}
        {--ip= : 可选公网或内网 IP 备注}';

    protected $description = 'Register a client production server and issue a one-time crawler ingest token';

    public function handle(): int
    {
        $serverCode = strtolower(trim((string) $this->argument('server_code')));
        $name = trim((string) $this->argument('name'));
        $environment = trim((string) $this->option('env'));
        $ipHint = $this->option('ip') !== null ? trim((string) $this->option('ip')) : null;

        if ($serverCode === '' || preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $serverCode) !== 1) {
            $this->error('server_code 格式无效，仅允许字母、数字、点、下划线与连字符。');

            return self::FAILURE;
        }

        if (! in_array($environment, CrawlerServer::ENVIRONMENTS, true)) {
            $this->error('不支持的 --env 值，允许：'.implode(', ', CrawlerServer::ENVIRONMENTS));

            return self::FAILURE;
        }

        if (CrawlerServer::query()->where('server_code', $serverCode)->exists()) {
            $this->error(sprintf('server_code "%s" 已存在。', $serverCode));

            return self::FAILURE;
        }

        $issued = CrawlerServer::generateIngestToken();

        $server = CrawlerServer::query()->create([
            'server_code' => $serverCode,
            'name' => $name,
            'environment' => $environment,
            'ip_hint' => $ipHint !== '' ? $ipHint : null,
            'ingest_token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
            'status' => CrawlerServer::STATUS_ACTIVE,
        ]);

        $this->info(sprintf('Crawler server created (ID=%d, code=%s).', $server->id, $server->server_code));
        $this->line('Ingest Token (仅展示一次，请立即保存): '.$issued['plain_token']);

        return self::SUCCESS;
    }
}
