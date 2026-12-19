@extends('admin.layouts.app')

@php
    $isEdit = (bool) $isEdit;
    $formAction = $isEdit
        ? route('admin.local-entities.update', ['entityId' => (int) $entity->id])
        : route('admin.local-entities.store');
    $currentKind = (string) old('kind', (string) $entity->kind);
    $currentSite = (int) old('site_id', (int) $entity->site_id);
@endphp

@section('content')
    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8" data-local-entities-form>
        <header class="mb-6 flex items-start gap-4">
            <a href="{{ $isEdit ? route('admin.local-entities.show', ['entityId' => (int) $entity->id]) : route('admin.local-entities.index') }}"
               aria-label="{{ __('admin.common.back') }}"
               class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200">
                <i data-lucide="arrow-left" class="h-5 w-5"></i>
            </a>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-gray-900">{{ $isEdit ? __('admin.local_entities.edit_title') : __('admin.local_entities.create_title') }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ __('admin.local_entities.form_subtitle') }}</p>
            </div>
        </header>

        <form method="POST" action="{{ $formAction }}" class="space-y-6">
            @csrf

            <section class="rounded-xl bg-white p-5 shadow sm:p-6">
                <h2 class="text-base font-semibold text-gray-900">{{ __('admin.local_entities.group_basic') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('admin.local_entities.group_basic_hint') }}</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label for="kind" class="text-sm font-medium text-gray-700">{{ __('admin.local_entities.field_kind') }}</label>
                        <select id="kind" name="kind" class="mt-2 block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                            @foreach($kinds as $value => $label)
                                <option value="{{ $value }}" @selected($currentKind === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('kind')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="site_id" class="text-sm font-medium text-gray-700">{{ __('admin.local_entities.field_site') }}</label>
                        <select id="site_id" name="site_id" class="mt-2 block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                            @foreach($sites as $site)
                                <option value="{{ $site['id'] }}" @selected($currentSite === (int) $site['id'])>{{ $site['label'] }}</option>
                            @endforeach
                        </select>
                        @error('site_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="slug" class="text-sm font-medium text-gray-700">{{ __('admin.local_entities.field_slug') }}</label>
                        <input type="text" id="slug" name="slug" value="{{ (string) old('slug', (string) $entity->slug) }}" maxlength="100"
                               placeholder="{{ __('admin.local_entities.slug_placeholder') }}"
                               class="mt-2 block w-full rounded-lg border-gray-300 font-mono text-sm shadow-sm">
                        @error('slug')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="sort_order" class="text-sm font-medium text-gray-700">{{ __('admin.local_entities.field_sort_order') }}</label>
                        <input type="number" id="sort_order" name="sort_order" min="0" max="9999"
                               value="{{ old('sort_order', $entity->sort_order === null ? '' : (string) $entity->sort_order) }}"
                               class="mt-2 block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                        @error('sort_order')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <label class="mt-4 inline-flex min-h-10 items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="is_primary" value="0">
                    <input type="checkbox" name="is_primary" value="1" @checked(filter_var(old('is_primary', $entity->is_primary), FILTER_VALIDATE_BOOLEAN))
                           class="h-4 w-4 rounded border-gray-300 text-indigo-600">
                    {{ __('admin.local_entities.field_is_primary') }}
                </label>
            </section>

            @foreach($grouped as $groupKey => $facets)
                @php
                    // 未登记核实的分组很常见，直接下标访问会让编辑页整页 500。
                    $confirmedAt = isset($confirmations[$groupKey])
                        ? ($confirmations[$groupKey]->confirmed_at?->format('Y-m-d') ?? __('admin.local_entities.not_confirmed'))
                        : __('admin.local_entities.not_confirmed');
                @endphp
                <section class="rounded-xl bg-white p-5 shadow sm:p-6">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold text-gray-900">{{ $groups[$groupKey][$locale] ?? $groups[$groupKey]['zh'] }}</h2>
                        <p class="text-xs text-gray-500">{{ $confirmedAt }}</p>
                    </div>
                    @if(($groups[$groupKey]['hint_zh'] ?? '') !== '' && $locale === 'zh')
                        <p class="mt-1 text-sm text-gray-600">{{ $groups[$groupKey]['hint_zh'] }}</p>
                    @endif
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        @foreach($facets as $facetKey => $facet)
                            @include('admin.local-entities.partials.field', [
                                'name' => 'f_'.str_replace('.', '_', $facetKey),
                                'facet' => $facet,
                                'value' => $fields['f_'.str_replace('.', '_', $facetKey)] ?? null,
                            ])
                        @endforeach
                    </div>
                </section>
            @endforeach

            <div class="flex flex-wrap items-center justify-end gap-3 rounded-xl bg-white p-4 shadow sm:p-5">
                <a href="{{ $isEdit ? route('admin.local-entities.show', ['entityId' => (int) $entity->id]) : route('admin.local-entities.index') }}"
                   class="inline-flex min-h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700">{{ __('admin.button.cancel') }}</a>
                <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white shadow-sm">
                    <i data-lucide="save" class="mr-2 h-4 w-4"></i>{{ __('admin.button.save') }}
                </button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            document.querySelectorAll('[data-hours-root]').forEach(function (root) {
                var limit = parseInt(root.getAttribute('data-hours-limit') || '14', 10);
                var addButton = root.querySelector('[data-hours-add]');
                var template = root.querySelector('[data-hours-template]');
                var empty = root.querySelector('[data-hours-empty]');
                if (!template || !empty) {
                    return;
                }

                function nextIndex() {
                    var max = -1;
                    root.querySelectorAll('[data-hours-row] [name*="[days][]"]').forEach(function (input) {
                        var match = input.getAttribute('name').match(/\[(\d+)\]\[days\]\[\]/);
                        if (match) {
                            max = Math.max(max, parseInt(match[1], 10));
                        }
                    });

                    return max + 1;
                }

                function addRow() {
                    if (root.querySelectorAll('[data-hours-row]').length >= limit) {
                        return;
                    }
                    var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex()));
                    var holder = document.createElement('div');
                    holder.innerHTML = html.trim();
                    var row = holder.firstElementChild;
                    if (row) {
                        empty.before(row);
                        if (window.lucide && typeof window.lucide.createIcons === 'function') {
                            window.lucide.createIcons({ attrs: {}, nameAttr: 'data-lucide' });
                        }
                    }
                }

                if (addButton) {
                    addButton.addEventListener('click', addRow);
                }

                root.addEventListener('click', function (event) {
                    var button = event.target.closest('[data-hours-remove]');
                    if (!button) {
                        return;
                    }
                    var row = button.closest('[data-hours-row]');
                    if (row && root.querySelectorAll('[data-hours-row]').length > 1) {
                        row.remove();
                    } else if (row) {
                        row.querySelectorAll('input[type="checkbox"]').forEach(function (box) {
                            box.checked = false;
                        });
                        row.querySelectorAll('input[type="time"]').forEach(function (box) {
                            box.value = '';
                        });
                    }
                });
            });
        })();
    </script>
@endpush
