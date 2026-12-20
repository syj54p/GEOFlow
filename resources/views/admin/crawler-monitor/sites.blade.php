@extends('admin.layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-crawler-sites>
    @include('admin.crawler-monitor._navigation')
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div><h1 class="text-2xl font-bold text-gray-900">{{ __('admin.crawler_monitor.sites_title') }}</h1><p class="mt-1 text-sm text-gray-600">{{ __('admin.crawler_monitor.sites_hint') }}</p></div>
        @if(auth('admin')->user()->canManageProtectedWorkflows())<a href="{{ route('admin.crawler-monitor.sites.create') }}" class="inline-flex min-h-10 items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">{{ __('admin.crawler_monitor.site_create') }}</a>@endif
    </header>
    @if(session('message'))<p role="status" class="mb-4 rounded-lg bg-green-50 p-4 text-sm text-green-800">{{ session('message') }}</p>@endif
    <div class="overflow-x-auto rounded-lg bg-white shadow">
        <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
            <thead class="bg-gray-50 text-gray-600"><tr>@foreach(['customer_name', 'primary_domain', 'domain_aliases', 'status', 'strip_query', 'actions'] as $column)<th scope="col" class="whitespace-nowrap px-4 py-3 font-medium">{{ __('admin.crawler_monitor.'.$column) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($sites as $site)
                    <tr data-crawler-site="{{ $site->id }}">
                        <td class="px-4 py-3 font-semibold text-gray-900">{{ $site->customer_name }}</td>
                        <td class="px-4 py-3 font-mono">{{ $site->primary_domain }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ implode(', ', $site->domain_aliases ?? []) }}</td>
                        <td class="px-4 py-3">{{ __('admin.crawler_monitor.'.$site->status) }}</td>
                        <td class="px-4 py-3">{{ __('admin.crawler_monitor.'.($site->strip_query_params ? 'yes' : 'no')) }}</td>
                        <td class="px-4 py-3"><a href="{{ route('admin.crawler-monitor.index', ['monitored_site_id' => $site->id]) }}" class="whitespace-nowrap text-blue-700 underline">{{ __('admin.crawler_monitor.view_telemetry') }}</a>
                            @if(auth('admin')->user()->canManageProtectedWorkflows())<a href="{{ route('admin.crawler-monitor.sites.edit', ['monitoredSiteId' => $site->id]) }}" class="ml-3 text-blue-700 underline">{{ __('admin.crawler_monitor.edit') }}</a>@endif
                        </td>
                    </tr>
                @empty<tr><td colspan="6" class="px-4 py-12 text-center text-gray-500" data-crawler-sites-empty>{{ __('admin.crawler_monitor.sites_empty') }}</td></tr>@endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $sites->links() }}</div>
</div>
@endsection
