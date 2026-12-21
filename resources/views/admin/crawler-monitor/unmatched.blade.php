@extends('admin.layouts.app')

@php
    $serverNames = $serverNames ?? [];
    $registeredDomains = $registeredDomains ?? [];
    $canRegister = auth('admin')->user()->canManageProtectedWorkflows();
@endphp

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-crawler-monitor-unmatched>
        @include('admin.crawler-monitor._navigation')
        <header class="mb-6 flex flex-col gap-4 sm:mb-8 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-gray-900">{{ __('admin.crawler_monitor.unmatched_title') }}</h1>
                <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('admin.crawler_monitor.unmatched_subtitle') }}</p>
            </div>
            <div class="flex shrink-0 items-center gap-3">
                <p class="text-sm text-gray-500">{{ __('admin.crawler_monitor.range_label', ['from' => $range['date_from'], 'to' => $range['date_to'], 'days' => $range['days']]) }}</p>
                <a href="{{ route('admin.crawler-monitor.index', array_filter(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo])) }}"
                   class="inline-flex min-h-10 items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700">
                    <i data-lucide="arrow-left" class="mr-1.5 h-4 w-4"></i>
                    {{ __('admin.crawler_monitor.back_overview') }}
                </a>
            </div>
        </header>

        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
            @foreach([
                ['icon' => 'triangle-alert', 'label' => __('admin.crawler_monitor.unmatched_stat_hits'), 'value' => number_format((int) $summary['hits'])],
                ['icon' => 'globe', 'label' => __('admin.crawler_monitor.unmatched_stat_hosts'), 'value' => number_format((int) $summary['hosts'])],
                ['icon' => 'list-filter', 'label' => __('admin.crawler_monitor.unmatched_stat_listed'), 'value' => (string) count($hosts).' / '.number_format((int) $summary['hosts']), 'hint' => __('admin.crawler_monitor.unmatched_stat_limit', ['limit' => $limit])],
            ] as $stat)
                <div class="rounded-lg bg-white p-5 shadow ring-1 ring-gray-200">
                    <div class="flex items-start gap-4">
                        <div class="shrink-0"><i data-lucide="{{ $stat['icon'] }}" class="h-7 w-7 text-amber-600"></i></div>
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-500">{{ $stat['label'] }}</p>
                            <p class="text-2xl font-bold tabular-nums text-gray-900">{{ $stat['value'] }}</p>
                            @isset($stat['hint'])
                                <p class="mt-1 text-xs text-gray-500">{{ $stat['hint'] }}</p>
                            @endisset
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <section class="overflow-hidden rounded-lg bg-white shadow">
            <div class="flex flex-col gap-3 border-b border-gray-200 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-lg font-medium text-gray-900">{{ __('admin.crawler_monitor.unmatched_panel') }}</h2>
                <form method="GET" class="flex items-end gap-2">
                    @foreach(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo] as $name => $value)
                        @if($value !== '')
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <label for="unmatched-limit" class="mb-1 block text-xs font-medium text-gray-500">{{ __('admin.crawler_monitor.unmatched_limit') }}</label>
                    <select id="unmatched-limit" name="limit" class="block min-h-10 w-28 rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        @foreach([20, 50, 100, 200] as $option)
                            <option value="{{ $option }}" @selected($limit === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="inline-flex min-h-10 items-center rounded-md bg-blue-600 px-3 py-2 text-sm font-medium text-white">{{ __('admin.crawler_monitor.filter_apply') }}</button>
                </form>
            </div>

            @if(count($hosts) === 0)
                <div class="px-6 py-12 text-center" data-crawler-monitor-unmatched-empty>
                    <i data-lucide="shield-check" class="mx-auto h-8 w-8 text-gray-400"></i>
                    <p class="mt-3 text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.unmatched_empty_title') }}</p>
                    <p class="mx-auto mt-1 max-w-2xl text-sm text-gray-500">{{ __('admin.crawler_monitor.unmatched_empty_hint') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_host') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_requests') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_unique_ips') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.crawler_monitor.col_bytes') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_last_bot') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_source_server') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.col_last_seen') }}</th>
                                <th class="px-6 py-3">{{ __('admin.crawler_monitor.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @foreach($hosts as $row)
                                <tr data-unmatched-host="{{ $row['host'] }}">
                                    <td class="px-6 py-4">
                                        <span class="font-mono text-xs text-gray-900">{{ $row['host'] }}</span>
                                        @if((bool) $row['is_ip'])
                                            <span class="ml-2 inline-flex items-center rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-600">{{ __('admin.crawler_monitor.host_ip') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-900">{{ number_format((int) $row['request_count']) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ number_format((int) $row['unique_ips']) }}</td>
                                    <td class="px-6 py-4 text-right tabular-nums text-gray-600">{{ number_format((int) $row['bytes_sent_total']) }}</td>
                                    <td class="px-6 py-4 text-gray-600">{{ $row['sample_bot_name'] !== '' ? $row['sample_bot_name'] : __('admin.crawler_monitor.value_empty') }}</td>
                                    <td class="px-6 py-4 text-gray-600">
                                        {{ $row['last_server_id'] && isset($serverNames[$row['last_server_id']]) ? $serverNames[$row['last_server_id']] : __('admin.crawler_monitor.value_unknown') }}
                                    </td>
                                    <td class="px-6 py-4 text-xs text-gray-500">{{ $row['last_seen_at'] ? \Illuminate\Support\Carbon::parse($row['last_seen_at'])->format('Y-m-d H:i') : __('admin.crawler_monitor.value_empty') }}</td>
                                    @php
                                        $registrable = \App\Services\GeoFlow\CrawlerMonitor\DomainNormalizer::normalizeSiteDomain($row['host']);
                                        $owner = $registeredDomains[$row['host']] ?? null;
                                    @endphp
                                    <td class="px-6 py-4 text-sm">
                                        @if($owner !== null)
                                            <span class="text-gray-600" data-unmatched-registered="{{ $owner['id'] }}">{{ __($owner['status'] === 'active' ? 'admin.crawler_monitor.unmatched_registered' : 'admin.crawler_monitor.unmatched_registered_paused', ['name' => $owner['customer_name']]) }}</span>
                                            @if($canRegister)
                                                <a href="{{ route('admin.crawler-monitor.sites.edit', ['monitoredSiteId' => $owner['id']]) }}" class="ml-2 text-blue-700 underline">{{ __('admin.crawler_monitor.edit') }}</a>
                                            @endif
                                        @elseif($registrable === null)
                                            <span class="text-gray-500">{{ __('admin.crawler_monitor.unmatched_not_registrable') }}</span>
                                        @elseif($canRegister)
                                            <a href="{{ route('admin.crawler-monitor.sites.create', ['primary_domain' => $registrable]) }}" data-unmatched-register="{{ $registrable }}"
                                               class="inline-flex min-h-9 items-center whitespace-nowrap rounded-md bg-blue-600 px-3 py-1.5 text-sm font-medium text-white">
                                                <i data-lucide="plus" class="mr-1 h-4 w-4"></i>{{ __('admin.crawler_monitor.unmatched_register') }}
                                            </a>
                                        @else
                                            <span class="text-gray-500">{{ __('admin.crawler_monitor.unmatched_register_super_only') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
