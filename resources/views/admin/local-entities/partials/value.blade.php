@php
    $type = (string) ($facet['type'] ?? 'text');
    $emptyText = '<span class="text-gray-400">' . __('admin.local_entities.value_empty') . '</span>';
    $chip = 'inline-flex min-h-7 items-center rounded-md bg-gray-50 px-2 py-0.5 text-xs text-gray-700 ring-1 ring-inset ring-gray-200';
@endphp

@if($type === 'bool')
    @if($value === null)
        {!! $emptyText !!}
    @elseif(filter_var($value, FILTER_VALIDATE_BOOLEAN))
        <span class="{{ $chip }} bg-green-50 text-green-700 ring-green-600/20">{{ __('admin.local_entities.yes') }}</span>
    @else
        <span class="{{ $chip }}">{{ __('admin.local_entities.no') }}</span>
    @endif
@elseif($type === 'hours')
    @php
        $rows = is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    @endphp
    @if($rows === [])
        {!! $emptyText !!}
    @else
        <ul class="space-y-1">
            @foreach($rows as $row)
                @php
                    $days = \App\Support\LocalEntity\LocalEntityValues::weekOrder(array_map('strval', (array) ($row['days'] ?? [])));
                @endphp
                <li class="text-sm text-gray-900">
                    @if($days === [])
                        <span class="text-gray-400">{{ __('admin.local_entities.value_empty') }}</span>
                    @else
                        <span class="text-gray-500">{{ implode('、', array_map(static fn (string $day): string => __('site.locations.day.' . $day), $days)) }}</span>
                        <span class="font-mono text-xs">{{ (string) ($row['opens'] ?? '') }}–{{ (string) ($row['closes'] ?? '') }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@elseif(in_array($type, ['phones', 'urls', 'text_list', 'areas', 'schema_types'], true))
    @php
        $items = is_array($value) ? array_values(array_filter(array_map('strval', $value), static fn (string $v): bool => $v !== '')) : [];
    @endphp
    @if($items === [])
        {!! $emptyText !!}
    @else
        <ul class="flex flex-wrap gap-1.5">
            @foreach($items as $item)
                <li class="{{ $chip }}">
                    @if($type === 'urls' && filter_var($item, FILTER_VALIDATE_URL))
                        <a href="{{ $item }}" rel="nofollow noopener" target="_blank" class="break-all text-blue-700 hover:underline">{{ $item }}</a>
                    @elseif($type === 'phones')
                        <a href="tel:{{ $item }}" class="font-mono">{{ $item }}</a>
                    @else
                        <span>{{ $item }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@elseif($value === null || $value === '')
    {!! $emptyText !!}
@elseif($type === 'url')
    <a href="{{ (string) $value }}" rel="nofollow noopener" target="_blank" class="break-all text-sm text-blue-700 hover:underline">{{ (string) $value }}</a>
@elseif($type === 'email')
    <a href="mailto:{{ (string) $value }}" class="break-all text-sm text-blue-700 hover:underline">{{ (string) $value }}</a>
@elseif($type === 'paragraph')
    <p class="whitespace-pre-line text-sm leading-6 text-gray-800">{{ (string) $value }}</p>
@elseif($type === 'lat' || $type === 'lng' || $type === 'int')
    <span class="font-mono text-sm text-gray-900">{{ (string) $value }}</span>
@else
    <span class="text-sm text-gray-900">{{ (string) $value }}</span>
@endif
