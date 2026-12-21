@extends('admin.layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-crawler-site-form>
    @include('admin.crawler-monitor._navigation')
    <h1 class="mb-2 text-2xl font-bold text-gray-900">{{ $pageTitle }}</h1>
    <p class="mb-6 text-sm text-gray-600">{{ __('admin.crawler_monitor.site_form_hint') }}</p>
    @if(! empty($prefilledDomain))
        <p role="status" class="mb-6 max-w-3xl rounded-lg bg-blue-50 p-4 text-sm text-blue-900" data-crawler-site-prefilled="{{ $prefilledDomain }}">{{ __('admin.crawler_monitor.site_prefilled', ['domain' => $prefilledDomain]) }}</p>
    @endif
    <form method="POST" aria-label="{{ $pageTitle }}" action="{{ $site->exists ? route('admin.crawler-monitor.sites.update', ['monitoredSiteId' => $site->id]) : route('admin.crawler-monitor.sites.store') }}" class="max-w-3xl space-y-5 rounded-lg bg-white p-6 shadow">
        @csrf
        @if($site->exists) @method('PATCH') @endif
        <div><label for="customer-name" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.customer_name') }}</label><input id="customer-name" name="customer_name" value="{{ old('customer_name', $site->customer_name) }}" required maxlength="120" class="w-full rounded-lg border-gray-300"></div>
        <div><label for="primary-domain" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.primary_domain') }}</label><input id="primary-domain" name="primary_domain" value="{{ old('primary_domain', $site->primary_domain) }}" autocorrect="off" autocapitalize="none" spellcheck="false" required maxlength="255" class="w-full rounded-lg border-gray-300" aria-describedby="domain-help"><p id="domain-help" class="mt-1 text-sm text-gray-500">{{ __('admin.crawler_monitor.domain_invalid') }}</p></div>
        <div><label for="domain-aliases" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.domain_aliases') }}</label><textarea id="domain-aliases" name="domain_aliases" rows="4" maxlength="10000" class="w-full rounded-lg border-gray-300" aria-describedby="aliases-help">{{ old('domain_aliases', implode("\n", $site->domain_aliases ?? [])) }}</textarea><p id="aliases-help" class="mt-1 text-sm text-gray-500">{{ __('admin.crawler_monitor.aliases_hint') }}</p></div>
        <div><label for="site-strip" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.strip_query') }}</label><select id="site-strip" name="strip_query_params" class="w-full rounded-lg border-gray-300"><option value="1" @selected((string) old('strip_query_params', (int) $site->strip_query_params) === '1')>{{ __('admin.crawler_monitor.yes') }}</option><option value="0" @selected((string) old('strip_query_params', (int) $site->strip_query_params) === '0')>{{ __('admin.crawler_monitor.no') }}</option></select></div>
        <div><label for="site-status" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.status') }}</label><select id="site-status" name="status" class="w-full rounded-lg border-gray-300">@foreach(['active', 'paused'] as $status)<option value="{{ $status }}" @selected(old('status', $site->status) === $status)>{{ __('admin.crawler_monitor.'.$status) }}</option>@endforeach</select></div>
        <div><label for="site-notes" class="mb-1 block text-sm font-medium text-gray-700">{{ __('admin.crawler_monitor.notes') }}</label><textarea id="site-notes" name="notes" rows="3" maxlength="2000" class="w-full rounded-lg border-gray-300">{{ old('notes', $site->notes) }}</textarea></div>
        <div class="flex gap-4"><button type="submit" class="min-h-10 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">{{ __('admin.crawler_monitor.save') }}</button><a href="{{ route('admin.crawler-monitor.sites.index') }}" class="inline-flex min-h-10 items-center text-sm text-gray-600">{{ __('admin.crawler_monitor.cancel') }}</a></div>
    </form>
    @if($site->exists)
        <form method="POST" aria-label="{{ __('admin.crawler_monitor.delete') }}" action="{{ route('admin.crawler-monitor.sites.destroy', ['monitoredSiteId' => $site->id]) }}" class="mt-6 max-w-3xl rounded-lg border border-red-200 bg-red-50 p-6">
            @csrf @method('DELETE')
            <label class="mb-3 flex items-start gap-2 text-sm text-red-900"><input type="checkbox" name="confirm_delete" value="1" required class="mt-1 rounded border-gray-300">{{ __('admin.crawler_monitor.delete_confirm') }}</label>
            <button type="submit" class="min-h-10 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white">{{ __('admin.crawler_monitor.delete') }}</button>
        </form>
    @endif
</div>
@endsection
