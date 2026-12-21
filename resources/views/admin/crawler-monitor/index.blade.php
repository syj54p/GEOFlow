@extends('admin.layouts.app')

@php
    $fleet = $overview['fleet'];
    $summary = $overview['summary'];
    $categories = $overview['categories'];
    $trend = $overview['daily_trend'];
    $bots = $overview['bots'];
    $topUrls = $overview['top_urls'];
    $hasTraffic = (int) $summary['total_requests'] > 0;

    $categoryLabels = [
        'training' => __('admin.crawler_monitor.cat_training'),
        'search_index' => __('admin.crawler_monitor.cat_search_index'),
        'live_rag_fetch' => __('admin.crawler_monitor.cat_live_rag'),
        'scraper_tool' => __('admin.crawler_monitor.cat_scraper_tool'),
        'mixed' => __('admin.crawler_monitor.cat_mixed'),
        'other_ai' => __('admin.crawler_monitor.cat_other_ai'),
    ];
    $categoryTones = [
        'training' => 'bg-violet-500',
        'search_index' => 'bg-amber-500',
        'live_rag_fetch' => 'bg-green-500',
        'scraper_tool' => 'bg-sky-500',
        'mixed' => 'bg-gray-400',
        'other_ai' => 'bg-gray-300',
    ];

    $humanBytes = function (int $bytes): string {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return ($index === 0 ? (string) (int) $value : number_format($value, 1)).' '.$units[$index];
    };
@endphp

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-crawler-monitor-overview>
        @include('admin.crawler-monitor._navigation')
        <header class="mb-6 flex flex-col gap-4 sm:mb-8 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-gray-900">{{ __('admin.crawler_monitor.page_title') }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ __('admin.crawler_monitor.page_subtitle') }}</p>
            </div>
            <p class="text-sm text-gray-500">
                {{ __('admin.crawler_monitor.range_label', ['from' => $range['date_from'], 'to' => $range['date_to'], 'days' => $range['days']]) }}
            </p>
        </header>

        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach([
                ['icon' => 'server', 'label' => __('admin.crawler_monitor.fleet_servers'), 'value' => $fleet['servers_online'].' / '.$fleet['servers_total'], 'hint' => __('admin.crawler_monitor.fleet_servers_hint', ['minutes' => $staleMinutes])],
                ['icon' => 'globe-lock', 'label' => __('admin.crawler_monitor.fleet_sites'), 'value' => (string) $fleet['monitored_sites_total'], 'hint' => __('admin.crawler_monitor.fleet_sites_hint')],
                ['icon' => 'scan-search', 'label' => __('admin.crawler_monitor.fleet_unmatched_hits'), 'value' => number_format((int) $fleet['unmatched_hits']), 'hint' => __('admin.crawler_monitor.fleet_unmatched_hosts', ['count' => number_format((int) $fleet['unmatched_hosts_count'])])],
                ['icon' => 'activity', 'label' => __('admin.crawler_monitor.kpi_total_requests'), 'value' => number_format((int) $summary['total_requests']), 'hint' => __('admin.crawler_monitor.kpi_unique_bots', ['count' => number_format((int) $summary['unique_bots'])])],
            ] as $stat)
                <div class="rounded-lg bg-white p-5 shadow ring-1 ring-gray-200">
                    <div class="flex items-start gap-4">
                        <div class="shrink-0"><i data-lucide="{{ $stat['icon'] }}" class="h-7 w-7 text-blue-600"></i></div>
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-500">{{ $stat['label'] }}</p>
                            <p class="text-2xl font-bold tabular-nums text-gray-900">{{ $stat['value'] }}</p>
                            <p class="mt-1 text-xs text-gray-500">{{ $stat['hint'] }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if((int) $fleet['unmatched_hits'] > 0)
            <a href="{{ route('admin.crawler-monitor.unmatched', array_filter(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo])) }}"
               class="mb-6 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 [@media(hover:hover)]:hover:border-amber-300"
               data-crawler-monitor-unmatched-banner>
                <i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600"></i>
                <span>
                    {{ __('admin.crawler_monitor.unmatched_banner', ['hits' => number_format((int) $fleet['unmatched_hits']), 'hosts' => number_format((int) $fleet['unmatched_hosts_count'])]) }}
                </span>
                <span class="ml-auto shrink-0 font-semibold">{{ __('admin.crawler_monitor.unmatched_open') }}</span>
            </a>
        @endif

        <div class="mb-6 rounded-lg bg-white px-6 py-4 shadow" data-crawler-monitor-filters>
            <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                <div>
                    <span class="mb-1 block text-xs font-medium text-gray-500">{{ __('admin.crawler_monitor.filter_period') }}</span>
                    <div class="inline-flex rounded-lg border border-gray-300 p-0.5">
                        @foreach(['1d', '7d', '30d'] as $option)
                            <a href="{{ route('admin.crawler-monitor.index', array_filter(['period' => $option, 'monitored_site_id' => $monitoredSiteId])) }}"
                               @if($range['period'] === $option) aria-current="true" @endif
                               class="inline-flex min-h-9 items-center rounded-md px-3 text-sm font-semibold {{ $range['period'] === $option ? 'bg-blue-600 text-white' : 'text-gray-700' }}">
                                {{ __('admin.crawler_monitor.period.'.$option) }}
                            </a>
                        @endforeach
                    </div>
                </div>
                <form method="GET" class="flex flex-wrap items-end gap-3">
                    <div class="w-40">
                        <label for="crawler-date-from" class="mb-1 block text-xs font-medium text-gray-500">{{ __('admin.crawler_monitor.filter_date_from') }}</label>
                        <input id="crawler-date-from" type="date" name="date_from" value="{{ $dateFrom }}" max="{{ now()->toDateString() }}"
                               class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div class="w-40">
                        <label for="crawler-date-to" class="mb-1 block text-xs font-medium text-gray-500">{{ __('admin.crawler_monitor.filter_date_to') }}</label>
                        <input id="crawler-date-to" type="date" name="date_to" value="{{ $dateTo }}" max="{{ now()->toDateString() }}"
                               class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div class="w-64">
                        <label for="crawler-site" class="mb-1 block text-xs font-medium text-gray-500">{{ __('admin.crawler_monitor.filter_site') }}</label>
                        <select id="crawler-site" name="monitored_site_id" class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <option value="">{{ count($sites) === 0 ? __('admin.crawler_monitor.sites_none') : __('admin.crawler_monitor.sites_all') }}</option>
                            @foreach($sites as $site)
                                <option value="{{ $site['id'] }}" @selected($monitoredSiteId === $site['id'])>
                                    {{ $site['customer_name'] }} · {{ $site['primary_domain'] }}@if($site['status'] !== 'active') · {{ __('admin.crawler_monitor.site_paused') }}@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="inline-flex min-h-10 items-center rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white">
                        <i data-lucide="filter" class="mr-1.5 h-4 w-4"></i>
                        {{ __('admin.crawler_monitor.filter_apply') }}
                    </button>
                    <a href="{{ route('admin.crawler-monitor.index') }}" class="inline-flex min-h-10 items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700">
                        {{ __('admin.button.clear') }}
                    </a>
                    <a href="{{ route('admin.crawler-monitor.export', array_filter(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'monitored_site_id' => $monitoredSiteId])) }}" data-crawler-monitor-export
                       class="inline-flex min-h-10 items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700">
                        <i data-lucide="download" class="mr-1.5 h-4 w-4"></i>
                        {{ __('admin.crawler_monitor.export_csv') }}
                    </a>
                </form>
            </div>
            @if($range['period'] === 'custom')
                <p class="mt-3 text-xs text-gray-500">{{ __('admin.crawler_monitor.range_custom_note', ['days' => $range['days']]) }}</p>
            @endif
        </div>

        @unless($hasTraffic)
            <div class="mb-6 rounded-lg border border-dashed border-gray-300 bg-white px-6 py-10 text-center" data-crawler-monitor-empty>
                <i data-lucide="radar" class="mx-auto h-8 w-8 text-gray-400"></i>
                <p class="mt-3 text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.empty_title') }}</p>
                <p class="mx-auto mt-1 max-w-2xl text-sm text-gray-500">{{ (int) $fleet['servers_total'] === 0 ? __('admin.crawler_monitor.empty_no_server') : __('admin.crawler_monitor.empty_no_event') }}</p>
            </div>
        @endunless

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <section class="rounded-lg bg-white p-5 shadow xl:col-span-2">
                <h2 class="text-lg font-medium text-gray-900">{{ __('admin.crawler_monitor.panel_trend') }}</h2>
                <div class="mt-4">
                    @include('admin.analytics._interactive-trend', [
                        'series' => $trend,
                        'chartLabel' => __('admin.crawler_monitor.trend_aria'),
                        'metrics' => [
                            ['key' => 'total', 'label' => __('admin.crawler_monitor.kpi_total_requests'), 'color' => '#334155'],
                            ['key' => 'live_rag_fetch', 'label' => __('admin.crawler_monitor.cat_live_rag'), 'color' => '#059669'],
                            ['key' => 'search_index', 'label' => __('admin.crawler_monitor.cat_search_index'), 'color' => '#d97706'],
                            ['key' => 'training', 'label' => __('admin.crawler_monitor.cat_training'), 'color' => '#7c3aed'],
                        ],
                    ])
                </div>
            </section>

            <section class="rounded-lg bg-white p-5 shadow" data-crawler-monitor-categories>
                <h2 class="text-lg font-medium text-gray-900">{{ __('admin.crawler_monitor.panel_categories') }}</h2>
                @if(count($categories) === 0)
                    <p class="mt-4 py-8 text-center text-sm text-gray-500">{{ __('admin.crawler_monitor.empty_categories') }}</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach($categories as $category)
                            @php $cat = (string) $category['category']; @endphp
                            <li>
                                <div class="flex items-baseline justify-between gap-2 text-sm">
                                    <span class="truncate text-gray-700">{{ $categoryLabels[$cat] ?? $cat }}</span>
                                    <span class="shrink-0 tabular-nums text-gray-500">{{ number_format((int) $category['request_count']) }} · {{ number_format((float) $category['share_percent'], 1) }}%</span>
                                </div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100">
                                    <div class="h-full rounded-full {{ $categoryTones[$cat] ?? 'bg-gray-400' }}" style="width: {{ min(100, max(0, (float) $category['share_percent'])) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <dl class="mt-5 grid grid-cols-2 gap-3 border-t border-gray-100 pt-4 text-sm">
                    @foreach([
                        ['dt' => __('admin.crawler_monitor.kpi_live_rag'), 'dd' => number_format((int) $summary['live_rag_requests'])],
                        ['dt' => __('admin.crawler_monitor.kpi_search_index'), 'dd' => number_format((int) $summary['search_index_requests'])],
                        ['dt' => __('admin.crawler_monitor.kpi_training'), 'dd' => number_format((int) $summary['training_requests'])],
                        ['dt' => __('admin.crawler_monitor.kpi_scraper_tool'), 'dd' => number_format((int) $summary['scraper_tool_requests'])],
                        ['dt' => __('admin.crawler_monitor.kpi_bytes'), 'dd' => $humanBytes((int) $summary['total_bytes'])],
                        ['dt' => __('admin.crawler_monitor.kpi_avg_rt'), 'dd' => number_format((int) $summary['avg_request_time_ms']).' ms'],
                        ['dt' => __('admin.crawler_monitor.kpi_error_rate'), 'dd' => number_format((float) $summary['error_rate_percent'], 2).'%'],
                        ['dt' => __('admin.crawler_monitor.kpi_robots'), 'dd' => number_format((int) $summary['robots_txt_hits'])],
                    ] as $item)
                        <div class="min-w-0">
                            <dt class="truncate text-xs text-gray-500">{{ $item['dt'] }}</dt>
                            <dd class="font-semibold tabular-nums text-gray-900">{{ $item['dd'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </div>

        <section class="mt-6 overflow-hidden rounded-lg bg-white shadow" data-crawler-monitor-bots>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-medium text-gray-900">
                    {{ __('admin.crawler_monitor.panel_bots') }}
                    <span class="text-sm text-gray-500">({{ count($bots) }})</span>
                </h2>
            </div>
            @if(count($bots) === 0)
                <p class="px-6 py-12 text-center text-sm text-gray-500">{{ __('admin.crawler_monitor.empty_bots') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_bot') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_category') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_requests') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_bytes') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_avg_rt') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_error_rate') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_robots') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @foreach($bots as $bot)
                                @php $botCategory = (string) $bot['bot_category']; @endphp
                                <tr>
                                    <td class="px-6 py-4 font-medium text-gray-900">{{ $bot['bot_name'] }}</td>
                                    <td class="px-6 py-4 text-gray-600">{{ $categoryLabels[$botCategory] ?? $botCategory }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-900">{{ number_format((int) $bot['request_count']) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ $humanBytes((int) $bot['bytes_sent_total']) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ number_format((int) $bot['avg_request_time_ms']) }} ms</td>
                                    <td class="px-6 py-4 text-right tabular-nums {{ (float) $bot['error_rate_percent'] > 5 ? 'text-red-600' : 'text-gray-600' }}">{{ number_format((float) $bot['error_rate_percent'], 2) }}%</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ number_format((int) $bot['robots_txt_hits']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="mt-6 overflow-hidden rounded-lg bg-white shadow" data-crawler-monitor-top-urls>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-medium text-gray-900">
                    {{ __('admin.crawler_monitor.panel_top_urls') }}
                    <span class="text-sm text-gray-500">({{ count($topUrls) }})</span>
                </h2>
            </div>
            @if(count($topUrls) === 0)
                <p class="px-6 py-12 text-center text-sm text-gray-500">{{ __('admin.crawler_monitor.empty_top_urls') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_path') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_domain') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_requests') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_live_rag') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_search_index') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_training') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_last_bot') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_last_seen') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @foreach($topUrls as $url)
                                <tr>
                                    <td class="px-6 py-4 font-mono text-xs text-gray-900">{{ $url['path'] }}</td>
                                    <td class="px-6 py-4 text-gray-600">{{ $url['primary_domain'] }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-900">{{ number_format((int) $url['request_count']) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ number_format((int) $url['live_rag_count']) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ number_format((int) $url['search_index_count']) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ number_format((int) $url['training_count']) }}</td>
                                    <td class="px-6 py-4 text-gray-600">{{ $url['last_bot_name'] !== '' ? $url['last_bot_name'] : __('admin.crawler_monitor.value_empty') }}</td>
                                    <td class="px-6 py-4 text-xs text-gray-500">{{ $url['last_seen_at'] ? \Illuminate\Support\Carbon::parse($url['last_seen_at'])->format('Y-m-d H:i') : __('admin.crawler_monitor.value_empty') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
