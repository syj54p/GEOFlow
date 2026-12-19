@extends('admin.layouts.app')

@php
    $statusTones = [
        'published' => 'bg-green-50 text-green-700 ring-green-600/20',
        'draft' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'archived' => 'bg-gray-100 text-gray-600 ring-gray-500/20',
    ];
@endphp

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-local-entities-index>
        <header class="mb-6 flex flex-col gap-4 sm:mb-8 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-gray-900">{{ __('admin.local_entities.page_title') }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ __('admin.local_entities.page_subtitle') }}</p>
            </div>
            <a href="{{ route('admin.local-entities.create') }}"
               class="inline-flex min-h-10 w-fit items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm [@media(hover:hover)]:hover:bg-blue-700">
                <i data-lucide="plus" class="mr-2 h-4 w-4"></i>{{ __('admin.local_entities.create') }}
            </a>
        </header>

        @if(session('message'))
            <p role="status" class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('message') }}</p>
        @endif

        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
            @foreach([
                ['icon' => 'store', 'label' => __('admin.local_entities.stat_total'), 'value' => $counts['total'], 'tone' => 'text-blue-600'],
                ['icon' => 'badge-check', 'label' => __('admin.local_entities.stat_published'), 'value' => $counts['published'], 'tone' => 'text-green-600'],
                ['icon' => 'file-pen', 'label' => __('admin.local_entities.stat_unpublished'), 'value' => $counts['unpublished'], 'tone' => 'text-amber-600'],
            ] as $stat)
                <div class="rounded-lg bg-white p-5 shadow ring-1 ring-gray-200">
                    <div class="flex items-center">
                        <div class="shrink-0"><i data-lucide="{{ $stat['icon'] }}" class="h-8 w-8 {{ $stat['tone'] }}"></i></div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-500">{{ $stat['label'] }}</p>
                            <p class="text-2xl font-bold text-gray-900">{{ (int) $stat['value'] }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mb-6 rounded-lg bg-white px-6 py-4 shadow">
            <form method="GET" class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <input type="text" name="search" value="{{ $search }}" placeholder="{{ __('admin.local_entities.search_placeholder') }}"
                       class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:max-w-xs">
                <select name="kind" class="block w-full rounded-md border-gray-300 text-sm shadow-sm sm:max-w-40">
                    <option value="">{{ __('admin.local_entities.all_kinds') }}</option>
                    @foreach($kinds as $value => $label)
                        <option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="status" class="block w-full rounded-md border-gray-300 text-sm shadow-sm sm:max-w-40">
                    <option value="">{{ __('admin.local_entities.all_statuses') }}</option>
                    @foreach(['published','draft','archived'] as $value)
                        <option value="{{ $value }}" @selected($status === $value)>{{ __('admin.local_entities.status.'.$value) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white">
                    <i data-lucide="search" class="mr-2 h-4 w-4"></i>{{ __('admin.button.search') }}
                </button>
                <a href="{{ route('admin.local-entities.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700">
                    {{ __('admin.button.clear') }}
                </a>
            </form>
        </div>

        <div class="overflow-hidden rounded-lg bg-white shadow">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-medium text-gray-900">
                    {{ __('admin.local_entities.list_title') }}
                    <span class="text-sm text-gray-500">({{ (int) $pagination->total() }})</span>
                </h2>
            </div>

            @if(count($rows) === 0)
                <p class="px-6 py-12 text-center text-sm text-gray-500">{{ __('admin.local_entities.empty') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-6 py-3">{{ __('admin.local_entities.col_entity') }}</th>
                                <th class="px-6 py-3">{{ __('admin.local_entities.col_quality') }}</th>
                                <th class="px-6 py-3">{{ __('admin.local_entities.col_audit') }}</th>
                                <th class="px-6 py-3">{{ __('admin.local_entities.col_updated') }}</th>
                                <th class="px-6 py-3 text-right">{{ __('admin.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @foreach($rows as $row)
                                @php
                                    $entity = $row['entity'];
                                @endphp
                                <tr>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('admin.local-entities.show', ['entityId' => $entity->id]) }}"
                                               class="font-semibold text-gray-900 hover:text-blue-700">{{ $entity->name }}</a>
                                            @if($entity->is_primary)
                                                <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-xs text-indigo-700">{{ __('admin.local_entities.primary') }}</span>
                                            @endif
                                            <span class="rounded px-1.5 py-0.5 text-xs ring-1 ring-inset {{ $statusTones[$entity->status] ?? 'bg-gray-100 text-gray-600 ring-gray-500/20' }}">
                                                {{ __('admin.local_entities.status.'.$entity->status) }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-gray-500">
                                            {{ $kinds[$entity->kind] ?? $entity->kind }} · {{ $entity->site_id === 0 ? __('admin.local_entities.site_primary') : __('admin.local_entities.site_hosted') }}
                                        </p>
                                        <p class="text-xs text-gray-400">/{{ $entity->slug }}</p>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-20 overflow-hidden rounded-full bg-gray-100">
                                                <div class="h-full rounded-full {{ $row['completeness']['score'] >= 80 ? 'bg-green-500' : ($row['completeness']['score'] >= 50 ? 'bg-amber-500' : 'bg-red-500') }}"
                                                     style="width: {{ min(100, max(0, (int) $row['completeness']['score'])) }}%"></div>
                                            </div>
                                            <span class="tabular-nums text-gray-700">{{ (int) $row['completeness']['score'] }}</span>
                                        </div>
                                        @if(count($row['completeness']['missing_required']) > 0)
                                            <p class="mt-1 text-xs text-red-600">{{ __('admin.local_entities.missing_required_count', ['count' => count($row['completeness']['missing_required'])]) }}</p>
                                        @endif
                                        @if($entity->isPublished() && $entity->hasUnpublishedChanges())
                                            <p class="mt-1 inline-flex items-center gap-1 text-xs text-amber-700">
                                                <i data-lucide="triangle-alert" class="h-3.5 w-3.5"></i>{{ __('admin.local_entities.unpublished_changes') }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        @if($row['audited_at'] === '')
                                            <p class="text-xs text-gray-500">{{ __('admin.local_entities.never_audited') }}</p>
                                        @else
                                            <p class="text-gray-700">{{ $row['score'] }}<span class="text-xs text-gray-400">/100</span></p>
                                            <p class="text-xs {{ $row['findings'] > 0 ? 'text-amber-700' : 'text-gray-500' }}">
                                                {{ __('admin.local_entities.findings_count', ['count' => $row['findings']]) }}
                                            </p>
                                            <p class="text-xs text-gray-400">{{ \Illuminate\Support\Carbon::parse($row['audited_at'])->format('Y-m-d H:i') }}</p>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-xs text-gray-500">
                                        {{ $entity->updated_at?->format('Y-m-d H:i') }}
                                        @if($row['unconfirmed_groups'] > 0)
                                            <p class="mt-1 text-amber-700">{{ __('admin.local_entities.unconfirmed_groups', ['count' => $row['unconfirmed_groups']]) }}</p>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <a href="{{ route('admin.local-entities.edit', ['entityId' => $entity->id]) }}"
                                               class="inline-flex min-h-9 items-center rounded-lg border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700">{{ __('admin.button.edit') }}</a>
                                            <form method="POST" action="{{ route('admin.local-entities.audit', ['entityId' => $entity->id]) }}">
                                                @csrf
                                                <button type="submit" class="inline-flex min-h-9 items-center rounded-lg border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700">{{ __('admin.local_entities.audit') }}</button>
                                            </form>
                                            <a href="{{ route('admin.local-entities.show', ['entityId' => $entity->id]) }}"
                                               class="inline-flex min-h-9 items-center rounded-lg bg-blue-600 px-3 text-xs font-semibold text-white">{{ __('admin.button.view') }}</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-gray-200 px-6 py-4">
                    {{ $pagination->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
