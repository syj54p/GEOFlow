@extends('admin.layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-crawler-servers>
    @include('admin.crawler-monitor._navigation')
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('admin.crawler_monitor.servers_title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('admin.crawler_monitor.servers_hint') }}</p>
        </div>
        @if(auth('admin')->user()->canManageProtectedWorkflows())
            <a href="{{ route('admin.crawler-monitor.servers.create') }}" class="inline-flex min-h-10 items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">{{ __('admin.crawler_monitor.server_create') }}</a>
        @endif
    </header>
    @if(session('message'))<p role="status" class="mb-4 rounded-lg bg-green-50 p-4 text-sm text-green-800">{{ session('message') }}</p>@endif
    <div class="overflow-x-auto rounded-lg bg-white shadow">
        <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
            <thead class="bg-gray-50 text-gray-600"><tr>
                @foreach(['name', 'environment', 'status', 'last_seen', 'total_ingested', 'token_prefix', 'actions'] as $column)
                    <th scope="col" class="whitespace-nowrap px-4 py-3 font-medium">{{ __('admin.crawler_monitor.'.$column) }}</th>
                @endforeach
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($servers as $server)
                    <tr data-crawler-server="{{ $server->id }}">
                        <td class="px-4 py-3"><p class="font-semibold text-gray-900">{{ $server->name }}</p><p class="font-mono text-xs text-gray-500">{{ $server->server_code }}</p></td>
                        <td class="px-4 py-3">{{ __('admin.crawler_monitor.env_'.$server->environment) }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ __('admin.crawler_monitor.'.$server->status) }} · {{ __('admin.crawler_monitor.'.($server->isOnline() ? 'online' : 'offline')) }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $server->last_seen_at?->format('Y-m-d H:i') ?? __('admin.crawler_monitor.never_seen') }}</td>
                        <td class="px-4 py-3">{{ number_format($server->total_events_ingested) }}</td>
                        <td class="px-4 py-3 font-mono">{{ $server->token_prefix }}***</td>
                        <td class="px-4 py-3">
                            @if(auth('admin')->user()->canManageProtectedWorkflows())
                                <div class="flex gap-3 whitespace-nowrap">
                                    <a class="text-blue-700 underline" href="{{ route('admin.crawler-monitor.servers.edit', ['serverId' => $server->id]) }}">{{ __('admin.crawler_monitor.edit') }}</a>
                                    <a class="text-blue-700 underline" href="{{ route('admin.crawler-monitor.servers.deployment', ['serverId' => $server->id]) }}">{{ __('admin.crawler_monitor.deployment_title') }}</a>
                                </div>
                            @else<span class="text-gray-500">{{ __('admin.crawler_monitor.read_only') }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-12 text-center text-gray-500" data-crawler-servers-empty>{{ __('admin.crawler_monitor.servers_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $servers->links() }}</div>
</div>
@endsection
