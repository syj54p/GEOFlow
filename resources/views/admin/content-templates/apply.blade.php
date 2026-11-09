@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8" data-content-template-apply>
        {{-- Page Header --}}
        <header class="mb-6 flex items-center gap-4">
            <a href="{{ route('admin.content-templates.index') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200 hover:bg-gray-50 hover:text-gray-800">
                <i data-lucide="arrow-left" class="h-5 w-5"></i>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-gray-900">应用模板: {{ $template->name }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ $template->description ?: '使用此模板生成 AI 优化内容' }}</p>
            </div>
        </header>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            {{-- Left: Input Form --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- Template Info --}}
                <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-{{ $template->type_color }}-100">
                                <i data-lucide="{{ $template->icon ?? 'file-text' }}" class="h-5 w-5 text-{{ $template->type_color }}-600"></i>
                            </div>
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900">{{ $template->name }}</h2>
                                <span class="inline-flex items-center rounded-full bg-{{ $template->type_color }}-100 px-2 py-0.5 text-xs font-medium text-{{ $template->type_color }}-800">{{ $template->type_label }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="px-6 py-5">
                        <p class="text-sm text-gray-600">{{ $template->description ?: '暂无描述' }}</p>
                        @if($template->usage_count > 0)
                            <div class="mt-3 flex items-center gap-4 text-xs text-gray-500">
                                <span>已使用 {{ $template->usage_count }} 次</span>
                                @if($template->success_rate > 0)
                                    <span>成功率 {{ $template->success_rate }}%</span>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Input Variables --}}
                <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">输入变量</h2>
                        <p class="mt-1 text-sm text-gray-500">填写 Prompt 模板所需的变量值</p>
                    </div>
                    <div class="space-y-4 px-6 py-5" id="variables-form">
                        @if(!empty($template->prompt_variables))
                            @foreach($template->prompt_variables as $varKey => $varDef)
                                <div>
                                    <label for="var-{{ $varKey }}" class="block text-sm font-medium text-gray-700">
                                        {{ $varDef['label'] ?? $varKey }}
                                        @if(!empty($varDef['required']))
                                            <span class="text-red-500">*</span>
                                        @endif
                                    </label>
                                    @if(($varDef['type'] ?? 'string') === 'text')
                                        <textarea name="variables[{{ $varKey }}]" id="var-{{ $varKey }}" rows="3" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm" placeholder="{{ $varDef['placeholder'] ?? '' }}" {{ !empty($varDef['required']) ? 'required' : '' }}>{{ $varDef['default'] ?? '' }}</textarea>
                                    @elseif(($varDef['type'] ?? 'string') === 'array')
                                        <input type="text" name="variables[{{ $varKey }}]" id="var-{{ $varKey }}" value="{{ is_array($varDef['default'] ?? null) ? implode(', ', $varDef['default']) : ($varDef['default'] ?? '') }}" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm" placeholder="多个值用逗号分隔" {{ !empty($varDef['required']) ? 'required' : '' }}>
                                    @else
                                        <input type="text" name="variables[{{ $varKey }}]" id="var-{{ $varKey }}" value="{{ $varDef['default'] ?? '' }}" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm" placeholder="{{ $varDef['placeholder'] ?? '' }}" {{ !empty($varDef['required']) ? 'required' : '' }}>
                                    @endif
                                    @if(!empty($varDef['description']))
                                        <p class="mt-1 text-xs text-gray-500">{{ $varDef['description'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <p class="text-sm text-gray-500">此模板没有定义变量</p>
                        @endif
                    </div>
                </div>

                {{-- Structure Suggestion --}}
                @if(!empty($structureSuggestion))
                <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">建议结构</h2>
                        <p class="mt-1 text-sm text-gray-500">根据模板定义的内容结构</p>
                    </div>
                    <div class="px-6 py-5">
                        <ol class="space-y-3">
                            @foreach($structureSuggestion as $index => $section)
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-semibold text-blue-800">{{ $index + 1 }}</span>
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $section['label'] }}</p>
                                        @if(!empty($section['description']))
                                            <p class="text-sm text-gray-600">{{ $section['description'] }}</p>
                                        @endif
                                        @if(!empty($section['requirements']))
                                            <ul class="mt-1 space-y-1">
                                                @foreach($section['requirements'] as $req)
                                                    <li class="text-xs text-gray-500">
                                                        • {{ $req['element'] }}: {{ $req['type'] }}
                                                        @if($req['min_items'] > 0)
                                                            (最少 {{ $req['min_items'] }} 个)
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
                @endif
            </div>

            {{-- Right: Actions --}}
            <div class="space-y-6">
                {{-- Render Prompt --}}
                <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="border-b border-gray-200 px-4 py-3">
                        <h3 class="text-sm font-semibold text-gray-900">{{ __('admin.content_templates.button_render_prompt') }}</h3>
                    </div>
                    <div class="px-4 py-4">
                        <button type="button" id="btn-render-prompt" class="w-full rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                            <i data-lucide="sparkles" class="mr-2 inline h-4 w-4"></i>
                            生成 Prompt
                        </button>
                        <p class="mt-2 text-xs text-gray-500">根据输入变量渲染最终 Prompt</p>
                    </div>
                </div>

                {{-- Validate Quality --}}
                <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="border-b border-gray-200 px-4 py-3">
                        <h3 class="text-sm font-semibold text-gray-900">{{ __('admin.content_templates.button_validate') }}</h3>
                    </div>
                    <div class="px-4 py-4">
                        <div class="space-y-3">
                            <textarea id="content-to-validate" rows="4" class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="粘贴要验证的内容..."></textarea>
                            <button type="button" id="btn-validate-quality" class="w-full rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100">
                                <i data-lucide="check-circle" class="mr-2 inline h-4 w-4"></i>
                                验证质量
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Quick Tips --}}
                <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="border-b border-gray-200 px-4 py-3">
                        <h3 class="text-sm font-semibold text-gray-900">使用提示</h3>
                    </div>
                    <div class="px-4 py-4">
                        <ul class="space-y-2 text-xs text-gray-600">
                            <li class="flex gap-2">
                                <i data-lucide="check" class="h-4 w-4 flex-shrink-0 text-green-500"></i>
                                <span>填写所有必填变量后再生成 Prompt</span>
                            </li>
                            <li class="flex gap-2">
                                <i data-lucide="check" class="h-4 w-4 flex-shrink-0 text-green-500"></i>
                                <span>使用生成的 Prompt 调用 AI 模型</span>
                            </li>
                            <li class="flex gap-2">
                                <i data-lucide="check" class="h-4 w-4 flex-shrink-0 text-green-500"></i>
                                <span>将 AI 输出粘贴到质量验证框检查</span>
                            </li>
                            <li class="flex gap-2">
                                <i data-lucide="check" class="h-4 w-4 flex-shrink-0 text-green-500"></i>
                                <span>达标后可直接应用到文章</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        {{-- Rendered Prompt Modal --}}
        <div id="prompt-modal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4" id="modal-title">生成的 Prompt</h3>
                        <pre id="prompt-output" class="bg-gray-50 rounded-lg p-4 text-sm text-gray-800 overflow-x-auto max-h-96"></pre>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button type="button" id="btn-copy-prompt" class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none sm:ml-3 sm:w-auto sm:text-sm">
                            复制
                        </button>
                        <button type="button" class="mt-3 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" onclick="document.getElementById('prompt-modal').classList.add('hidden')">
                            关闭
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Validation Result Modal --}}
        <div id="validation-modal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="validation-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4" id="validation-modal-title">质量验证结果</h3>
                        <div id="validation-result" class="space-y-4"></div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button type="button" class="w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none sm:w-auto sm:text-sm" onclick="document.getElementById('validation-modal').classList.add('hidden')">
                            关闭
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const templateId = {{ $template->id }};
            const renderUrl = '{{ route('admin.content-templates.render-prompt', $template->id) }}';
            const validateUrl = '{{ route('admin.content-templates.validate-quality', $template->id) }}';

            // Render Prompt
            document.getElementById('btn-render-prompt')?.addEventListener('click', async function() {
                const variables = {};
                document.querySelectorAll('#variables-form [name^="variables["]').forEach(function(input) {
                    const key = input.name.match(/variables\[(.+)\]/)[1];
                    variables[key] = input.value;
                });

                try {
                    const response = await fetch(renderUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ variables }),
                    });

                    const data = await response.json();
                    if (data.success) {
                        document.getElementById('prompt-output').textContent = data.data.prompt;
                        document.getElementById('prompt-modal').classList.remove('hidden');
                    } else {
                        alert('生成失败: ' + (data.message || '未知错误'));
                    }
                } catch (error) {
                    alert('请求失败: ' + error.message);
                }
            });

            // Copy Prompt
            document.getElementById('btn-copy-prompt')?.addEventListener('click', function() {
                const text = document.getElementById('prompt-output').textContent;
                navigator.clipboard.writeText(text).then(function() {
                    alert('已复制到剪贴板');
                });
            });

            // Validate Quality
            document.getElementById('btn-validate-quality')?.addEventListener('click', async function() {
                const content = document.getElementById('content-to-validate').value;
                if (!content.trim()) {
                    alert('请输入要验证的内容');
                    return;
                }

                try {
                    const response = await fetch(validateUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ content }),
                    });

                    const data = await response.json();
                    if (data.success) {
                        displayValidationResult(data.data);
                        document.getElementById('validation-modal').classList.remove('hidden');
                    } else {
                        alert('验证失败: ' + (data.message || '未知错误'));
                    }
                } catch (error) {
                    alert('请求失败: ' + error.message);
                }
            });

            function displayValidationResult(result) {
                const container = document.getElementById('validation-result');
                const scoreColor = result.passed ? 'text-green-600' : 'text-red-600';
                const scoreBg = result.passed ? 'bg-green-100' : 'bg-red-100';
                const scoreText = result.passed ? '通过' : '未通过';

                let html = `
                    <div class="flex items-center justify-between p-4 rounded-lg ${scoreBg}">
                        <div>
                            <p class="text-sm font-medium text-gray-700">综合评分</p>
                            <p class="text-2xl font-bold ${scoreColor}">${result.score} 分</p>
                        </div>
                        <span class="inline-flex items-center rounded-full ${scoreBg} px-3 py-1 text-sm font-semibold ${scoreColor}">
                            ${scoreText}
                        </span>
                    </div>
                `;

                if (result.details) {
                    html += '<div class="space-y-3">';
                    for (const [key, detail] of Object.entries(result.details)) {
                        const passed = detail.passed !== false;
                        const icon = passed ? 'check-circle' : 'x-circle';
                        const color = passed ? 'text-green-500' : 'text-red-500';

                        html += `
                            <div class="flex items-start gap-2 p-3 bg-gray-50 rounded-lg">
                                <i data-lucide="${icon}" class="h-5 w-5 ${color} flex-shrink-0 mt-0.5"></i>
                                <div class="flex-1">
                                    <p class="text-sm font-medium text-gray-900">${key}</p>
                                    ${detail.suggestion ? `<p class="text-xs text-gray-600 mt-1">${detail.suggestion}</p>` : ''}
                                </div>
                            </div>
                        `;
                    }
                    html += '</div>';
                }

                container.innerHTML = html;

                // Re-initialize Lucide icons
                if (window.lucide) {
                    lucide.createIcons();
                }
            }
        });
    </script>
    @endpush
@endsection
