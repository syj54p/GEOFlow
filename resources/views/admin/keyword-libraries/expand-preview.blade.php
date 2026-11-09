@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-0">
        <header class="mb-6 flex flex-col gap-4 sm:mb-8 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-4">
                <a href="{{ route('admin.keyword-libraries.detail', ['libraryId' => $library->id]) }}" aria-label="{{ __('admin.common.back') }}" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200 transition-[color,background-color,transform] duration-150 [@media(hover:hover)]:hover:bg-gray-50 [@media(hover:hover)]:hover:text-gray-800 active:scale-[0.96] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2">
                    <i data-lucide="arrow-left" class="h-5 w-5"></i>
                </a>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">{{ __('admin.keyword_detail.ai_expansion') }}</h1>
                    <p class="mt-1 text-sm text-gray-600">{{ $library->name }} - {{ __('admin.keyword_detail.ai_expansion_desc') }}</p>
                </div>
            </div>
        </header>

        @if($error)
            <div class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                {{ $error }}
            </div>
        @endif

        <div class="mb-8 rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
            <form method="GET" action="{{ route('admin.keyword-libraries.expand.preview', ['libraryId' => $library->id]) }}" class="space-y-4">
                <div>
                    <label for="seed_keywords" class="block text-sm font-medium text-gray-700">{{ __('admin.keyword_detail.seed_keywords') }}</label>
                    <textarea 
                        id="seed_keywords" 
                        name="seed_keywords" 
                        rows="4" 
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm"
                        placeholder="{{ __('admin.keyword_detail.seed_keywords_placeholder') }}"
                    >{{ $seedKeywords }}</textarea>
                </div>

                <div>
                    <label for="max_results" class="block text-sm font-medium text-gray-700">{{ __('admin.keyword_detail.max_results') }}</label>
                    <input 
                        type="number" 
                        id="max_results" 
                        name="max_results" 
                        value="{{ $maxResults }}" 
                        min="1" 
                        max="20" 
                        class="mt-1 block w-32 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm"
                    >
                </div>

                <div class="flex gap-3">
                    <button type="submit" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm transition-[background-color,transform] duration-150 [@media(hover:hover)]:hover:bg-gray-50 active:scale-[0.96] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2">
                        <i data-lucide="search" class="mr-2 h-4 w-4"></i>
                        {{ __('admin.keyword_detail.preview_results') }}
                    </button>
                </div>
            </form>
        </div>

        @if($expandedKeywords->isNotEmpty())
            <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">
                        {{ __('admin.keyword_detail.preview_results') }} 
                        <span class="text-sm font-normal text-gray-500">({{ $expandedKeywords->count() }} 个关键词)</span>
                    </h2>
                </div>

                <form method="POST" action="{{ route('admin.keyword-libraries.expand.store', ['libraryId' => $library->id]) }}" id="import-form">
                    @csrf
                    <input type="hidden" name="seed_keywords" value="{{ $seedKeywords }}">
                    <input type="hidden" name="max_results" value="{{ $maxResults }}">

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        <input type="checkbox" id="select-all" class="rounded border-gray-300">
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        {{ __('admin.keyword_detail.field_keyword') }}
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        {{ __('admin.keyword_detail.keyword_type') }}
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        {{ __('admin.keyword_detail.intent_type') }}
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        {{ __('admin.keyword_detail.priority_score') }}
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        搜索量
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        AI引用潜力
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($expandedKeywords as $index => $keyword)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <input type="checkbox" name="selected_keywords[]" value="{{ $index }}" class="keyword-checkbox rounded border-gray-300">
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            {{ $keyword['keyword'] }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            @php
                                                $typeLabels = [
                                                    'core_high_freq' => __('admin.keyword_detail.type_core_high_freq'),
                                                    'long_tail_question' => __('admin.keyword_detail.type_long_tail_question'),
                                                    'competitor_compare' => __('admin.keyword_detail.type_competitor_compare'),
                                                ];
                                            @endphp
                                            <span class="inline-flex items-center rounded-full px-2 py-1 text-xs font-medium 
                                                {{ $keyword['keyword_type'] === 'core_high_freq' ? 'bg-blue-100 text-blue-800' : '' }}
                                                {{ $keyword['keyword_type'] === 'long_tail_question' ? 'bg-green-100 text-green-800' : '' }}
                                                {{ $keyword['keyword_type'] === 'competitor_compare' ? 'bg-purple-100 text-purple-800' : '' }}
                                            ">
                                                {{ $typeLabels[$keyword['keyword_type']] ?? $keyword['keyword_type'] }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            @php
                                                $intentLabels = [
                                                    'informational' => __('admin.keyword_detail.intent_informational'),
                                                    'navigational' => __('admin.keyword_detail.intent_navigational'),
                                                    'transactional' => __('admin.keyword_detail.intent_transactional'),
                                                    'investigational' => __('admin.keyword_detail.intent_investigational'),
                                                ];
                                            @endphp
                                            {{ $intentLabels[$keyword['intent_type']] ?? $keyword['intent_type'] }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span class="inline-flex items-center rounded-full px-2 py-1 text-xs font-medium
                                                {{ $keyword['priority_score'] >= 80 ? 'bg-emerald-100 text-emerald-800' : '' }}
                                                {{ $keyword['priority_score'] >= 60 && $keyword['priority_score'] < 80 ? 'bg-amber-100 text-amber-800' : '' }}
                                                {{ $keyword['priority_score'] < 60 ? 'bg-red-100 text-red-800' : '' }}
                                            ">
                                                {{ $keyword['priority_score'] }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            {{ $keyword['search_volume'] }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            {{ $keyword['ai_citation_potential'] }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="border-t border-gray-200 px-6 py-4">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-gray-500">
                                <span id="selected-count">0</span> 个关键词已选中
                            </div>
                            <button type="submit" class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-[background-color,transform] duration-150 [@media(hover:hover)]:hover:bg-blue-700 active:scale-[0.96] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2">
                                <i data-lucide="download" class="mr-2 h-4 w-4"></i>
                                {{ __('admin.keyword_detail.import_selected') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        @endif
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const selectAll = document.getElementById('select-all');
            const checkboxes = document.querySelectorAll('.keyword-checkbox');
            const selectedCount = document.getElementById('selected-count');

            function updateCount() {
                const checked = document.querySelectorAll('.keyword-checkbox:checked').length;
                if (selectedCount) {
                    selectedCount.textContent = checked;
                }
            }

            if (selectAll) {
                selectAll.addEventListener('change', function() {
                    checkboxes.forEach(cb => cb.checked = this.checked);
                    updateCount();
                });
            }

            checkboxes.forEach(cb => {
                cb.addEventListener('change', updateCount);
            });
        });
    </script>
    @endpush
@endsection
