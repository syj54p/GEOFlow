@php
    $appVersion = (string) config('geoflow.app_version', '0.0.0-dev');
    $licenseUrl = 'https://github.com/yaojingang/GEOFlow/blob/main/LICENSE';
@endphp
<footer class="mt-auto shrink-0 border-t border-gray-200 bg-gray-50 text-xs leading-5 text-gray-500" data-admin-product-footer>
    <div class="mx-auto flex min-h-[52px] max-w-7xl flex-col items-start justify-center gap-x-8 px-4 py-2 sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:px-12">
        <div class="flex flex-wrap items-center gap-x-2" aria-label="GEOFlow release information">
            <span>GEOFlow v{{ $appVersion }}</span>
            <span class="text-gray-300" aria-hidden="true">·</span>
            <span>© 2026 Yao Jingang</span>
            <span class="text-gray-300" aria-hidden="true">·</span>
            <a href="{{ $licenseUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-10 touch-manipulation items-center rounded-sm text-gray-600 underline-offset-4 transition-[color,transform] duration-150 ease-out [@media(hover:hover)]:hover:text-blue-600 [@media(hover:hover)]:hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/30 active:scale-[0.96]">AGPL-3.0</a>
        </div>
    </div>
</footer>
