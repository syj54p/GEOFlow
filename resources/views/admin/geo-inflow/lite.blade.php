@extends('admin.layouts.app')

@section('content')
    <div class="px-4 sm:px-0" data-geo-inflow-lite>
        @include('admin.analytics._page-header', [
            'title' => 'GEOInflow Lite 流量与 AI 爬虫控制台',
            'subtitle' => '独立轻量统计引擎整合：支持同域反代嵌入、自动前台埋点、只读 API 接入闭环优化。',
        ])

        @if (session('status'))
            <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 顶部运行状态与 7 天概览 --}}
        @if ($liteOverview)
            <section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <article class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">近 7 天真人 PV</p>
                    <p class="mt-2 text-right font-mono text-3xl font-semibold tabular-nums text-gray-950">{{ number_format($liteOverview['pv']) }}</p>
                </article>
                <article class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">近 7 天真人 UV</p>
                    <p class="mt-2 text-right font-mono text-3xl font-semibold tabular-nums text-blue-600">{{ number_format($liteOverview['uv']) }}</p>
                </article>
                <article class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">近 7 天 AI 爬虫抓取</p>
                    <p class="mt-2 text-right font-mono text-3xl font-semibold tabular-nums text-indigo-600">{{ number_format($liteOverview['ai_crawls']) }}</p>
                </article>
                <article class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">近 7 天 AI 引荐访问</p>
                    <p class="mt-2 text-right font-mono text-3xl font-semibold tabular-nums text-emerald-600">{{ number_format($liteOverview['ai_referrals']) }}</p>
                </article>
            </section>
        @endif

        {{-- 嵌入控制台（iframe） --}}
        @if ($liteConfig['enabled'] && $iframeUrl !== '')
            <section class="mb-6 overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                    <div class="flex items-center gap-2 text-sm">
                        @if ($liteHealth && $liteHealth['ok'])
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                服务在线（{{ $liteHealth['latency_ms'] }} ms）
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                {{ $liteHealth['error'] ?? '暂未检测到本机服务' }}
                            </span>
                        @endif
                        <span class="text-gray-500">嵌入地址：<code class="rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-700">{{ $iframeUrl }}</code></span>
                    </div>
                    <a href="{{ $iframeUrl }}" target="_blank" rel="noopener noreferrer"
                       class="inline-flex min-h-8 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50">
                        <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
                        新窗口打开
                    </a>
                </div>
                <div class="bg-gray-50">
                    <iframe
                        src="{{ $iframeUrl }}"
                        title="GEOInflow Lite Console"
                        class="h-[760px] w-full border-0 bg-white"
                        loading="lazy"
                    ></iframe>
                </div>
            </section>
        @endif

        {{-- 连接配置与采集接入 --}}
        <section class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <form method="POST" action="{{ route('admin.geo-inflow.lite.settings') }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm space-y-4">
                @csrf
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-950">整合配置</h2>
                        <p class="mt-0.5 text-xs text-gray-500">保存后即时生效，覆盖 .env 默认值</p>
                    </div>
                    <button type="button" id="geoinflow-lite-test-btn"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50">
                        <i data-lucide="activity" class="h-3.5 w-3.5"></i>
                        测试连接
                    </button>
                </div>

                <div id="geoinflow-lite-test-result" class="hidden rounded-md px-3 py-2 text-xs"></div>

                <label class="flex items-center gap-2 text-sm font-medium text-gray-800">
                    <input type="checkbox" name="enabled" value="1" @checked($liteConfig['enabled'])
                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    启用 GEOInflow Lite 整合
                </label>

                <div>
                    <label class="block text-sm font-medium text-gray-700">对外访问地址（子路径或独立域名）</label>
                    <input type="text" name="base_url" value="{{ old('base_url', $liteConfig['base_url']) }}"
                           placeholder="/stats 或 https://stats.example.com"
                           class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <p class="mt-1 text-xs text-gray-500">用于前台注入 <code>t.js</code> 与后台 iframe 嵌入，推荐同域反代 <code>/stats</code>。</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">服务端内网地址（API 拉取用）</label>
                    <input type="text" name="internal_url" value="{{ old('internal_url', $liteConfig['internal_url']) }}"
                           placeholder="http://127.0.0.1:8931"
                           class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <p class="mt-1 text-xs text-gray-500">Laravel 后端拉取健康状态与单页 AI 抓取/引荐数据时直连该地址。</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Lite 站点 ID（pid）</label>
                    <input type="text" name="site_id" value="{{ old('site_id', $liteConfig['site_id']) }}"
                           placeholder="例如：ab12cd34ef"
                           class="mt-1 block w-full rounded-md border-gray-300 text-sm font-mono focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">
                        只读报表令牌（Bearer Token）
                        @if ($liteConfig['has_report_token'])
                            <span class="ml-1 inline-flex items-center rounded bg-emerald-50 px-1.5 py-0.5 text-xs font-normal text-emerald-700">已配置</span>
                        @endif
                    </label>
                    <input type="password" name="report_token" value="" autocomplete="new-password"
                           placeholder="{{ $liteConfig['has_report_token'] ? '留空保持当前令牌不变' : '在 GEOInflow Lite 后台「账号」页生成只读令牌' }}"
                           class="mt-1 block w-full rounded-md border-gray-300 text-sm font-mono focus:border-indigo-500 focus:ring-indigo-500">
                    @if ($liteConfig['has_report_token'])
                        <label class="mt-2 inline-flex items-center gap-1.5 text-xs text-gray-500">
                            <input type="checkbox" name="clear_report_token" value="1" class="rounded border-gray-300 text-red-600">
                            清空已保存的令牌
                        </label>
                    @endif
                </div>

                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="inject_tracker" value="1" @checked($liteConfig['inject_tracker'])
                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    自动在前台所有主题 <code>&lt;head&gt;</code> 中注入 <code>t.js</code> 统计脚本
                </label>

                <div class="pt-2">
                    <button type="submit"
                            class="inline-flex min-h-10 items-center rounded-md bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700">
                        保存配置
                    </button>
                </div>
            </form>

            {{-- 宝塔部署与采集接入参考 --}}
            <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm space-y-4">
                <h2 class="text-lg font-semibold text-gray-950">宝塔部署与接入指引</h2>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">1. 启动命令（允许同源 iframe 嵌入）</p>
                    <pre class="mt-1 overflow-x-auto rounded-md bg-slate-900 p-3 text-xs text-slate-100"><code>GI_FRAME_ANCESTORS=self node geoinflow.mjs start --host 127.0.0.1 --port 8931</code></pre>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">2. 宝塔 Nginx 同域子路径反代（加入当前站点配置）</p>
                    <pre class="mt-1 overflow-x-auto rounded-md bg-slate-900 p-3 text-xs text-slate-100"><code>location = /stats { return 301 /stats/; }
location /stats/ {
    proxy_pass http://127.0.0.1:8931/;
    proxy_set_header Host $http_host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-Prefix /stats;
    proxy_http_version 1.1;
    proxy_request_buffering off;
    client_max_body_size 2g;
    proxy_read_timeout 600s;
}</code></pre>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">3. 当前生效的前台统计脚本</p>
                    @if ($trackerSnippet !== '')
                        <pre class="mt-1 overflow-x-auto rounded-md bg-slate-900 p-3 text-xs text-emerald-300"><code>{{ $trackerSnippet }}</code></pre>
                    @else
                        <p class="mt-1 text-xs text-gray-500">启用整合、勾选自动注入并填写站点 ID 后将自动生效。</p>
                    @endif
                </div>
            </div>
        </section>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const btn = document.getElementById('geoinflow-lite-test-btn');
                const box = document.getElementById('geoinflow-lite-test-result');
                if (!btn || !box) return;

                btn.addEventListener('click', async function () {
                    btn.disabled = true;
                    box.className = 'rounded-md bg-gray-100 px-3 py-2 text-xs text-gray-600';
                    box.textContent = '正在检测 GEOInflow Lite 服务连接与只读令牌...';
                    box.classList.remove('hidden');

                    try {
                        const res = await fetch(@json(route('admin.geo-inflow.lite.test')), {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                'Accept': 'application/json',
                            },
                        });
                        const payload = await res.json();
                        const d = payload.data || {};
                        if (d.ok) {
                            const extra = d.token_valid ? `，只读令牌有效（检测到 ${(d.sites || []).length} 个站点）` : '（未配置只读令牌，仅验证健康检查）';
                            box.className = 'rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800';
                            box.textContent = `连接成功（${d.health?.latency_ms ?? 0} ms）${extra}`;
                        } else {
                            box.className = 'rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700';
                            box.textContent = d.error || '连接失败，请确认 GEOInflow Lite 已启动且地址/令牌正确';
                        }
                    } catch (e) {
                        box.className = 'rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700';
                        box.textContent = '请求失败：' + (e?.message || '网络异常');
                    } finally {
                        btn.disabled = false;
                    }
                });
            });
        </script>
    @endpush
@endsection
