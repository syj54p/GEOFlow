@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8" data-content-template-form>
        {{-- Page Header --}}
        <header class="mb-6">
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.content-templates.index') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200 hover:bg-gray-50 hover:text-gray-800">
                    <i data-lucide="arrow-left" class="h-5 w-5"></i>
                </a>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        {{ $template ? __('admin.content_templates.button_edit') : __('admin.content_templates.create') }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-600">{{ __('admin.content_templates.subtitle') }}</p>
                </div>
            </div>
        </header>

        {{-- Form --}}
        <form action="{{ $template ? route('admin.content-templates.update', $template->id) : route('admin.content-templates.store') }}" method="POST" class="space-y-6">
            @csrf
            @if($template)
                @method('PUT')
            @endif

            {{-- Basic Info --}}
            <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">基本信息</h2>
                </div>
                <div class="space-y-4 px-6 py-5">
                    {{-- Name --}}
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-700">{{ __('admin.content_templates.field_name') }}</label>
                        <input type="text" name="name" id="name" value="{{ old('name', $template->name ?? '') }}" required class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm" placeholder="{{ __('admin.content_templates.placeholder_name') }}">
                        @error('name')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Type --}}
                    <div>
                        <label for="type" class="block text-sm font-medium text-gray-700">{{ __('admin.content_templates.field_type') }}</label>
                        <select name="type" id="type" required class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                            <option value="">{{ __('admin.content_templates.type_filter') }}</option>
                            @foreach($types as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}" {{ old('type', $template->type ?? '') === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                        @error('type')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Description --}}
                    <div>
                        <label for="description" class="block text-sm font-medium text-gray-700">{{ __('admin.content_templates.field_description') }}</label>
                        <textarea name="description" id="description" rows="3" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm" placeholder="{{ __('admin.content_templates.placeholder_description') }}">{{ old('description', $template->description ?? '') }}</textarea>
                        @error('description')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Icon --}}
                    <div>
                        <label for="icon" class="block text-sm font-medium text-gray-700">{{ __('admin.content_templates.field_icon') }}</label>
                        <input type="text" name="icon" id="icon" value="{{ old('icon', $template->icon ?? 'file-text') }}" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm" placeholder="lucide icon name">
                        <p class="mt-1 text-xs text-gray-500">使用 Lucide 图标名称，如: file-text, book, check-circle</p>
                        @error('icon')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Sort Order --}}
                    <div>
                        <label for="sort_order" class="block text-sm font-medium text-gray-700">{{ __('admin.content_templates.field_sort_order') }}</label>
                        <input type="number" name="sort_order" id="sort_order" value="{{ old('sort_order', $template->sort_order ?? 0) }}" min="0" class="mt-1 block w-32 rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                        @error('sort_order')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Status --}}
            <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">状态设置</h2>
                </div>
                <div class="space-y-4 px-6 py-5">
                    {{-- Is Active --}}
                    <div class="flex items-center">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', $template->is_active ?? true) ? 'checked' : '' }} class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <label for="is_active" class="ml-2 block text-sm text-gray-700">{{ __('admin.content_templates.field_is_active') }}</label>
                    </div>

                    {{-- Is System --}}
                    @if(!$template || !$template->is_system)
                    <div class="flex items-center">
                        <input type="hidden" name="is_system" value="0">
                        <input type="checkbox" name="is_system" id="is_system" value="1" {{ old('is_system', $template->is_system ?? false) ? 'checked' : '' }} class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <label for="is_system" class="ml-2 block text-sm text-gray-700">{{ __('admin.content_templates.field_is_system') }}</label>
                        <p class="ml-2 text-xs text-gray-500">(系统模板不可删除)</p>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Structure (JSON) --}}
            <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">{{ __('admin.content_templates.field_structure') }}</h2>
                    <p class="mt-1 text-sm text-gray-500">定义模板的章节结构（JSON 格式）</p>
                </div>
                <div class="px-6 py-5">
                    <textarea name="structure" id="structure" rows="10" class="block w-full rounded-lg border-gray-300 font-mono text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder='{"introduction": {"label": "引言", "type": "text", "min_words": 100}}'>{{ old('structure', $template ? json_encode($template->structure, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea>
                    @error('structure')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Quality Criteria (JSON) --}}
            <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">{{ __('admin.content_templates.field_quality_criteria') }}</h2>
                    <p class="mt-1 text-sm text-gray-500">定义内容质量检查标准（JSON 格式）</p>
                </div>
                <div class="px-6 py-5">
                    <textarea name="quality_criteria" id="quality_criteria" rows="8" class="block w-full rounded-lg border-gray-300 font-mono text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder='{"min_word_count": 800, "required_elements": ["tables", "lists"]}'>{{ old('quality_criteria', $template ? json_encode($template->quality_criteria, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea>
                    @error('quality_criteria')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Prompt Template --}}
            <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">{{ __('admin.content_templates.field_prompt_template') }}</h2>
                    <p class="mt-1 text-sm text-gray-500">AI 生成内容时使用的 Prompt 模板，使用 {'{{'}}变量名{{'}}'} 作为占位符</p>
                </div>
                <div class="px-6 py-5">
                    <textarea name="prompt_template" id="prompt_template" rows="12" class="block w-full rounded-lg border-gray-300 font-mono text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="请为以下关键词生成一篇@{{content_type}}类型的文章：&#10;&#10;关键词：@{{keywords}}&#10;目标受众：@{{audience}}">{{ old('prompt_template', $template->prompt_template ?? '') }}</textarea>
                    @error('prompt_template')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Prompt Variables (JSON) --}}
            <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Prompt 变量定义</h2>
                    <p class="mt-1 text-sm text-gray-500">定义 Prompt 中使用的变量及其默认值（JSON 格式）</p>
                </div>
                <div class="px-6 py-5">
                    <textarea name="prompt_variables" id="prompt_variables" rows="8" class="block w-full rounded-lg border-gray-300 font-mono text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder='{"keywords": {"type": "string", "required": true, "description": "目标关键词"}, "content_type": {"type": "string", "default": "product_review"}}'>{{ old('prompt_variables', $template ? json_encode($template->prompt_variables, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea>
                    @error('prompt_variables')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- GEO Optimization Rules (JSON) --}}
            <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">GEO 优化规则</h2>
                    <p class="mt-1 text-sm text-gray-500">定义 GEO 优化相关规则（JSON 格式）</p>
                </div>
                <div class="px-6 py-5">
                    <textarea name="geo_optimization_rules" id="geo_optimization_rules" rows="6" class="block w-full rounded-lg border-gray-300 font-mono text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder='{"target_ai_platforms": ["chatgpt", "perplexity"], "citation_style": "academic"}'>{{ old('geo_optimization_rules', $template ? json_encode($template->geo_optimization_rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea>
                    @error('geo_optimization_rules')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Submit Buttons --}}
            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('admin.content-templates.index') }}" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50">
                    取消
                </a>
                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                    {{ $template ? '保存修改' : '创建模板' }}
                </button>
            </div>
        </form>
    </div>
@endsection
