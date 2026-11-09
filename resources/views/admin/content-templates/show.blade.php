@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8" data-content-template-show>
        {{-- Page Header --}}
        <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.content-templates.index') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200 hover:bg-gray-50 hover:text-gray-800">
                    <i data-lucide="arrow-left" class="h-5 w-5"></i>
                </a>
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-2xl font-bold text-gray-900">{{ $template->name }}</h1>
                        @if($template->is_system)
                            <span class="inline-flex items-center rounded-full bg-purple-100 px-2.5 py-0.5 text-xs font-medium text-purple-800">系统内置</span>
                        @endif
                        @if($template->is_active)
                            <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800">启用中</span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-600">已禁用</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-gray-600">{{ $template->description ?: '暂无描述' }}</p>
                </div>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('admin.content-templates.apply', $template->id) }}" class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700">
                    <i data-lucide="play" class="mr-2 h-4 w-4"></i>
                    {{ __('admin.content_templates.button_apply') }}
                </a>
                <a href="{{ route('admin.content-templates.edit', $template->id) }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50">
                    <i data-lucide="edit" class="mr-2 h-4 w-4"></i>
                    {{ __('admin.content_templates.button_edit') }}
                </a>
            </div>
        </header>

        {{-- Stats --}}
        <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">模板类型</p>
                <p class="mt-1 text-lg font-semibold text-gray-900">
                    <span class="inline-flex items-center rounded-full bg-{{ $template->type_color }}-100 px-2.5 py-0.5 text-sm font-medium text-{{ $template->type_color }}-800">
                        {{ $template->type_label }}
                    </span>
                </p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">{{ __('admin.content_templates.field_usage_count') }}</p>
                <p class="mt-1 text-lg font-semibold text-gray-900">{{ $template->usage_count }} 次</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">{{ __('admin.content_templates.field_success_rate') }}</p>
                <p class="mt-1 text-lg font-semibold text-gray-900">{{ $template->success_rate }}%</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">{{ __('admin.content_templates.field_last_used') }}</p>
                <p class="mt-1 text-lg font-semibold text-gray-900">{{ $template->last_used_at ? $template->last_used_at->diffForHumans() : '从未使用' }}</p>
            </div>
        </div>

        {{-- Structure --}}
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('admin.content_templates.field_structure') }}</h2>
            </div>
            <div class="px-6 py-5">
                @if(!empty($template->structure))
                    <div class="space-y-4">
                        @foreach($template->structure as $sectionKey => $section)
                            <div class="rounded-lg border border-gray-200 p-4">
                                <div class="flex items-center justify-between">
                                    <h3 class="font-medium text-gray-900">{{ $section['label'] ?? $sectionKey }}</h3>
                                    <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ $section['type'] ?? 'text' }}</span>
                                </div>
                                @if(!empty($section['description']))
                                    <p class="mt-1 text-sm text-gray-600">{{ $section['description'] }}</p>
                                @endif
                                @if(!empty($section['elements']))
                                    <div class="mt-3 space-y-2">
                                        @foreach($section['elements'] as $elementKey => $element)
                                            <div class="flex items-center gap-2 text-sm">
                                                <span class="text-gray-500">{{ $element['label'] ?? $elementKey }}:</span>
                                                <span class="text-gray-700">{{ $element['type'] ?? 'text' }}</span>
                                                @if(isset($element['min_count']))
                                                    <span class="text-xs text-gray-400">(最少 {{ $element['min_count'] }} 个)</span>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-gray-500">未定义结构</p>
                @endif
            </div>
        </div>

        {{-- Quality Criteria --}}
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('admin.content_templates.field_quality_criteria') }}</h2>
            </div>
            <div class="px-6 py-5">
                @if(!empty($template->quality_criteria))
                    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @if(isset($template->quality_criteria['min_word_count']))
                            <div>
                                <dt class="text-sm font-medium text-gray-500">最小字数</dt>
                                <dd class="mt-1 text-sm text-gray-900">{{ $template->quality_criteria['min_word_count'] }} 字</dd>
                            </div>
                        @endif
                        @if(isset($template->quality_criteria['heading_structure']))
                            <div>
                                <dt class="text-sm font-medium text-gray-500">标题结构</dt>
                                <dd class="mt-1 text-sm text-gray-900">
                                    @if(isset($template->quality_criteria['heading_structure']['min_h2']))
                                        最少 {{ $template->quality_criteria['heading_structure']['min_h2'] }} 个 H2
                                    @endif
                                </dd>
                            </div>
                        @endif
                        @if(isset($template->quality_criteria['required_elements']))
                            <div class="sm:col-span-2">
                                <dt class="text-sm font-medium text-gray-500">必需元素</dt>
                                <dd class="mt-1 flex flex-wrap gap-2">
                                    @foreach($template->quality_criteria['required_elements'] as $element)
                                        <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-medium text-blue-800">{{ $element }}</span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                    </dl>
                @else
                    <p class="text-sm text-gray-500">未定义质量标准</p>
                @endif
            </div>
        </div>

        {{-- Prompt Template --}}
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('admin.content_templates.field_prompt_template') }}</h2>
            </div>
            <div class="px-6 py-5">
                @if($template->prompt_template)
                    <pre class="overflow-x-auto rounded-lg bg-gray-50 p-4 text-sm text-gray-800"><code>{{ $template->prompt_template }}</code></pre>
                @else
                    <p class="text-sm text-gray-500">未定义 Prompt 模板</p>
                @endif
            </div>
        </div>

        {{-- Prompt Variables --}}
        @if(!empty($template->prompt_variables))
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Prompt 变量</h2>
            </div>
            <div class="px-6 py-5">
                <div class="overflow-hidden ring-1 ring-gray-200 sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">变量名</th>
                                <th class="px-4 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">类型</th>
                                <th class="px-4 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">必填</th>
                                <th class="px-4 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">默认值</th>
                                <th class="px-4 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">描述</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($template->prompt_variables as $varKey => $varDef)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-2 text-sm font-medium text-gray-900">{{ $varKey }}</td>
                                    <td class="whitespace-nowrap px-4 py-2 text-sm text-gray-500">{{ $varDef['type'] ?? 'string' }}</td>
                                    <td class="whitespace-nowrap px-4 py-2 text-sm">
                                        @if(!empty($varDef['required']))
                                            <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">是</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">否</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2 text-sm text-gray-500">{{ $varDef['default'] ?? '-' }}</td>
                                    <td class="px-4 py-2 text-sm text-gray-500">{{ $varDef['description'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif

        {{-- GEO Optimization Rules --}}
        @if(!empty($template->geo_optimization_rules))
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">GEO 优化规则</h2>
            </div>
            <div class="px-6 py-5">
                <pre class="overflow-x-auto rounded-lg bg-gray-50 p-4 text-sm text-gray-800"><code>{{ json_encode($template->geo_optimization_rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</code></pre>
            </div>
        </div>
        @endif

        {{-- Metadata --}}
        <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">元数据</h2>
            </div>
            <div class="px-6 py-5">
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-sm font-medium text-gray-500">创建时间</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $template->created_at?->format('Y-m-d H:i:s') ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">更新时间</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $template->updated_at?->format('Y-m-d H:i:s') ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">排序权重</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $template->sort_order }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
@endsection
