@extends('admin.layouts.app')

@section('content')
    <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8" data-geo-verification-report-show>
        {{-- Page Header --}}
        <header class="mb-6 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.geo-verification-reports.index') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-white text-gray-500 shadow ring-1 ring-gray-200 hover:bg-gray-50 hover:text-gray-800">
                    <i data-lucide="arrow-left" class="h-5 w-5"></i>
                </a>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">GEO 验证报告详情</h1>
                    <p class="mt-1 text-sm text-gray-600">{{ $report->article->title ?? '文章 #' . $report->article_id }}</p>
                </div>
            </div>
            <div class="flex gap-2">
                @if($report->report_html)
                    <button type="button" id="btn-export-html" class="inline-flex items-center rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100">
                        <i data-lucide="download" class="mr-2 h-4 w-4"></i>
                        导出 HTML
                    </button>
                @endif
            </div>
        </header>

        {{-- Score Overview --}}
        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-4">
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">综合评分</p>
                <p class="mt-1 text-3xl font-bold text-{{ $report->score_color }}-600">
                    {{ $report->overall_score ?? '-' }}
                </p>
                <p class="mt-1 text-sm text-gray-600">{{ $report->score_grade }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">引用评分</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $report->average_citation_score }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">内容质量</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $report->content_quality_score ?? '-' }}</p>
            </div>
            <div class="rounded-lg bg-white p-4 shadow ring-1 ring-gray-200">
                <p class="text-sm font-medium text-gray-500">GEO 优化</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $report->geo_optimization_score ?? '-' }}</p>
            </div>
        </div>

        {{-- Summary --}}
        @if($report->summary)
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">报告摘要</h2>
            </div>
            <div class="px-6 py-5">
                <p class="text-sm text-gray-700">{{ $report->summary }}</p>
            </div>
        </div>
        @endif

        {{-- Citation Analysis --}}
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">引用分析</h2>
            </div>
            <div class="px-6 py-5">
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div class="rounded-lg bg-gray-50 p-3">
                        <p class="text-xs text-gray-500">总引用数</p>
                        <p class="text-lg font-bold text-gray-900">{{ $report->total_citations }}</p>
                    </div>
                    <div class="rounded-lg bg-green-50 p-3">
                        <p class="text-xs text-gray-500">准确引用</p>
                        <p class="text-lg font-bold text-green-600">{{ $report->accurate_citations }}</p>
                    </div>
                    <div class="rounded-lg bg-red-50 p-3">
                        <p class="text-xs text-gray-500">不准确引用</p>
                        <p class="text-lg font-bold text-red-600">{{ $report->inaccurate_citations }}</p>
                    </div>
                    <div class="rounded-lg bg-yellow-50 p-3">
                        <p class="text-xs text-gray-500">部分准确</p>
                        <p class="text-lg font-bold text-yellow-600">{{ $report->partially_accurate_citations }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Quality Analysis --}}
        @if(!empty($report->quality_analysis))
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">内容质量分析</h2>
            </div>
            <div class="px-6 py-5">
                <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div>
                        <dt class="text-sm font-medium text-gray-500">字数</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->quality_analysis['word_count'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">标题数</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->quality_analysis['heading_count'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">表格数</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->quality_analysis['table_count'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">图片数</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->quality_analysis['image_count'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">列表数</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->quality_analysis['list_count'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">链接数</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->quality_analysis['link_count'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">引用密度</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->quality_analysis['citation_density'] ?? '-' }}</dd>
                    </div>
                </dl>
            </div>
        </div>
        @endif

        {{-- Recommendations --}}
        @if(!empty($report->recommendations))
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">优化建议</h2>
            </div>
            <div class="px-6 py-5">
                <ul class="space-y-3">
                    @foreach($report->recommendations as $rec)
                        <li class="flex gap-3 rounded-lg bg-gray-50 p-3">
                            <span class="inline-flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-{{ $rec['priority'] === 'high' ? 'red' : ($rec['priority'] === 'medium' ? 'yellow' : 'blue') }}-100 text-xs font-semibold text-{{ $rec['priority'] === 'high' ? 'red' : ($rec['priority'] === 'medium' ? 'yellow' : 'blue') }}-800">
                                {{ $rec['priority'] === 'high' ? '高' : ($rec['priority'] === 'medium' ? '中' : '低') }}
                            </span>
                            <div>
                                <p class="font-medium text-gray-900">{{ $rec['title'] }}</p>
                                <p class="mt-1 text-sm text-gray-600">{{ $rec['description'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
        @endif

        {{-- Report HTML --}}
        @if($report->report_html)
        <div class="mb-6 overflow-hidden bg-white shadow ring-1 ring-gray-200 sm:rounded-lg">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">完整报告</h2>
            </div>
            <div class="px-6 py-5">
                <div class="prose max-w-none">
                    @php
                        // 后台只保留一个页面标题 h1，嵌入报告的标题降级显示（导出的独立文件仍保留 h1）。
                        $embeddedReportHtml = str_replace('</h1>', '</h2>', preg_replace('/<h1\b([^>]*)>/i', '<h2$1>', (string) $report->report_html));
                    @endphp
                    {!! $embeddedReportHtml !!}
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
                        <dt class="text-sm font-medium text-gray-500">报告版本</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->report_version }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">生成者</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->generated_by ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">生成时间</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->generated_at?->format('Y-m-d H:i:s') ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">生成耗时</dt>
                        <dd class="mt-1 text-sm text-gray-900">{{ $report->generation_time_ms ? $report->generation_time_ms . ' 毫秒' : '-' }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('btn-export-html')?.addEventListener('click', async function() {
                const reportId = {{ $report->id }};
                const exportUrl = '{{ route('admin.geo-verification-reports.export', $report->id) }}';

                try {
                    const response = await fetch(exportUrl, {
                        headers: {
                            'Accept': 'application/json',
                        },
                    });

                    const data = await response.json();
                    if (data.success) {
                        // 下载 HTML 文件
                        const blob = new Blob([data.data.html], { type: 'text/html' });
                        const url = window.URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = data.data.filename;
                        document.body.appendChild(a);
                        a.click();
                        window.URL.revokeObjectURL(url);
                        document.body.removeChild(a);
                    } else {
                        alert('导出失败：' + data.message);
                    }
                } catch (error) {
                    alert('请求失败：' + error.message);
                }
            });
        });
    </script>
    @endpush
@endsection
