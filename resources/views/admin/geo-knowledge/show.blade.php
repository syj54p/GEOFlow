@extends('admin.layouts.app')

@section('title', $knowledge->title)

@section('content')
<div class="px-4 sm:px-6 lg:px-8 py-6">
    {{-- Breadcrumb --}}
    <div class="mb-6">
        <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
            <a href="{{ route('admin.geo-knowledge.index') }}" class="hover:text-blue-600">{{ __('admin.geo_knowledge_base.heading') }}</a>
            <span>/</span>
            <span>{{ Str::limit($knowledge->title, 30) }}</span>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Title and Meta --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                <div class="flex items-start justify-between">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">{{ $knowledge->title }}</h1>
                        <div class="flex items-center gap-3 mt-2">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                {{ $knowledge->category_label }}
                            </span>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">
                                {{ $knowledge->source_type_label }}
                            </span>
                            @if($knowledge->is_active)
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                    {{ __('admin.geo_knowledge_base.status_active' ?? '已启用') }}
                                </span>
                            @else
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                    {{ __('admin.geo_knowledge_base.status_inactive' ?? '已停用') }}
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.geo-knowledge.edit', $knowledge->id) }}"
                            class="inline-flex items-center px-3 py-1.5 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                            <svg class="h-4 w-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            {{ __('admin.geo_knowledge_base.edit') }}
                        </a>
                        <form action="{{ route('admin.geo-knowledge.delete', $knowledge->id) }}" method="POST"
                            onsubmit="return confirm('{{ __('admin.geo_knowledge_base.confirm_delete') }}')">
                            @csrf
                            <button type="submit"
                                class="inline-flex items-center px-3 py-1.5 border border-red-300 text-sm font-medium rounded-md text-red-700 bg-white hover:bg-red-50">
                                <svg class="h-4 w-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                                {{ __('admin.geo_knowledge_base.delete') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Content --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('admin.geo_knowledge_base.content') }}</h2>
                <div class="prose prose-sm max-w-none text-gray-700 whitespace-pre-wrap">{{ $knowledge->content }}</div>
            </div>

            {{-- Tags --}}
            @if($knowledge->tags)
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('admin.geo_knowledge_base.tags') }}</h2>
                    <div class="flex flex-wrap gap-2">
                        @foreach($knowledge->tags_array as $tag)
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-800">
                                {{ $tag }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Related Keywords --}}
            @if($knowledge->related_keywords)
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('admin.geo_knowledge_base.field.related_keywords') }}</h2>
                    <div class="flex flex-wrap gap-2">
                        @foreach($knowledge->related_keywords_array as $keyword)
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800">
                                {{ $keyword }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Confidence Score --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                <h3 class="text-sm font-medium text-gray-500 mb-3">{{ __('admin.geo_knowledge_base.confidence') }}</h3>
                <div class="flex items-center gap-3">
                    <div class="flex-1">
                        <div class="w-full bg-gray-200 rounded-full h-3">
                            <div class="h-3 rounded-full {{ $knowledge->confidence >= 80 ? 'bg-green-500' : ($knowledge->confidence >= 60 ? 'bg-yellow-500' : 'bg-red-500') }}"
                                style="width: {{ $knowledge->confidence }}%"></div>
                        </div>
                    </div>
                    <span class="text-2xl font-bold text-gray-900">{{ $knowledge->confidence }}%</span>
                </div>
            </div>

            {{-- Usage Stats --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                <h3 class="text-sm font-medium text-gray-500 mb-3">{{ __('admin.geo_knowledge_base.usage_count') }}</h3>
                <p class="text-3xl font-bold text-gray-900">{{ $knowledge->usage_count }}</p>
                @if($knowledge->last_used_at)
                    <p class="text-sm text-gray-500 mt-1">
                        {{ __('admin.geo_knowledge_base.last_used' ?? '最近使用') }}: {{ $knowledge->last_used_at->diffForHumans() }}
                    </p>
                @else
                    <p class="text-sm text-gray-500 mt-1">{{ __('admin.geo_knowledge_base.never_used' ?? '尚未被引用') }}</p>
                @endif
            </div>

            {{-- Source URL --}}
            @if($knowledge->source_url)
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h3 class="text-sm font-medium text-gray-500 mb-3">{{ __('admin.geo_knowledge_base.field.source_url') }}</h3>
                    <a href="{{ $knowledge->source_url }}" target="_blank" rel="noopener noreferrer"
                        class="text-sm text-blue-600 hover:text-blue-800 break-all">
                        {{ $knowledge->source_url }}
                    </a>
                </div>
            @endif

            {{-- Metadata --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                <h3 class="text-sm font-medium text-gray-500 mb-3">{{ __('admin.geo_knowledge_base.metadata' ?? '元数据') }}</h3>
                <dl class="space-y-2">
                    <div class="flex justify-between">
                        <dt class="text-sm text-gray-500">{{ __('admin.geo_knowledge_base.created_at') }}</dt>
                        <dd class="text-sm text-gray-900">{{ $knowledge->created_at->format('Y-m-d H:i') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-sm text-gray-500">{{ __('admin.geo_knowledge_base.updated_at') }}</dt>
                        <dd class="text-sm text-gray-900">{{ $knowledge->updated_at->format('Y-m-d H:i') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-sm text-gray-500">ID</dt>
                        <dd class="text-sm text-gray-900">#{{ $knowledge->id }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
</div>
@endsection
