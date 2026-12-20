@extends('admin.layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-crawler-deployment>
    @include('admin.crawler-monitor._navigation')
    <h1 class="text-2xl font-bold text-gray-900">{{ __('admin.crawler_monitor.deployment_title') }}</h1>
    <p class="mt-1 mb-6 text-sm text-gray-600">{{ $server->name }} · {{ $server->server_code }} · {{ $bundle['ingest_endpoint'] }}</p>
    <p class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{{ __('admin.crawler_monitor.'.($plainToken !== null ? 'token_once' : 'token_unavailable')) }}</p>
    <form method="POST" aria-label="{{ __('admin.crawler_monitor.rotate') }}" action="{{ route('admin.crawler-monitor.servers.rotate', ['serverId' => $server->id]) }}" class="mb-6">
        @csrf
        <label class="mb-3 flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" name="confirm_rotation" value="1" required class="mt-1 rounded border-gray-300">{{ __('admin.crawler_monitor.rotate_confirm') }}</label>
        <button type="submit" class="min-h-10 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white">{{ __('admin.crawler_monitor.rotate') }}</button>
    </form>
    @foreach(['token' => 'token', 'nginx_include_snippet' => 'nginx_linux', 'windows_nginx_include_snippet' => 'nginx_windows', 'linux_baota_command' => 'command_linux', 'windows_baota_command' => 'command_windows', 'vector_linux_toml' => 'vector_linux', 'vector_windows_toml' => 'vector_windows', 'cron_fallback_command' => 'command_cron'] as $key => $label)
        @if($key !== 'token' || $plainToken !== null)
            <section class="mb-5 rounded-lg bg-white p-5 shadow">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-gray-900">{{ __('admin.crawler_monitor.'.$label) }}</h2>
                    <div class="flex items-center gap-3">
                        <button type="button" command="--copy" commandfor="crawler-copy-{{ $key }}" class="min-h-10 rounded-lg border border-gray-300 px-3 text-sm" aria-label="{{ __('admin.crawler_monitor.copy') }} {{ __('admin.crawler_monitor.'.$label) }}">{{ __('admin.crawler_monitor.copy') }}</button>
                        <span role="status" class="text-sm text-gray-600" data-copy-status></span>
                    </div>
                </div>
                <pre tabindex="0" class="overflow-x-auto rounded-lg bg-gray-50 p-4 text-xs leading-6"><code id="crawler-copy-{{ $key }}">{{ $key === 'token' ? $plainToken : $bundle[$key] }}</code></pre>
            </section>
        @endif
    @endforeach
    <div data-crawler-copy-messages data-success="{{ __('admin.crawler_monitor.copied') }}" data-failure="{{ __('admin.crawler_monitor.copy_failed') }}"></div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/crawler-monitor.js') }}" defer></script>
@endpush
