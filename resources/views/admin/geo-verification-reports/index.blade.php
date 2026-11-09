@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-geo-verification-reports-index>
        {{-- Page Header --}}
        <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">GEO 验证报告</h1>
                <p class="mt-1 text-sm text-gray-600">查看和管理文章的 GEO 验证报告</p>
            </div>
        </header>

        {{-- Stats Cards --}}
        <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-5">
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">报告总数</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $stats['total'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">平均评分</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $stats['average_score'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">优秀</p>
                <p class="mt-1 text-2xl font-bold text-green-600">{{ $stats['excellent'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">良好</p>
                <p class="mt-1 text-2xl font-bold text-blue-600">{{ $stats['good'] }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">需改进</p>
                <p class="mt-1 text-2xl font-bold text-red-600">{{ $stats['needs_improvement'] }}</p>
            </div>
        </div>

        {{-- Filters --}}
        <div class="mb-4 flex flex-wrap gap-2">
            <a href="{{ route('admin.geo-verification-reports.index') }}" class="inline-flex items-center rounded-full px-3 py-1 text-sm font-medium {{ !$currentStatus ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                全部
            </a>
            @foreach($statuses as $statusKey => $statusLabel)
                <a href="{{ route('admin.geo-verification-reports.index', ['status' => $statusKey]) }}" class="inline-flex items-center rounded-full px-3 py-1 text-sm font-medium {{ $currentStatus === $statusKey ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                    {{ $statusLabel }}
                </a>
            @endforeach
        </div>

        {{-- Report List --}}
        <div class="overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            @if($reports->isEmpty())
                <div class="px-6 py-12 text-center">
                    <i data-lucide="file-text" class="mx-auto h-12 w-12 text-gray-400"></i>
                    <h3 class="mt-4 text-lg font-medium text-gray-900">暂无报告</h3>
                    <p class="mt-2 text-sm text-gray-600">为文章生成 GEO 验证报告后，这里会显示报告列表</p>
                </div>
            @else
                <ul role="list" class="divide-y divide-gray-200">
                    @foreach($reports as $report)
                        <li class="px-6 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('admin.geo-verification-reports.show', $report->id) }}" class="truncate text-sm font-semibold text-blue-600 hover:text-blue-800">
                                            {{ $report->article->title ?? '文章 #' . $report->article_id }}
                                        </a>
                                        <span class="inline-flex items-center rounded-full bg-{{ $report->status_color }}-100 px-2 py-0.5 text-xs font-medium text-{{ $report->status_color }}-800">
                                            {{ $report->status_label }}
                                        </span>
                                        @if($report->overall_score !== null)
                                            <span class="inline-flex items-center rounded-full bg-{{ $report->score_color }}-100 px-2 py-0.5 text-xs font-medium text-{{ $report->score_color }}-800">
                                                {{ $report->overall_score }} 分 - {{ $report->score_grade }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="mt-1 flex items-center gap-4 text-xs text-gray-500">
                                        <span>引用：{{ $report->total_citations }}</span>
                                        <span>准确：{{ $report->accurate_citations }}</span>
                                        <span>质量：{{ $report->content_quality_score }}</span>
                                        <span>GEO：{{ $report->geo_optimization_score }}</span>
                                        @if($report->generated_at)
                                            <span>生成于：{{ $report->generated_at->diffForHumans() }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.geo-verification-reports.show', $report->id) }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                        <i data-lucide="eye" class="mr-1 h-3 w-3"></i>
                                        查看
                                    </a>
                                    <form action="{{ route('admin.geo-verification-reports.delete', $report->id) }}" method="POST" class="inline" onsubmit="return confirm('确定要删除这份报告吗？')">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">
                                            <i data-lucide="trash-2" class="h-3 w-3"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Pagination --}}
                @if($reports->hasPages())
                    <div class="border-t border-gray-200 px-6 py-3">
                        {{ $reports->withQueryString()->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection
