@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-citation-verifications-index>
        {{-- Page Header --}}
        <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.articles.edit', $articleId) }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200 hover:bg-gray-50 hover:text-gray-800">
                    <i data-lucide="arrow-left" class="h-5 w-5"></i>
                </a>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">引用验证</h1>
                    <p class="mt-1 text-sm text-gray-600">验证文章引用的准确性和完整性</p>
                </div>
            </div>
            <div class="flex gap-2">
                <button type="button" id="btn-create-tasks" class="inline-flex items-center rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100">
                    <i data-lucide="plus" class="mr-2 h-4 w-4"></i>
                    创建验证任务
                </button>
                <button type="button" id="btn-verify-all" class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700">
                    <i data-lucide="play" class="mr-2 h-4 w-4"></i>
                    批量验证
                </button>
            </div>
        </header>

        {{-- Stats Cards --}}
        <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-7">
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">总计</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $stats['total'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">待验证</p>
                <p class="mt-1 text-2xl font-bold text-gray-600">{{ $stats['pending'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">验证中</p>
                <p class="mt-1 text-2xl font-bold text-blue-600">{{ $stats['processing'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">已验证</p>
                <p class="mt-1 text-2xl font-bold text-green-600">{{ $stats['completed'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">准确</p>
                <p class="mt-1 text-2xl font-bold text-green-600">{{ $stats['accurate'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">不准确</p>
                <p class="mt-1 text-2xl font-bold text-red-600">{{ $stats['inaccurate'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">平均评分</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($stats['average_score'], 0) }}</p>
            </div>
        </div>

        {{-- Filters --}}
        <div class="mb-4 flex flex-wrap gap-2">
            <a href="{{ route('admin.citation-verifications.index', $articleId) }}" class="inline-flex items-center rounded-full px-3 py-1 text-sm font-medium {{ !$currentStatus && !$currentResult ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                全部
            </a>
            @foreach($statuses as $statusKey => $statusLabel)
                <a href="{{ route('admin.citation-verifications.index', [$articleId, 'status' => $statusKey]) }}" class="inline-flex items-center rounded-full px-3 py-1 text-sm font-medium {{ $currentStatus === $statusKey ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                    {{ $statusLabel }}
                </a>
            @endforeach
        </div>

        {{-- Verification List --}}
        <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            @if($verifications->isEmpty())
                <div class="px-6 py-12 text-center">
                    <i data-lucide="link-2" class="mx-auto h-12 w-12 text-gray-400"></i>
                    <h3 class="mt-4 text-lg font-medium text-gray-900">暂无验证记录</h3>
                    <p class="mt-2 text-sm text-gray-600">点击"创建验证任务"开始验证文章中的引用</p>
                </div>
            @else
                <ul role="list" class="divide-y divide-gray-200">
                    @foreach($verifications as $verification)
                        <li class="px-6 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('admin.citation-verifications.show', $verification->id) }}" class="truncate text-sm font-semibold text-blue-600 hover:text-blue-800">
                                            {{ $verification->citation_title ?: Str::limit($verification->citation_url, 60) }}
                                        </a>
                                        <span class="inline-flex items-center rounded-full bg-{{ $verification->status_color }}-100 px-2 py-0.5 text-xs font-medium text-{{ $verification->status_color }}-800">
                                            {{ $verification->status_label }}
                                        </span>
                                        @if($verification->verification_result)
                                            <span class="inline-flex items-center rounded-full bg-{{ $verification->result_color }}-100 px-2 py-0.5 text-xs font-medium text-{{ $verification->result_color }}-800">
                                                {{ $verification->result_label }}
                                            </span>
                                        @endif
                                    </div>
                                    <p class="mt-1 truncate text-xs text-gray-500">{{ $verification->citation_url }}</p>
                                    <div class="mt-1 flex items-center gap-4 text-xs text-gray-500">
                                        <span>{{ $verification->type_label }}</span>
                                        @if($verification->verification_score !== null)
                                            <span>评分：{{ $verification->verification_score }}</span>
                                        @endif
                                        @if($verification->verified_at)
                                            <span>验证于：{{ $verification->verified_at->diffForHumans() }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if($verification->verification_status === 'pending' || $verification->verification_status === 'failed')
                                        <button type="button" class="verify-btn inline-flex items-center rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100" data-id="{{ $verification->id }}">
                                            <i data-lucide="check-circle" class="mr-1 h-3 w-3"></i>
                                            验证
                                        </button>
                                    @endif
                                    @if($verification->verification_status === 'failed')
                                        <button type="button" class="retry-btn inline-flex items-center rounded-lg border border-yellow-200 bg-yellow-50 px-3 py-1.5 text-xs font-semibold text-yellow-700 hover:bg-yellow-100" data-id="{{ $verification->id }}">
                                            <i data-lucide="refresh-cw" class="mr-1 h-3 w-3"></i>
                                            重试
                                        </button>
                                    @endif
                                    <form action="{{ route('admin.citation-verifications.delete', $verification->id) }}" method="POST" class="inline" onsubmit="return confirm('确定要删除这条验证记录吗？')">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">
                                            <i data-lucide="trash-2" class="h-3 w-3"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                            @if($verification->verification_feedback)
                                <div class="mt-2 rounded-lg bg-gray-50 p-3 text-xs text-gray-700">
                                    {{ $verification->verification_feedback }}
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>

                {{-- Pagination --}}
                @if($verifications->hasPages())
                    <div class="border-t border-gray-200 px-6 py-3">
                        {{ $verifications->withQueryString()->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const articleId = {{ $articleId }};
            const createTasksUrl = '{{ route('admin.citation-verifications.create-tasks', $articleId) }}';
            const verifyAllUrl = '{{ route('admin.citation-verifications.verify-all', $articleId) }}';

            // 创建验证任务
            document.getElementById('btn-create-tasks')?.addEventListener('click', async function() {
                if (!confirm('确定要为文章创建引用验证任务吗？')) return;

                try {
                    const response = await fetch(createTasksUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                    });

                    const data = await response.json();
                    if (data.success) {
                        alert(data.message);
                        location.reload();
                    } else {
                        alert('创建失败：' + data.message);
                    }
                } catch (error) {
                    alert('请求失败：' + error.message);
                }
            });

            // 批量验证
            document.getElementById('btn-verify-all')?.addEventListener('click', async function() {
                if (!confirm('确定要批量验证所有待验证的引用吗？这可能需要一些时间。')) return;

                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '<i data-lucide="loader" class="mr-2 h-4 w-4 animate-spin"></i>验证中...';

                try {
                    const response = await fetch(verifyAllUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                    });

                    const data = await response.json();
                    if (data.success) {
                        alert('批量验证完成！准确：' + data.data.accurate + ', 不准确：' + data.data.inaccurate + ', 部分准确：' + data.data.partially_accurate);
                        location.reload();
                    } else {
                        alert('验证失败：' + data.message);
                        btn.disabled = false;
                        btn.innerHTML = '<i data-lucide="play" class="mr-2 h-4 w-4"></i>批量验证';
                    }
                } catch (error) {
                    alert('请求失败：' + error.message);
                    btn.disabled = false;
                    btn.innerHTML = '<i data-lucide="play" class="mr-2 h-4 w-4"></i>批量验证';
                }
            });

            // 单个验证
            document.querySelectorAll('.verify-btn').forEach(function(btn) {
                btn.addEventListener('click', async function() {
                    const id = this.dataset.id;
                    const verifyUrl = '{{ route('admin.citation-verifications.verify', ':id') }}'.replace(':id', id);

                    this.disabled = true;
                    this.innerHTML = '<i data-lucide="loader" class="mr-1 h-3 w-3 animate-spin"></i>验证中';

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
                            this.disabled = false;
                            this.innerHTML = '<i data-lucide="check-circle" class="mr-1 h-3 w-3"></i>验证';
                        }
                    } catch (error) {
                        alert('请求失败：' + error.message);
                        this.disabled = false;
                        this.innerHTML = '<i data-lucide="check-circle" class="mr-1 h-3 w-3"></i>验证';
                    }
                });
            });

            // 重试
            document.querySelectorAll('.retry-btn').forEach(function(btn) {
                btn.addEventListener('click', async function() {
                    const id = this.dataset.id;
                    const retryUrl = '{{ route('admin.citation-verifications.retry', ':id') }}'.replace(':id', id);

                    this.disabled = true;
                    this.innerHTML = '<i data-lucide="loader" class="mr-1 h-3 w-3 animate-spin"></i>重试中';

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
                            this.disabled = false;
                            this.innerHTML = '<i data-lucide="refresh-cw" class="mr-1 h-3 w-3"></i>重试';
                        }
                    } catch (error) {
                        alert('请求失败：' + error.message);
                        this.disabled = false;
                        this.innerHTML = '<i data-lucide="refresh-cw" class="mr-1 h-3 w-3"></i>重试';
                    }
                });
            });
        });
    </script>
    @endpush
@endsection
