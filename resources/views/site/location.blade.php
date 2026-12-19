@extends('site.layout')

@section('content')
    @if(!empty($structuredData))
        @push('head')
            <x-json-ld :data="$structuredData" />
        @endpush
    @endif

    <div class="site-container px-4 py-8 sm:px-6 lg:px-8">
        <nav class="mb-4 text-sm text-gray-500">
            <a href="{{ route('site.home') }}" class="hover:text-gray-900">{{ __('site.locations.breadcrumb_home') }}</a>
            <span class="mx-2">/</span>
            <a href="{{ route('site.locations') }}" class="hover:text-gray-900">{{ __('site.locations.title') }}</a>
            <span class="mx-2">/</span>
            <span class="text-gray-900">{{ $entityName }}</span>
        </nav>

        <div class="grid gap-8 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <header class="mb-6">
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <h1 class="text-3xl font-bold text-gray-900">{{ $entityName }}</h1>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs text-gray-600">{{ $kindLabel }}</span>
                    </div>
                    @if($address !== '')
                        <p class="text-sm text-gray-600">{{ $address }}</p>
                    @endif
                </header>

                @if(!empty($description))
                    <p class="mb-6 whitespace-pre-line leading-7 text-gray-700">{{ $description }}</p>
                @endif

                @if(!empty($images))
                    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach($images as $image)
                            <img src="{{ $image }}" alt="{{ $entityName }}" loading="lazy"
                                 class="aspect-[4/3] w-full rounded-lg border border-gray-200 object-cover">
                        @endforeach
                    </div>
                @endif

                @if(!empty($facts))
                    <dl class="divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white">
                        @foreach($facts as $fact)
                            <div class="flex gap-4 px-5 py-3 text-sm">
                                <dt class="w-24 shrink-0 text-gray-500">{{ $fact['label'] }}</dt>
                                <dd class="min-w-0 flex-1 text-gray-900">{{ $fact['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if(!empty($platforms))
                    <section class="mt-6">
                        <h2 class="mb-3 text-lg font-semibold text-gray-900">{{ __('site.locations.profiles') }}</h2>
                        <ul class="flex flex-wrap gap-2">
                            @foreach($platforms as $platform)
                                <li>
                                    <a href="{{ $platform }}" rel="nofollow noopener" target="_blank"
                                       class="inline-flex min-h-9 items-center rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50">
                                        {{ parse_url((string) $platform, PHP_URL_HOST) ?: $platform }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            <aside class="space-y-4">
                @if(!empty($phones))
                    <div class="rounded-lg border border-blue-100 bg-blue-50 p-5">
                        <h2 class="mb-2 text-sm font-semibold text-blue-900">{{ __('site.locations.contact') }}</h2>
                        <ul class="space-y-1.5">
                            @foreach($phones as $phone)
                                <li>
                                    <a href="tel:{{ $phone }}" class="text-base font-semibold text-blue-700">{{ $phone }}</a>
                                </li>
                            @endforeach
                        </ul>
                        @if($email !== '')
                            <a href="mailto:{{ $email }}" class="mt-2 block break-all text-sm text-gray-600 hover:text-gray-900">{{ $email }}</a>
                        @endif
                        @if($mapUrl !== '')
                            <a href="{{ $mapUrl }}" rel="nofollow noopener" target="_blank"
                               class="mt-4 inline-flex min-h-10 w-full items-center justify-center rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white">
                                {{ __('site.locations.open_map') }}
                            </a>
                        @endif
                    </div>
                @endif

                @if(!empty($nearby))
                    <div class="rounded-lg border border-gray-200 bg-white p-5">
                        <h2 class="mb-3 text-sm font-semibold text-gray-900">{{ __('site.locations.nearby') }}</h2>
                        <ul class="space-y-2.5">
                            @foreach($nearby as $item)
                                <li>
                                    <a href="{{ $item['url'] }}" class="text-sm text-blue-700 hover:underline">{{ $item['name'] }}</a>
                                    @if($item['address'] !== '')
                                        <p class="text-xs text-gray-500">{{ $item['address'] }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </aside>
        </div>
    </div>
@endsection
