<nav aria-label="{{ __('admin.crawler_monitor.page_title') }}" class="mb-6 flex flex-wrap gap-2">
    @foreach(['index' => 'back_overview', 'servers.index' => 'servers_title', 'sites.index' => 'sites_title', 'unmatched' => 'unmatched_title'] as $destination => $label)
        <a href="{{ route('admin.crawler-monitor.'.$destination) }}"
           @if(request()->routeIs('admin.crawler-monitor.'.$destination) || ($destination === 'servers.index' && request()->routeIs('admin.crawler-monitor.servers.*')) || ($destination === 'sites.index' && request()->routeIs('admin.crawler-monitor.sites.*'))) aria-current="page" @endif
           class="inline-flex min-h-10 items-center rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">{{ __('admin.crawler_monitor.'.$label) }}</a>
    @endforeach
</nav>
