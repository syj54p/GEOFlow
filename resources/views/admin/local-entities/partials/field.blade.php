@php
    $type = (string) ($facet['type'] ?? 'text');
    $value = request()->old($name, $value);
    $label = \App\Support\LocalEntity\LocalEntityContract::label($facet, $locale);
    $schema = trim((string) ($facet['schema'] ?? ''));
    $hint = $locale === 'zh' ? trim((string) ($facet['hint_zh'] ?? '')) : '';
    $isList = in_array($type, ['phones', 'urls', 'text_list', 'areas', 'schema_types'], true);
    $listRows = is_array($value) ? array_values($value) : [];
    $inputBase = 'block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $wrong = $errors->has($name) ? ' border-red-400 ring-red-300' : ' border-gray-300';
@endphp
<div class="lg:col-span-2 min-w-0 {{ $type === 'hours' || $type === 'paragraph' ? 'xl:col-span-2' : 'xl:col-span-1' }}">
    <label for="{{ $name }}" class="flex flex-wrap items-baseline gap-x-2 text-sm font-medium text-gray-700">
        <span>{{ $label }}</span>
        @if($schema !== '')
            <code class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[11px] text-gray-500">{{ $schema }}</code>
        @endif
    </label>
    @if($hint !== '')
        <p class="mt-1 text-xs leading-5 text-gray-500">{{ $hint }}</p>
    @endif

    @if($type === 'bool')
        <div class="mt-2">
            <input type="hidden" name="{{ $name }}" value="0">
            <label for="{{ $name }}" class="inline-flex min-h-10 items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" id="{{ $name }}" name="{{ $name }}" value="1"
                       @checked(filter_var($value, FILTER_VALIDATE_BOOLEAN))
                       class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <span>{{ __('admin.local_entities.yes') }}</span>
            </label>
        </div>
    @elseif($type === 'paragraph')
        <textarea id="{{ $name }}" name="{{ $name }}" rows="3" maxlength="{{ (int) $facet['max'] }}"
                  class="mt-2 {{ $inputBase }}{{ $wrong }}">{{ (string) $value }}</textarea>
    @elseif($type === 'schema_types')
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach($schemaTypes as $option)
                <label class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50">
                    <input type="checkbox" name="{{ $name }}[]" value="{{ $option }}"
                           @checked(in_array($option, $listRows, true))
                           class="h-3.5 w-3.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span class="font-mono">{{ $option }}</span>
                </label>
            @endforeach
        </div>
    @elseif($isList)
        <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ max(2, min(6, count($listRows) + 1)) }}"
                  placeholder="{{ __('admin.local_entities.list_placeholder') }}"
                  class="mt-2 {{ $inputBase }}{{ $wrong }} font-mono text-xs">{{ implode("\n", $listRows) }}</textarea>
    @elseif($type === 'hours')
        <div class="mt-2 space-y-3" data-hours-root data-hours-limit="{{ (int) $facet['limit'] }}">
            @foreach($listRows as $index => $row)
                @include('admin.local-entities.partials.hours-row', [
                    'name' => $name,
                    'index' => (int) $index,
                    'row' => is_array($row) ? $row : [],
                    'dayOptions' => $dayOptions,
                    'locale' => $locale,
                ])
            @endforeach
            <div data-hours-empty></div>
            <button type="button" data-hours-add
                    class="inline-flex min-h-9 items-center rounded-lg border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-700 [@media(hover:hover)]:hover:bg-gray-100">
                <i data-lucide="plus" class="mr-1.5 h-4 w-4"></i>{{ __('admin.local_entities.add_hours') }}
            </button>
        </div>
        <template data-hours-template>
            @include('admin.local-entities.partials.hours-row', [
                'name' => $name,
                'index' => '__INDEX__',
                'row' => [],
                'dayOptions' => $dayOptions,
                'locale' => $locale,
            ])
        </template>
    @elseif($type === 'date')
        <input type="date" id="{{ $name }}" name="{{ $name }}" value="{{ (string) $value }}"
               class="mt-2 {{ $inputBase }}{{ $wrong }}">
    @elseif($type === 'lat' || $type === 'lng')
        <input type="number" step="0.000001" min="{{ $type === 'lat' ? '-90' : '-180' }}" max="{{ $type === 'lat' ? '90' : '180' }}"
               id="{{ $name }}" name="{{ $name }}" value="{{ $value === null ? '' : (string) $value }}"
               class="mt-2 {{ $inputBase }}{{ $wrong }}">
    @elseif($type === 'int')
        <input type="number" min="{{ (int) $facet['floor'] }}" max="{{ (int) $facet['ceiling'] ?: null }}"
               id="{{ $name }}" name="{{ $name }}" value="{{ $value === null ? '' : (string) $value }}"
               class="mt-2 {{ $inputBase }}{{ $wrong }}">
    @else
        <input type="{{ $type === 'url' || $type === 'email' ? $type : 'text' }}" id="{{ $name }}" name="{{ $name }}"
               value="{{ $value === null ? '' : (string) $value }}" maxlength="{{ (int) ($facet['max'] ?: 255) }}"
               class="mt-2 {{ $inputBase }}{{ $wrong }}">
    @endif

    @error($name)
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>
