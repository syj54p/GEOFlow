@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8" data-citation-verification-show>
        {{-- Page Header --}}
        <header class="mb-6 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.citation-verifications.index', $verification->article_id) }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200 hover:bg-gray-50 hover:text-gray-800">
                    <i data-lucide="arrow-left" class="h-5 w-5"></i>
                </a>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">引用验证详情</h1>
                    <p class="mt-1 text-sm text-gray-600">查看引用的详细验证信息</p>
                </div>
            </div>
            <div class="flex gap-2">
                @if($verification->verification_status === 'pending' || $verification->verification_status === 'failed')
                    <button type="button" id="btn-verify" class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700">
                        <i data-lucide="check-circle" class="mr-2 h-4 w-4"></i>
                        执行验证
                    </button>
                @endif
                @if($verification->verification_status === 'failed')
                    <button type="button" id="btn-retry" class="inline-flex items-center rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-2 text-sm font-semibold text-yellow-700 hover:bg-yellow-100">
                        <i data-lucide="refresh-cw" class="mr-2 h-4 w-4"></i>
                        重新验证
                    </button>
                @endif
            </div>
        </header>

        {{-- Verification Info --}}
        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">验证状态</p>
                <p class="mt-1">
                    <span class="inline-flex items-center rounded-full bg-{{ $verification->status_color }}-100 px-2.5 py-0.5 text-sm font-medium text-{{ $verification->status_color }}-800">
                        {{ $verification->status_label }}
                    </span>
                </p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">验证结果</p>
                <p class="mt-1">
                    @if($verification->verification_result)
                        <span class="inline-flex items-center rounded-full bg-{{ $verification->result_color }}-100 px-2.5 py-0.5 text-sm font-medium text-{{ $verification->result_color }}-800">
                            {{ $verification->result_label }}
                        </span>
                    @else
                        <span class="text-sm text-gray-500">未验证</span>
                    @endif
                </p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">验证评分</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">
                    {{ $verification->verification_score !== null ? $verification->verification_score : '-' }}
                </p>
            </div>
        </div>

        {{-- Citation Details --}}
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">引用信息</h2>
            </div>
            <div class="space-y-4 px-6 py-5">
                <div>
                    <label class="text-sm font-medium text-gray-500">引用 URL</label>
                    <p class="mt-1 text-sm text-gray-900 break-all">
                        <a href="{{ $verification->citation_url }}" target="_blank" class="text-blue-600 hover:text-blue-800">
                            {{ $verification->citation_url }}
                        </a>
                    </p>
                </div>
                @if($verification->citation_title)
                    <div>
                        <label class="text-sm font-medium text-gray-500">引用标题</label>
                        <p class="mt-1 text-sm text-gray-900">{{ $verification->citation_title }}</p>
                    </div>
                @endif
                <div>
                    <label class="text-sm font-medium text-gray-500">引用类型</label>
                    <p class="mt-1">
                        <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-0.5 text-sm font-medium text-blue-800">
                            {{ $verification->type_label }}
                        </span>
                    </p>
                </div>
                @if($verification->citation_context)
                    <div>
                        <label class="text-sm font-medium text-gray-500">引用上下文</label>
                        <div class="mt-1 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">
                            {{ $verification->citation_context }}
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Verification Feedback --}}
        @if($verification->verification_feedback)
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">验证反馈</h2>
            </div>
            <div class="px-6 py-5">
                <div class="rounded-lg bg-{{ $verification->result_color }}-50 p-4 text-sm text-{{ $verification->result_color }}-900">
                    {{ $verification->verification_feedback }}
                </div>
            </div>
        </div>
        @endif

        {{-- Verification Details (JSON) --}}
        @if(!empty($verification->verification_details))
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">验证详情</h2>
            </div>
            <div class="px-6 py-5">
                <pre class="overflow-x-auto rounded-lg bg-gray-50 p-4 text-sm text-gray-800"><code>{{ json_encode($verification->verification_details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</code></pre>
            </div>
        </div>
        @endif

        {{-- Error Message --}}
        @if($verification->error_message)
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-red-900">错误信息</h2>
            </div>
            <div class="px-6 py-5">
                <div class="rounded-lg bg-red-50 p-4 text-sm text-red-800">
                    {{ $verification->error_message }}
                </div>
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
                        <dt class="text-sm font-medium text-gray-500">LLM 模型</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $verification->llm_model ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">重试次数</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $verification->retry_count }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">验证时间</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $verification->verified_at?->format('Y-m-d H:i:s') ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">创建时间</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $verification->created_at->format('Y-m-d H:i:s') }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const verificationId = {{ $verification->id }};
            const verifyUrl = '{{ route('admin.citation-verifications.verify', $verification->id) }}';
            const retryUrl = '{{ route('admin.citation-verifications.retry', $verification->id) }}';

            document.getElementById('btn-verify')?.addEventListener('click', async function() {
                if (!confirm('确定要执行验证吗？')) return;

                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '<i data-lucide="loader" class="mr-2 h-4 w-4 animate-spin"></i>验证中...';

                try {
                    const response = await fetch(verifyUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                    });

                    const data = await response.json();
                    if (data.success) {
                        alert('验证完成：' + data.data.result + ' (评分：' + data.data.score + ')');
                        location.reload();
                    } else {
                        alert('验证失败：' + data.message);
                        btn.disabled = false;
                        btn.innerHTML = '<i data-lucide="check-circle" class="mr-2 h-4 w-4"></i>执行验证';
                    }
                } catch (error) {
                    alert('请求失败：' + error.message);
                    btn.disabled = false;
                    btn.innerHTML = '<i data-lucide="check-circle" class="mr-2 h-4 w-4"></i>执行验证';
                }
            });

            document.getElementById('btn-retry')?.addEventListener('click', async function() {
                if (!confirm('确定要重新验证吗？')) return;

                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '<i data-lucide="loader" class="mr-2 h-4 w-4 animate-spin"></i>重试中...';

                try {
                    const response = await fetch(retryUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                    });

                    const data = await response.json();
                    if (data.success) {
                        alert('重新验证完成');
                        location.reload();
                    } else {
                        alert('重试失败：' + data.message);
                        btn.disabled = false;
                        btn.innerHTML = '<i data-lucide="refresh-cw" class="mr-2 h-4 w-4"></i>重新验证';
                    }
                } catch (error) {
                    alert('请求失败：' + error.message);
                    btn.disabled = false;
                    btn.innerHTML = '<i data-lucide="refresh-cw" class="mr-2 h-4 w-4"></i>重新验证';
                }
            });
        });
    </script>
    @endpush
@endsection
