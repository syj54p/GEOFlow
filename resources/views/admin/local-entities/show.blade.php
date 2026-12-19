@extends('admin.layouts.app')

@php
    $entityId = (int) $entity->id;
    $statusTones = [
        'published' => 'bg-green-50 text-green-700 ring-green-600/20',
        'draft' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'archived' => 'bg-gray-100 text-gray-600 ring-gray-500/20',
    ];
    $levelTones = [
        'high' => 'bg-red-50 text-red-700 ring-red-600/20',
        'medium' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'low' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
    ];
    $findings = (array) ($audit['findings'] ?? []);
    $scanned = (array) ($audit['scanned'] ?? []);
    $score = (int) ($audit['score'] ?? 0);
    $auditedAt = (string) ($audit['audited_at'] ?? '');
    $confirmations = $entity->confirmationsByGroup();
    $missingRequired = (array) $completeness['missing_required'];
    $facetLabels = [];
    foreach ($grouped as $facets) {
        foreach ($facets as $key => $facet) {
            $facetLabels[$key] = \App\Support\LocalEntity\LocalEntityContract::label($facet, $locale);
        }
    }
@endphp

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-local-entities-show>
        <header class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="flex min-w-0 items-start gap-4">
                <a href="{{ route('admin.local-entities.index') }}" aria-label="{{ __('admin.common.back') }}"
                   class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200">
                    <i data-lucide="arrow-left" class="h-5 w-5"></i>
                </a>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-2xl font-bold text-gray-900">{{ $entity->name }}</h1>
                        <span class="rounded px-2 py-0.5 text-xs ring-1 ring-inset {{ $statusTones[$entity->status] ?? 'bg-gray-100 text-gray-600 ring-gray-500/20' }}">
                            {{ __('admin.local_entities.status.' . $entity->status) }}
                        </span>
                        @if($entity->is_primary)
                            <span class="rounded bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700">{{ __('admin.local_entities.primary') }}</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-gray-600">
                        {{ \App\Support\LocalEntity\LocalEntityContract::kindLabel((string) $entity->kind, $locale) }} ·
                        {{ $entity->site_id === 0 ? __('admin.local_entities.site_primary') : __('admin.local_entities.site_hosted') }} ·
                        <span class="font-mono text-xs text-gray-400">/{{ $entity->slug }}</span>
                    </p>
                    @if($entity->hasUnpublishedChanges())
                        <p class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-amber-50 px-2.5 py-1 text-xs text-amber-800 ring-1 ring-inset ring-amber-600/20">
                            <i data-lucide="triangle-alert" class="h-3.5 w-3.5"></i>{{ __('admin.local_entities.unpublished_changes') }}
                        </p>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.local-entities.edit', ['entityId' => $entityId]) }}"
                   class="inline-flex min-h-10 items-center rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white shadow-sm">
                    <i data-lucide="pencil" class="mr-2 h-4 w-4"></i>{{ __('admin.button.edit') }}
                </a>
                <form method="POST" action="{{ route('admin.local-entities.audit', ['entityId' => $entityId]) }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700">
                        <i data-lucide="activity" class="mr-2 h-4 w-4"></i>{{ __('admin.local_entities.audit') }}
                    </button>
                </form>
                @if($entity->hasUnpublishedChanges())
                    <form method="POST" action="{{ route('admin.local-entities.publish', ['entityId' => $entityId]) }}">
                        @csrf
                        <button type="submit" class="inline-flex min-h-10 items-center rounded-lg border border-green-300 bg-white px-4 text-sm font-semibold text-green-700">
                            <i data-lucide="rocket" class="mr-2 h-4 w-4"></i>{{ __('admin.local_entities.publish') }}
                        </button>
                    </form>
                @endif
                @if($publicUrl !== '')
                    <a href="{{ $publicUrl }}" target="_blank" rel="noopener"
                       class="inline-flex min-h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700">
                        <i data-lucide="external-link" class="mr-2 h-4 w-4"></i>{{ __('admin.local_entities.open_page') }}
                    </a>
                @endif
                @if($entity->status !== 'archived')
                    <form method="POST" action="{{ route('admin.local-entities.archive', ['entityId' => $entityId]) }}"
                          onsubmit="return confirm('{{ __('admin.local_entities.confirm_archive') }}')">
                        @csrf
                        <button type="submit" class="inline-flex min-h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700">
                            <i data-lucide="archive" class="mr-2 h-4 w-4"></i>{{ __('admin.local_entities.archive') }}
                        </button>
                    </form>
                @endif
                {{-- 永久删除只在归档后出现：先下架留证据，再决定是否彻底清除。 --}}
                @if($entity->status === 'archived')
                    <form method="POST" action="{{ route('admin.local-entities.delete', ['entityId' => $entityId]) }}"
                          onsubmit="return confirm('{{ __('admin.local_entities.confirm_delete') }}')">
                        @csrf
                        <button type="submit" class="inline-flex min-h-10 items-center rounded-lg border border-red-300 bg-white px-4 text-sm font-semibold text-red-700">
                            <i data-lucide="trash-2" class="mr-2 h-4 w-4"></i>{{ __('admin.local_entities.delete') }}
                        </button>
                    </form>
                @endif
            </div>
        </header>

        @if(session('message'))
            <p role="status" class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('message') }}</p>
        @endif
        @if($errors->any())
            <div role="alert" class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <p class="font-semibold">{{ __('admin.local_entities.has_errors') }}</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <section class="rounded-xl bg-white p-5 shadow sm:p-6" id="audit">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold text-gray-900">{{ __('admin.local_entities.panel_audit') }}</h2>
                        <p class="text-xs text-gray-500">
                            {{ $auditedAt === '' ? __('admin.local_entities.never_audited') : \Illuminate\Support\Carbon::parse($auditedAt)->format('Y-m-d H:i') }}
                        </p>
                    </div>

                    @if($auditedAt === '')
                        <p class="mt-3 text-sm text-gray-600">{{ __('admin.local_entities.audit_hint') }}</p>
                    @else
                        <div class="mt-4 flex flex-wrap items-center gap-4">
                            <div class="flex items-center gap-3">
                                <div class="flex h-14 w-14 items-center justify-center rounded-full {{ $score >= 90 ? 'bg-green-50 text-green-700' : ($score >= 75 ? 'bg-amber-50 text-amber-700' : 'bg-red-50 text-red-700') }}">
                                    <span class="text-xl font-bold">{{ $score }}</span>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">{{ __('admin.local_entities.grade') }} {{ $audit['grade'] ?? '' }}</p>
                                    <p class="text-xs text-gray-500">{{ __('admin.local_entities.findings_count', ['count' => count($findings)]) }}</p>
                                </div>
                            </div>
                            @if($scanned !== [])
                                <p class="text-xs text-gray-500">
                                    {{ __('admin.local_entities.scanned') }}：
                                    {{ __('admin.local_entities.scanned_articles', ['count' => (int) ($scanned['articles'] ?? 0)]) }} ·
                                    {{ __('admin.local_entities.scanned_regions', ['count' => (int) ($scanned['regions'] ?? 0)]) }} ·
                                    {{ __('admin.local_entities.scanned_siblings', ['count' => (int) ($scanned['siblings'] ?? 0)]) }}
                                </p>
                            @endif
                        </div>

                        @if($findings === [])
                            <p class="mt-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">{{ __('admin.local_entities.no_findings') }}</p>
                        @else
                            <ul class="mt-4 space-y-3">
                                @foreach($findings as $finding)
                                    <li class="rounded-lg border border-gray-200 p-4">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="rounded px-1.5 py-0.5 font-mono text-[11px] text-gray-600 ring-1 ring-inset ring-gray-200">{{ $finding['code'] }}</span>
                                            <span class="rounded px-1.5 py-0.5 text-[11px] ring-1 ring-inset {{ $levelTones[$finding['level']] ?? $levelTones['low'] }}">
                                                {{ __('admin.local_entities.level.' . $finding['level']) }}
                                            </span>
                                            <p class="text-sm font-semibold text-gray-900">{{ $finding['title'] }}</p>
                                        </div>
                                        <p class="mt-1.5 text-sm leading-6 text-gray-600">{{ $finding['detail'] }}</p>
                                        @if(!empty($finding['fields']))
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                @foreach($finding['fields'] as $field)
                                                    <span class="rounded bg-gray-50 px-1.5 py-0.5 text-[11px] text-gray-600 ring-1 ring-inset ring-gray-200">
                                                        {{ $facetLabels[$field] ?? $field }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                        @if(!empty($finding['action_route']))
                                            <div class="mt-3">
                                                @if($finding['action_route'] === 'admin.local-entities.publish')
                                                    <form method="POST" action="{{ route('admin.local-entities.publish', ['entityId' => $entityId]) }}">
                                                        @csrf
                                                        <button type="submit" class="inline-flex min-h-9 items-center rounded-lg bg-green-600 px-3 text-xs font-semibold text-white">
                                                            {{ $finding['action'] }}
                                                        </button>
                                                    </form>
                                                @elseif($finding['action_route'] === 'admin.local-entities.edit')
                                                    <a href="{{ route('admin.local-entities.edit', ['entityId' => $entityId]) }}"
                                                       class="inline-flex min-h-9 items-center rounded-lg bg-blue-600 px-3 text-xs font-semibold text-white">{{ $finding['action'] }}</a>
                                                @endif
                                            </div>
                                        @elseif(($finding['anchor'] ?? '') !== '')
                                            <div class="mt-3">
                                                <a href="#{{ $finding['anchor'] }}" class="inline-flex min-h-9 items-center rounded-lg border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700">
                                                    {{ $finding['action'] }}
                                                </a>
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </section>

                <section class="rounded-xl bg-white p-5 shadow sm:p-6" id="snapshot">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold text-gray-900">{{ __('admin.local_entities.panel_snapshot') }}</h2>
                        <p class="text-xs text-gray-500">
                            {{ $profileSource === 'published' ? __('admin.local_entities.snapshot_published') : __('admin.local_entities.snapshot_draft') }}
                        </p>
                    </div>

                    @if($summaryLines !== [])
                        <div class="mt-4 rounded-lg bg-gray-50 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __('admin.local_entities.authority_lines') }}</p>
                            <ul class="mt-2 space-y-1 text-sm text-gray-800">
                                @foreach($summaryLines as $line)
                                    <li>{{ $line }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if($missingRequired !== [])
                        <p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
                            {{ __('admin.local_entities.missing_required_count', ['count' => count($missingRequired)]) }}：
                            {{ implode('、', array_map(static fn (string $key): string => $facetLabels[$key] ?? $key, $missingRequired)) }}
                        </p>
                    @endif

                    <div class="mt-4 space-y-5">
                        @foreach($grouped as $groupKey => $facets)
                            @php
                                $groupValues = (array) ($profile[$groupKey] ?? []);
                            @endphp
                            @continue($groupValues === [])
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">{{ $groups[$groupKey][$locale] ?? $groups[$groupKey]['zh'] }}</h3>
                                <dl class="mt-2 divide-y divide-gray-100 rounded-lg ring-1 ring-gray-200">
                                    @foreach($facets as $facetKey => $facet)
                                        @continue(!array_key_exists($facetKey, $groupValues))
                                        <div class="flex flex-col gap-1 px-4 py-2.5 sm:flex-row sm:gap-4">
                                            <dt class="w-full shrink-0 text-xs text-gray-500 sm:w-52">
                                                {{ \App\Support\LocalEntity\LocalEntityContract::label($facet, $locale) }}
                                                @if(($facet['schema'] ?? '') !== '')
                                                    <span class="block font-mono text-[11px] text-gray-400">{{ $facet['schema'] }}</span>
                                                @endif
                                            </dt>
                                            <dd class="min-w-0 flex-1">
                                                @include('admin.local-entities.partials.value', [
                                                    'facet' => $facet,
                                                    'value' => $groupValues[$facetKey],
                                                ])
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="rounded-xl bg-white p-5 shadow sm:p-6" id="revisions">
                    <h2 class="text-base font-semibold text-gray-900">{{ __('admin.local_entities.panel_revisions') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('admin.local_entities.revisions_hint') }}</p>
                    @if($revisions->count() === 0)
                        <p class="mt-4 text-sm text-gray-500">{{ __('admin.local_entities.no_revisions') }}</p>
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                    <tr>
                                        <th class="px-4 py-2.5">{{ __('admin.local_entities.col_version') }}</th>
                                        <th class="px-4 py-2.5">{{ __('admin.local_entities.col_quality') }}</th>
                                        <th class="px-4 py-2.5">{{ __('admin.local_entities.col_published_at') }}</th>
                                        <th class="px-4 py-2.5">{{ __('admin.local_entities.col_hash') }}</th>
                                        <th class="px-4 py-2.5 text-right">{{ __('admin.common.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 bg-white">
                                    @foreach($revisions as $revision)
                                        @php
                                            $quality = (array) $revision->quality_json;
                                        @endphp
                                        <tr>
                                            <td class="px-4 py-2.5">
                                                <span class="font-semibold text-gray-900">v{{ (int) $revision->version }}</span>
                                                @if((int) $revision->id === (int) $entity->published_revision_id)
                                                    <span class="ml-1 rounded bg-green-50 px-1.5 py-0.5 text-[11px] text-green-700">{{ __('admin.local_entities.current_revision') }}</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2.5 text-gray-700">{{ (int) ($quality['score'] ?? 0) }}</td>
                                            <td class="px-4 py-2.5 text-gray-700">{{ $revision->published_at?->format('Y-m-d H:i') }}</td>
                                            <td class="px-4 py-2.5 font-mono text-xs text-gray-400">{{ substr((string) $revision->snapshot_hash, 0, 12) }}</td>
                                            <td class="px-4 py-2.5 text-right">
                                                @if((int) $revision->id !== (int) $entity->published_revision_id)
                                                    <form method="POST" action="{{ route('admin.local-entities.rollback', ['entityId' => $entityId]) }}" class="inline"
                                                          onsubmit="return confirm('{{ __('admin.local_entities.confirm_rollback', ['version' => (int) $revision->version]) }}')">
                                                        @csrf
                                                        <input type="hidden" name="revision_id" value="{{ (int) $revision->id }}">
                                                        <button type="submit" class="inline-flex min-h-9 items-center rounded-lg border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700">
                                                            {{ __('admin.local_entities.rollback') }}
                                                        </button>
                                                    </form>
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

            <div class="space-y-6">
                <section class="rounded-xl bg-white p-5 shadow sm:p-6">
                    <h2 class="text-base font-semibold text-gray-900">{{ __('admin.local_entities.panel_completeness') }}</h2>
                    @php
                        $ratio = (int) ($completeness['score'] ?? 0);
                    @endphp
                    <div class="mt-3 flex items-center gap-3">
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100">
                            <div class="h-full rounded-full {{ $ratio >= 80 ? 'bg-green-500' : ($ratio >= 50 ? 'bg-amber-500' : 'bg-red-500') }}"
                                 style="width: {{ min(100, max(0, $ratio)) }}%"></div>
                        </div>
                        <span class="tabular-nums text-sm font-semibold text-gray-900">{{ $ratio }}</span>
                    </div>
                    @if((array) ($completeness['missing_recommended'] ?? []) !== [])
                        <p class="mt-3 text-xs text-gray-500">
                            {{ __('admin.local_entities.missing_recommended_count', ['count' => count($completeness['missing_recommended'])]) }}：
                            {{ implode('、', array_map(static fn (string $key): string => $facetLabels[$key] ?? $key, $completeness['missing_recommended'])) }}
                        </p>
                    @endif
                </section>

                <section class="rounded-xl bg-white p-5 shadow sm:p-6" id="confirmations">
                    <h2 class="text-base font-semibold text-gray-900">{{ __('admin.local_entities.panel_confirmations') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('admin.local_entities.confirmations_hint') }}</p>
                    <div class="mt-4 space-y-4">
                        @foreach($groups as $groupKey => $group)
                            @php
                                $confirmation = $confirmations[$groupKey] ?? null;
                                $stale = $confirmation !== null && $confirmation->isStale();
                            @endphp
                            <div class="rounded-lg border border-gray-200 p-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-gray-900">{{ $group[$locale] ?? $group['zh'] }}</p>
                                    @if($confirmation === null)
                                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-600">{{ __('admin.local_entities.not_confirmed') }}</span>
                                    @elseif($stale)
                                        <span class="rounded bg-red-50 px-1.5 py-0.5 text-[11px] text-red-700">{{ __('admin.local_entities.confirmation_expired') }}</span>
                                    @else
                                        <span class="rounded bg-green-50 px-1.5 py-0.5 text-[11px] text-green-700">{{ $confirmation->confirmed_at?->format('Y-m-d') }}</span>
                                    @endif
                                </div>
                                @if($confirmation !== null)
                                    <p class="mt-1 text-xs text-gray-500">
                                        {{ $sources[$confirmation->source_type] ?? $confirmation->source_type }}
                                        @if((string) $confirmation->source_ref !== '')
                                            · <span class="break-all">{{ $confirmation->source_ref }}</span>
                                        @endif
                                    </p>
                                    @if((string) $confirmation->note !== '')
                                        <p class="mt-1 text-xs leading-5 text-gray-500">{{ $confirmation->note }}</p>
                                    @endif
                                    <p class="mt-1 text-[11px] text-gray-400">{{ __('admin.local_entities.confirmation_expires', ['date' => $confirmation->expiresAt()?->format('Y-m-d') ?? '-']) }}</p>
                                @endif
                                <form method="POST" action="{{ route('admin.local-entities.confirmations', ['entityId' => $entityId, 'group' => $groupKey]) }}" class="mt-2 space-y-2">
                                    @csrf
                                    <select name="source_type" aria-label="{{ __('admin.local_entities.field_source_type') }}"
                                            class="block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                                        @foreach($sources as $value => $label)
                                            <option value="{{ $value }}" @selected($confirmation !== null && $confirmation->source_type === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="source_ref" maxlength="255" value="{{ (string) ($confirmation->source_ref ?? '') }}"
                                           placeholder="{{ __('admin.local_entities.source_ref_placeholder') }}"
                                           aria-label="{{ __('admin.local_entities.field_source_ref') }}"
                                           class="block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                                    <div class="mt-2">
                                        <button type="submit" class="inline-flex min-h-9 items-center rounded-lg border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700">
                                            {{ $confirmation === null ? __('admin.local_entities.confirm') : __('admin.local_entities.reconfirm') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="rounded-xl bg-white p-5 shadow sm:p-6" id="schema">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold text-gray-900">{{ __('admin.local_entities.panel_schema') }}</h2>
                        <p class="text-xs text-gray-500">{{ implode('/', (array) ($node['@type'] ?? [])) }}</p>
                    </div>
                    @if($node === [])
                        <p class="mt-3 text-sm text-gray-500">{{ __('admin.local_entities.schema_empty') }}</p>
                    @else
                        <pre class="mt-3 max-h-[520px] overflow-auto rounded-lg bg-gray-900 p-4 text-[11px] leading-5 text-gray-100">{{ $nodeJson }}</pre>
                    @endif
                </section>
            </div>
        </div>
    </div>
@endsection
