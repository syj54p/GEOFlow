<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\CrawlerServer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 客户生产机采集端独立 Token 鉴权中间件。
 *
 * 与后台 Sanctum Token 完全隔离，仅授权向 crawler-telemetry/ingest 写入数据。
 */
class AuthenticateCrawlerServer
{
    public function handle(Request $request, Closure $next): Response
    {
        $authorization = $request->header('Authorization');
        if (! is_string($authorization) || $authorization === '') {
            throw new ApiException('crawler_unauthorized', '缺少采集端 Authorization 头', 401);
        }

        if (! preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            throw new ApiException('crawler_unauthorized', 'Authorization 格式无效', 401);
        }

        $plainToken = trim($matches[1]);
        if ($plainToken === '') {
            throw new ApiException('crawler_unauthorized', '采集端 Token 不能为空', 401);
        }

        $tokenHash = CrawlerServer::hashToken($plainToken);
        $server = CrawlerServer::query()
            ->where('ingest_token_hash', $tokenHash)
            ->first();

        if (! $server instanceof CrawlerServer || ! hash_equals((string) $server->ingest_token_hash, $tokenHash)) {
            throw new ApiException('crawler_unauthorized', '采集端 Token 无效', 401);
        }

        if (! $server->isActive()) {
            throw new ApiException('crawler_server_disabled', '该服务器采集节点已被停用', 403);
        }

        $headerServerCode = $request->header('X-Crawler-Server-Code');
        if (is_string($headerServerCode) && trim($headerServerCode) !== '') {
            if (! hash_equals($server->server_code, trim($headerServerCode))) {
                throw new ApiException('crawler_server_mismatch', 'X-Crawler-Server-Code 与 Token 归属服务器不一致', 403);
            }
        }

        $request->attributes->set('crawler_server', $server);

        return $next($request);
    }
}
