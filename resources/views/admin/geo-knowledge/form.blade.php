@extends('admin.layouts.app')

@section('title', $knowledge ? __('admin.geo_knowledge_base.modal.edit_title') : __('admin.geo_knowledge_base.modal.create_title'))

@section('content')
<div class="px-4 sm:px-6 lg:px-8 py-6">
    {{-- Page Header --}}
    <div class="mb-6">
        <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
            <a href="{{ route('admin.geo-knowledge.index') }}" class="hover:text-blue-600">{{ __('admin.geo_knowledge_base.heading') }}</a>
            <span>/</span>
            <span>{{ $knowledge ? __('admin.geo_knowledge_base.edit') : __('admin.geo_knowledge_base.create') }}</span>
        </div>
        <h1 class="text-2xl font-bold text-gray-900">
            {{ $knowledge ? __('admin.geo_knowledge_base.modal.edit_title') : __('admin.geo_knowledge_base.modal.create_title') }}
        </h1>
    </div>

    <form action="{{ $knowledge ? route('admin.geo-knowledge.update', $knowledge->id) : route('admin.geo-knowledge.store') }}"
        method="POST" class="space-y-6">
        @csrf
        @if($knowledge)
            @method('PUT')
        @endif

        {{-- Basic Info --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('admin.geo_knowledge_base.field.title') }}</h2>

            <div class="space-y-4">
                <div>
                    <label for="title" class="block text-sm font-medium text-gray-700 mb-1">
                        {{ __('admin.geo_knowledge_base.field.title') }}
                    </label>
                    <input type="text" name="title" id="title" value="{{ old('title', $knowledge->title ?? '') }}"
                        placeholder="{{ __('admin.geo_knowledge_base.placeholder.title') }}"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm @error('title') border-red-300 @enderror"
                        required>
                    @error('title')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="category" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ __('admin.geo_knowledge_base.field.category') }}
                        </label>
                        <select name="category" id="category"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm @error('category') border-red-300 @enderror"
                            required>
                            @foreach($categories as $key => $label)
                                <option value="{{ $key }}" {{ old('category', $knowledge->category ?? '') === $key ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        @error('category')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="source_type" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ __('admin.geo_knowledge_base.field.source_type') }}
                        </label>
                        <select name="source_type" id="source_type"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm @error('source_type') border-red-300 @enderror"
                            required>
                            @foreach($sourceTypes as $key => $label)
                                <option value="{{ $key }}" {{ old('source_type', $knowledge->source_type ?? 'manual') === $key ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        @error('source_type')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="confidence" class="block text-sm font-medium text-gray-700 mb-1">
                        {{ __('admin.geo_knowledge_base.field.confidence') }}
                        <span class="text-gray-400 font-normal">— {{ __('admin.geo_knowledge_base.help.confidence') }}</span>
                    </label>
                    <div class="flex items-center gap-4">
                        <input type="range" name="confidence" id="confidence" min="0" max="100"
                            value="{{ old('confidence', $knowledge->confidence ?? 80) }}"
                            class="flex-1 h-2 bg-gray-200 rounded-lg appearance-none cursor-pointer"
                            oninput="document.getElementById('confidence-value').textContent = this.value + '%'">
                        <span id="confidence-value" class="text-sm font-medium text-gray-700 w-12 text-right">
                            {{ old('confidence', $knowledge->confidence ?? 80) }}%
                        </span>
                    </div>
                    @error('confidence')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Content --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('admin.geo_knowledge_base.field.content') }}</h2>

            <div>
                <label for="content" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ __('admin.geo_knowledge_base.field.content') }}
                </label>
                <textarea name="content" id="content" rows="8"
                    placeholder="{{ __('admin.geo_knowledge_base.placeholder.content') }}"
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm font-mono @error('content') border-red-300 @enderror"
                    required>{{ old('content', $knowledge->content ?? '') }}</textarea>
                @error('content')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Tags and Keywords --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('admin.geo_knowledge_base.field.tags') }}</h2>

            <div class="space-y-4">
                <div>
                    <label for="tags" class="block text-sm font-medium text-gray-700 mb-1">
                        {{ __('admin.geo_knowledge_base.field.tags') }}
                        <span class="text-gray-400 font-normal">— {{ __('admin.geo_knowledge_base.help.tags') }}</span>
                    </label>
                    <input type="text" name="tags" id="tags" value="{{ old('tags', $knowledge->tags ?? '') }}"
                        placeholder="{{ __('admin.geo_knowledge_base.placeholder.tags') }}"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                </div>

                <div>
                    <label for="related_keywords" class="block text-sm font-medium text-gray-700 mb-1">
                        {{ __('admin.geo_knowledge_base.field.related_keywords') }}
                    </label>
                    <input type="text" name="related_keywords" id="related_keywords"
                        value="{{ old('related_keywords', $knowledge->related_keywords ?? '') }}"
                        placeholder="{{ __('admin.geo_knowledge_base.placeholder.related_keywords') }}"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                </div>
            </div>
        </div>

        {{-- Source URL --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('admin.geo_knowledge_base.field.source_url') }}</h2>

            <div>
                <label for="source_url" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ __('admin.geo_knowledge_base.field.source_url') }}
                </label>
                <input type="url" name="source_url" id="source_url"
                    value="{{ old('source_url', $knowledge->source_url ?? '') }}"
                    placeholder="{{ __('admin.geo_knowledge_base.placeholder.source_url') }}"
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                @error('source_url')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Status --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <div class="flex items-center">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" id="is_active" value="1"
                    {{ old('is_active', $knowledge->is_active ?? true) ? 'checked' : '' }}
                    class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                <label for="is_active" class="ml-2 text-sm font-medium text-gray-700">
                    {{ __('admin.geo_knowledge_base.enabled' ?? '启用此知识条目') }}
                </label>
            </div>
        </div>

        {{-- Actions --}}
        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('admin.geo-knowledge.index') }}"
                class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                {{ __('admin.geo_knowledge_base.cancel' ?? '取消') }}
            </a>
            <button type="submit"
                class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                <svg class="h-4 w-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                {{ $knowledge ? __('admin.geo_knowledge_base.save' ?? '保存修改') : __('admin.geo_knowledge_base.create' ?? '创建') }}
            </button>
        </div>
    </form>
</div>
@endsection
