@php
    $days = is_array($row['days'] ?? null) ? array_values($row['days']) : [];
    $rowName = $name.'['.$index.']';
@endphp
<div class="rounded-lg border border-gray-200 bg-gray-50/60 p-3" data-hours-row>
    <div class="flex flex-wrap items-center gap-1.5">
        @foreach($dayOptions as $day)
            <label class="inline-flex h-8 min-w-8 cursor-pointer items-center justify-center rounded-md border border-gray-300 bg-white px-2 text-xs font-medium text-gray-600 [@media(hover:hover)]:hover:border-indigo-400">
                <input type="checkbox" name="{{ $rowName }}[days][]" value="{{ $day }}"
                       @checked(in_array($day, $days, true))
                       class="sr-only peer">
                <span class="peer-checked:hidden">{{ __('site.locations.day.'.$day) }}</span>
                <span class="hidden peer-checked:inline font-semibold text-indigo-700">{{ __('site.locations.day.'.$day) }}</span>
            </label>
        @endforeach
        <div class="ml-auto flex items-center gap-2">
            <input type="time" name="{{ $rowName }}[opens]" value="{{ (string) ($row['opens'] ?? '') }}"
                   class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            <span class="text-xs text-gray-500">—</span>
            <input type="time" name="{{ $rowName }}[closes]" value="{{ (string) ($row['closes'] ?? '') }}"
                   class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            <button type="button" data-hours-remove
                    aria-label="{{ __('admin.local_entities.remove_hours') }}"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-400 [@media(hover:hover)]:hover:bg-white [@media(hover:hover)]:hover:text-red-600">
                <i data-lucide="trash-2" class="h-4 w-4"></i>
            </button>
        </div>
    </div>
    <p class="mt-2 text-[11px] text-gray-500">{{ __('admin.local_entities.hours_cross_midnight_hint') }}</p>
</div>
