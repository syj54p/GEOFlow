@extends('site.layout')

@section('content')
    @if(!empty($structuredData))
        @push('head')
            <x-json-ld :data="$structuredData" />
        @endpush
    @endif

    <div class="site-container px-4 py-8 sm:px-6 lg:px-8">
        <nav aria-label="{{ __('site.locations.breadcrumb_home') }}" class="mb-4 text-sm text-gray-500">
            <a href="{{ route('site.home') }}" class="hover:text-gray-900">{{ __('site.locations.breadcrumb_home') }}</a>
            <span class="mx-2">/</span>
            <span class="text-gray-900">{{ __('site.locations.title') }}</span>
        </nav>

        <h1 class="mb-2 text-3xl font-bold text-gray-900">{{ __('site.locations.title') }}</h1>
        <p class="mb-8 max-w-3xl text-sm leading-6 text-gray-600">{{ __('site.locations.lede') }}</p>

        @if(count($locations) === 0)
            <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 px-6 py-12 text-center">
                <p class="text-sm text-gray-600">{{ __('site.locations.empty') }}</p>
            </div>
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($locations as $location)
                    <article class="flex h-full flex-col rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="mb-1 flex items-start justify-between gap-3">
                            <h2 class="text-lg font-semibold text-gray-900">
                                <a href="{{ $location['url'] }}" class="hover:text-blue-700">{{ $location['name'] }}</a>
                            </h2>
                            <span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ $location['kind_label'] }}</span>
                        </div>
                        @if($location['address'] !== '')
                            <p class="mb-2 text-sm text-gray-600">{{ $location['address'] }}</p>
                        @endif
                        @if(!empty($location['cities']))
                            <p class="mb-3 flex flex-wrap gap-1.5">
                                @foreach(array_slice($location['cities'], 0, 4) as $city)
                                    <span class="rounded bg-blue-50 px-1.5 py-0.5 text-xs text-blue-700">{{ $city }}</span>
                                @endforeach
                            </p>
                        @endif
                        <div class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-2">
                            @if(!empty($location['phone']))
                                <a href="tel:{{ $location['phone'] }}" class="text-sm font-medium text-blue-700">{{ $location['phone'] }}</a>
                            @else
                                <span class="text-sm text-gray-400">—</span>
                            @endif
                            <a href="{{ $location['url'] }}" class="text-sm text-gray-600 underline-offset-2 hover:underline">
                                {{ __('site.locations.view_detail') }}
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
@endsection
