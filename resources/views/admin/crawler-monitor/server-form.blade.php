@extends('admin.layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-crawler-server-form>
    @include('admin.crawler-monitor._navigation')
    <h1 class="mb-2 text-2xl font-bold text-gray-900">{{ $pageTitle }}</h1>
    <p class="mb-6 text-sm text-gray-600">{{ __('admin.crawler_monitor.server_form_hint') }}</p>
    <form method="POST" action="{{ $server->exists ? route('admin.crawler-monitor.servers.update', ['serverId' => $server->id]) : route('admin.crawler-monitor.servers.store') }}" class="max-w-3xl space-y-5 rounded-lg bg-white p-6 shadow">
        @csrf
        @if($server->exists) @method('PATCH') @endif
        <div>
            <label for="server-code" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.server_code') }}</label>
            @if($server->exists)<p id="server-code" class="font-mono">{{ $server->server_code }}</p>
            @else<input id="server-code" name="server_code" value="{{ old('server_code') }}" required maxlength="64" pattern="[a-zA-Z0-9][a-zA-Z0-9._\-]*" autocorrect="off" autocapitalize="none" spellcheck="false" class="w-full rounded-lg border-gray-300">@endif
        </div>
        <div><label for="server-name" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.name') }}</label><input id="server-name" name="name" value="{{ old('name', $server->name) }}" required maxlength="120" class="w-full rounded-lg border-gray-300"></div>
        <div><label for="server-env" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.environment') }}</label><select id="server-env" name="environment" class="w-full rounded-lg border-gray-300">
            @foreach(\App\Models\CrawlerServer::ENVIRONMENTS as $environment)<option value="{{ $environment }}" @selected(old('environment', $server->environment) === $environment)>{{ __('admin.crawler_monitor.env_'.$environment) }}</option>@endforeach
        </select></div>
        <div><label for="server-status" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.status') }}</label><select id="server-status" name="status" class="w-full rounded-lg border-gray-300">
            @foreach(['active', 'disabled'] as $status)<option value="{{ $status }}" @selected(old('status', $server->status) === $status)>{{ __('admin.crawler_monitor.'.$status) }}</option>@endforeach
        </select></div>
        <div><label for="server-ip" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.ip_hint') }}</label><input id="server-ip" name="ip_hint" value="{{ old('ip_hint', $server->ip_hint) }}" maxlength="64" class="w-full rounded-lg border-gray-300"></div>
        <div><label for="server-notes" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.notes') }}</label><textarea id="server-notes" name="notes" rows="3" maxlength="2000" class="w-full rounded-lg border-gray-300">{{ old('notes', $server->notes) }}</textarea></div>
        <div class="flex gap-4"><button type="submit" class="min-h-10 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">{{ __('admin.crawler_monitor.save') }}</button><a href="{{ route('admin.crawler-monitor.servers.index') }}" class="inline-flex min-h-10 items-center text-sm text-gray-600">{{ __('admin.crawler_monitor.cancel') }}</a></div>
    </form>
</div>
@endsection
