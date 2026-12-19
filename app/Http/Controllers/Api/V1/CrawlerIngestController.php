<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Jobs\IngestCrawlerTelemetryBatchJob;
use App\Models\CrawlerServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 外部客户生产机 AI 爬虫日志批量接收网关。
 *
 * 兼容：
 * - Vector HTTP sink（Content-Encoding: gzip + JSON Array）
 * - 常规 JSON 对象包装（{"events": [...]}）
 * - Cron 降级脚本（NDJSON / application/x-ndjson，每行一条 JSON）
 */
class CrawlerIngestController extends BaseApiController
{
    public function ingest(Request $request): JsonResponse
    {
        $server = $request->attributes->get('crawler_server');
        if (! $server instanceof CrawlerServer) {
            throw new ApiException('crawler_unauthorized', '缺少采集端服务器上下文', 401);
        }

        $maxRawBytes = max(65536, (int) config('geoflow.crawler_monitor.ingest_max_payload_bytes', 2 * 1024 * 1024));
        $maxDecodedBytes = $maxRawBytes * 4;
        $maxBatchEvents = max(1, (int) config('geoflow.crawler_monitor.ingest_max_batch_events', 1000));

        $rawBody = (string) $request->getContent();
        if ($rawBody === '') {
            throw new ApiException('validation_failed', '上报请求体不能为空', 422);
        }

        if (strlen($rawBody) > $maxRawBytes) {
            throw new ApiException('payload_too_large', '上报请求体超过大小限制', 413, [
                'max_bytes' => $maxRawBytes,
            ]);
        }

        $decodedBody = $this->decodeBodyIfGzipped($request, $rawBody, $maxDecodedBytes);
        $events = $this->parseEventsPayload($decodedBody);

        if ($events === []) {
            throw new ApiException('validation_failed', '上报批次不包含有效事件数组', 422);
        }

        if (count($events) > $maxBatchEvents) {
            throw new ApiException('batch_too_large', '单批事件数量超过允许上限', 422, [
                'max_batch_events' => $maxBatchEvents,
                'received' => count($events),
            ]);
        }

        $accepted = [];
        $rejected = 0;

        foreach ($events as $item) {
            if (! is_array($item) || empty($item['host'])) {
                $rejected++;

                continue;
            }

            $accepted[] = [
                'time' => $item['time'] ?? $item['event_at'] ?? null,
                'host' => (string) $item['host'],
                'server_name' => isset($item['server_name']) ? (string) $item['server_name'] : null,
                'ip' => isset($item['ip']) ? (string) $item['ip'] : '',
                'bot' => isset($item['bot']) ? (string) $item['bot'] : (isset($item['bot_name']) ? (string) $item['bot_name'] : null),
                'category' => isset($item['category']) ? (string) $item['category'] : (isset($item['bot_category']) ? (string) $item['bot_category'] : null),
                'method' => isset($item['method']) ? (string) $item['method'] : 'GET',
                'uri' => isset($item['uri']) ? (string) $item['uri'] : (isset($item['path']) ? (string) $item['path'] : '/'),
                'status' => $item['status'] ?? $item['status_code'] ?? 200,
                'bytes' => $item['bytes'] ?? $item['bytes_sent'] ?? 0,
                'rt' => $item['rt'] ?? null,
                'request_time_ms' => $item['request_time_ms'] ?? null,
                'ua' => isset($item['ua']) ? (string) $item['ua'] : (isset($item['user_agent']) ? (string) $item['user_agent'] : ''),
            ];
        }

        if ($accepted === []) {
            throw new ApiException('validation_failed', '批次中所有事件均缺少必要字段（如 host）', 422);
        }

        IngestCrawlerTelemetryBatchJob::dispatch($server->id, $accepted);

        return $this->success($request, [
            'server_code' => $server->server_code,
            'accepted_count' => count($accepted),
            'rejected_count' => $rejected,
            'queued' => true,
        ], 202);
    }

    private function decodeBodyIfGzipped(Request $request, string $rawBody, int $maxDecodedBytes): string
    {
        $encoding = strtolower(trim((string) $request->header('Content-Encoding', '')));
        $isGzipHeader = str_contains($encoding, 'gzip');
        $isGzipMagic = strlen($rawBody) >= 2 && ord($rawBody[0]) === 0x1F && ord($rawBody[1]) === 0x8B;

        if (! $isGzipHeader && ! $isGzipMagic) {
            return $rawBody;
        }

        $context = inflate_init(ZLIB_ENCODING_GZIP);
        if ($context === false) {
            throw new ApiException('invalid_gzip', '无法初始化 Gzip 解压器', 400);
        }

        $decoded = '';
        $chunkSize = 65536;
        $length = strlen($rawBody);

        for ($offset = 0; $offset < $length; $offset += $chunkSize) {
            $chunk = substr($rawBody, $offset, $chunkSize);
            $part = @inflate_add($context, $chunk, ($offset + $chunkSize >= $length) ? ZLIB_FINISH : ZLIB_NO_FLUSH);
            if ($part === false) {
                throw new ApiException('invalid_gzip', 'Gzip 请求体解压失败', 400);
            }
            $decoded .= $part;
            if (strlen($decoded) > $maxDecodedBytes) {
                throw new ApiException('payload_too_large', '解压后的请求体超过允许上限', 413, [
                    'max_decoded_bytes' => $maxDecodedBytes,
                ]);
            }
        }

        return $decoded;
    }

    /**
     * @return list<mixed>
     */
    private function parseEventsPayload(string $body): array
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            if (array_key_exists('events', $decoded) && is_array($decoded['events'])) {
                return array_values($decoded['events']);
            }
            if (array_is_list($decoded)) {
                return $decoded;
            }

            // 单条事件对象
            return [$decoded];
        }

        // 回退解析 NDJSON（每行一条 JSON）
        $lines = preg_split('/\r\n|\r|\n/', $trimmed) ?: [];
        $events = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $row = json_decode($line, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($row)) {
                throw new ApiException('invalid_json', '上报内容不是合法的 JSON 或 NDJSON 格式', 400);
            }
            $events[] = $row;
        }

        return $events;
    }
}
