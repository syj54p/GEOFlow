@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-content-templates-index>
        {{-- Page Header --}}
        <header class="mb-6 flex flex-col gap-4 sm:mb-8 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ __('admin.content_templates.heading') }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ __('admin.content_templates.subtitle') }}</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('admin.content-templates.create') }}" class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                    <i data-lucide="plus" class="mr-2 h-4 w-4"></i>
                    {{ __('admin.content_templates.create') }}
                </a>
            </div>
        </header>

        {{-- Stats Cards --}}
        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-lg bg-white p-5 shadow ring-1 ring-gray-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i data-lucide="layout-template" class="h-8 w-8 text-blue-600"></i>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-500">{{ __('admin.content_templates.total') }}</p>
                        <p class="text-2xl font-bold text-gray-900">{{ $templates->total() }}</p>
                    </div>
                </div>
            </div>
            <div class="rounded-lg bg-white p-5 shadow ring-1 ring-gray-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i data-lucide="check-circle" class="h-8 w-8 text-green-600"></i>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-500">{{ __('admin.content_templates.active_count') }}</p>
                        <p class="text-2xl font-bold text-gray-900">{{ $templates->where('is_active', true)->count() }}</p>
                    </div>
                </div>
            </div>
            <div class="rounded-lg bg-white p-5 shadow ring-1 ring-gray-200">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i data-lucide="shield" class="h-8 w-8 text-purple-600"></i>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-500">{{ __('admin.content_templates.system_count') }}</p>
                        <p class="text-2xl font-bold text-gray-900">{{ $templates->where('is_system', true)->count() }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Type Filter --}}
        <div class="mb-4 flex flex-wrap gap-2">
            <a href="{{ route('admin.content-templates.index') }}" class="inline-flex items-center rounded-full px-3 py-1 text-sm font-medium {{ !$currentType ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                {{ __('admin.content_templates.all_types') }}
            </a>
            @foreach($typeLabels as $typeKey => $typeLabel)
                <a href="{{ route('admin.content-templates.index', ['type' => $typeKey]) }}" class="inline-flex items-center rounded-full px-3 py-1 text-sm font-medium {{ $currentType === $typeKey ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                    {{ $typeLabel }}
                    @if(isset($typeCounts[$typeKey]))
                        <span class="ml-1 text-xs">({{ $typeCounts[$typeKey] }})</span>
                    @endif
                </a>
            @endforeach
        </div>

        {{-- Template List --}}
        <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            @if($templates->isEmpty())
                <div class="px-6 py-12 text-center">
                    <i data-lucide="inbox" class="mx-auto h-12 w-12 text-gray-400"></i>
                    <h3 class="mt-4 text-lg font-medium text-gray-900">{{ __('admin.content_templates.empty') }}</h3>
                    <p class="mt-2 text-sm text-gray-600">{{ __('admin.content_templates.empty_desc') }}</p>
                    <a href="{{ route('admin.content-templates.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700">
                        <i data-lucide="plus" class="mr-2 h-4 w-4"></i>
                        {{ __('admin.content_templates.create') }}
                    </a>
                </div>
            @else
                <ul role="list" class="divide-y divide-gray-200">
                    @foreach($templates as $template)
                        <li class="px-6 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div class="flex min-w-0 items-center gap-4">
                                    <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg bg-{{ $template->type_color }}-100">
                                        <i data-lucide="{{ $template->icon ?? 'file-text' }}" class="h-5 w-5 text-{{ $template->type_color }}-600"></i>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route('admin.content-templates.show', $template->id) }}" class="truncate text-sm font-semibold text-gray-900 hover:text-blue-600">
                                                {{ $template->name }}
                                            </a>
                                            @if($template->is_system)
                                                <span class="inline-flex items-center rounded-full bg-purple-100 px-2 py-0.5 text-xs font-medium text-purple-800">
                                                    系统
                                                </span>
                                            @endif
                                            @if(!$template->is_active)
                                                <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">
                                                    已禁用
                                                </span>
                                            @endif
                                        </div>
                                        <p class="mt-0.5 truncate text-sm text-gray-500">{{ $template->description ?: '暂无描述' }}</p>
                                        <div class="mt-1 flex items-center gap-4 text-xs text-gray-500">
                                            <span class="inline-flex items-center rounded-full bg-{{ $template->type_color }}-50 px-2 py-0.5 text-{{ $template->type_color }}-700">
                                                {{ $template->type_label }}
                                            </span>
                                            <span>使用 {{ $template->usage_count }} 次</span>
                                            @if($template->success_rate > 0)
                                                <span>成功率 {{ $template->success_rate }}%</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.content-templates.apply', $template->id) }}" class="inline-flex items-center rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100">
                                        <i data-lucide="play" class="mr-1 h-3 w-3"></i>
                                        {{ __('admin.content_templates.button_apply') }}
                                    </a>
                                    <a href="{{ route('admin.content-templates.edit', $template->id) }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                        <i data-lucide="edit" class="mr-1 h-3 w-3"></i>
                                        {{ __('admin.content_templates.button_edit') }}
                                    </a>
                                    @if(!$template->is_system)
                                        <form action="{{ route('admin.content-templates.delete', $template->id) }}" method="POST" class="inline" onsubmit="return confirm('{{ __('admin.content_templates.confirm_delete', ['name' => $template->name]) }}')">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">
                                                <i data-lucide="trash-2" class="h-3 w-3"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Pagination --}}
                @if($templates->hasPages())
                    <div class="border-t border-gray-200 px-6 py-3">
                        {{ $templates->withQueryString()->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection
