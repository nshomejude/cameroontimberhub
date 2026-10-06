@props([
    'title' => null,
    'description' => null,
    'schema' => null,
    'wide' => false,
    'image' => null,
    'noindex' => false,
    'breadcrumbs' => null,
    'type' => 'website',
])

@php
    // Primary nav, mirroring the header in the approved mockups.
    $nav = [
        ['label' => __('messages.nav.marketplace'), 'url' => url('/marketplace'), 'active' => request()->is('marketplace*')],
        ['label' => __('messages.nav.suppliers'), 'url' => route('directory'), 'active' => request()->routeIs('directory') || request()->routeIs('companies.*')],
        ['label' => __('messages.nav.timber_species'), 'url' => route('species.index'), 'active' => request()->routeIs('species.*')],
        ['label' => __('messages.nav.rfq_center'), 'url' => route('rfq.create'), 'active' => request()->routeIs('rfq.*')],
    ];

    $resources = [
        ['label' => __('messages.nav.knowledge_centre'), 'url' => route('knowledge.index')],
        ['label' => __('messages.nav.timber_grades'), 'url' => route('insights.category', 'guides')],
        ['label' => __('messages.nav.export_guide'), 'url' => route('insights.category', 'export')],
        ['label' => __('messages.nav.market_insights'), 'url' => route('insights.category', 'market')],
        ['label' => __('messages.nav.blog'), 'url' => route('insights.index')],
        ['label' => __('messages.nav.glossary'), 'url' => route('glossary.index')],
    ];

    // Domestic Cameroon market — Phase 1.5 (brief §4). A separate dropdown
    // from Marketplace/Resources since these pages deliberately avoid
    // export vocabulary and serve a different audience (local buyers,
    // processors/manufacturers, logistics providers).
    $domesticMarket = [
        ['label' => __('messages.nav.buy_cameroon_wood'), 'url' => route('domestic.marketplace')],
        ['label' => __('messages.nav.transformation_network'), 'url' => route('transformation-network')],
        ['label' => __('messages.nav.made_in_cameroon'), 'url' => route('made-in-cameroon')],
        ['label' => __('messages.nav.logistics_directory'), 'url' => route('logistics-directory')],
        ['label' => __('site.nav.sme_programme'), 'url' => route('sme.programme')],
    ];
    // Hidden while carbon signup is dormant and the directory is empty.
    $showCarbonLinks = \App\Support\CarbonDirectory::linksVisible();
    if ($showCarbonLinks) {
        $domesticMarket[] = ['label' => __('messages.nav.carbon_projects'), 'url' => route('carbon-projects')];
    }

    // Deep screens swap the mobile hamburger for a back affordance.
    // Native-script labels for the language switcher — these are display
    // names in their own language, not translated strings, so they stay
    // fixed regardless of the current locale.
    $localeLabels = [
        'en' => 'English',
        'fr' => 'Français',
        'zh_CN' => '中文',
        'th' => 'ไทย',
        'vi' => 'Tiếng Việt',
        'it' => 'Italiano',
        'es' => 'Español',
        'de' => 'Deutsch',
    ];

    $showBack = request()->routeIs('companies.show')
        || request()->routeIs('species.show')
        || request()->routeIs('rfq.create')
        || request()->routeIs('rfq.thanks')
        || request()->routeIs('pricing')
        || request()->is('marketplace/*');

    // Bottom tab bar (mobile), per the mobile mockups.
    $tabs = [
        ['label' => __('messages.nav.home'), 'icon' => 'home', 'url' => route('home'), 'active' => request()->routeIs('home')],
        ['label' => __('messages.nav.marketplace'), 'icon' => 'squares-2x2', 'url' => url('/marketplace'), 'active' => request()->is('marketplace*')],
        ['label' => __('messages.nav.rfq_center'), 'icon' => 'document-text', 'url' => route('rfq.create'), 'active' => request()->routeIs('rfq.*')],
        ['label' => __('messages.nav.suppliers'), 'icon' => 'user-group', 'url' => route('directory'), 'active' => request()->routeIs('directory') || request()->routeIs('companies.*')],
        ['label' => __('messages.nav.account'), 'icon' => 'user', 'url' => url('/admin/login'), 'active' => false],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    {{-- Google Search Console site verification. Site-wide rather than home-page
         only: Google accepts it on any page it is asked to verify, and keeping it
         in the shared layout means it cannot go missing if the home page changes. --}}
    <meta name="google-site-verification" content="cmlfBMygwLWEyKOq8E_j526_BpAdbsaLizMEOV9-m0Y">
    @php
        $metaDescription = $description ?? __('messages.meta.default_description');
        // 'Page | Brand', never repeating the brand when the page title already carries it.
        $metaTitle = $title
            ? (str_contains($title, config('app.name')) ? $title : $title . ' | ' . config('app.name'))
            : config('app.name');
        $usesDefaultImage = ! $image;
        $metaImage = $image ? (str_starts_with($image, 'http') ? $image : url($image)) : url('/brand/og-default-1200x630.png');
        $metaImageAlt = $usesDefaultImage ? config('app.name') . ' — verified timber, traded with confidence' : $metaTitle;
    @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <title>{{ $metaTitle }}</title>

    {{-- Crawl directives. AI answer engines honour these alongside classic bots. --}}
    @if ($noindex || \App\Http\Middleware\NoindexPrivatePages::matches(request()))
        <meta name="robots" content="noindex, follow">
    @else
        <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    @endif

    {{-- Open Graph / Twitter: drives link unfurls and is parsed by answer engines. --}}
    <meta property="og:type" content="{{ $type }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $metaImage }}">
    @if ($usesDefaultImage)
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
    @endif
    <meta property="og:image:alt" content="{{ $metaImageAlt }}">
    <meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) }}_CM">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $metaImage }}">
    <meta name="twitter:image:alt" content="{{ $metaImageAlt }}">

    {{-- GEO: the marketplace is Cameroon-based; these are read by local search. --}}
    <meta name="geo.region" content="CM">
    <meta name="geo.placename" content="Douala, Cameroon">
    <meta name="geo.position" content="4.0511;9.7679">
    <meta name="ICBM" content="4.0511, 9.7679">

    <meta name="author" content="{{ config('app.name') }}">
    {{-- Locale is session-driven (no /fr URL space exists), so there is no valid
         per-language alternate to declare: a single self-referencing en + x-default. --}}
    <link rel="alternate" hreflang="en" href="{{ url()->current() }}">
    <link rel="alternate" hreflang="x-default" href="{{ url()->current() }}">
    <link rel="sitemap" type="application/xml" href="{{ url('/sitemap.xml') }}">

    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#21362b">
    {{-- Guest marker: the service worker only caches a page when this is present, so a personalised (logged-in) page is never stored for offline use. --}}
    @guest<meta name="cth-auth" content="guest">@endguest
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Timber Hub">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <link rel="icon" href="/brand/icon-96.png">

    @php
        // Organization contact data comes only from config/contact.php (the same
        // source as the header and /contact). Empty or placeholder values are
        // omitted rather than emitted.
        $rawPhone = trim((string) config('contact.phones.0'));
        $orgPhone = (preg_match_all('/\d/', $rawPhone) >= 7 && ! preg_match('/x{3,}|0{6,}|1234567/i', $rawPhone)) ? $rawPhone : null;
        $orgAddress = array_filter([
            '@type' => 'PostalAddress',
            'addressLocality' => config('contact.address.locality') ?: null,
            'addressRegion' => config('contact.address.region') ?: null,
            'postalCode' => config('contact.address.postal_code') ?: null,
            'addressCountry' => config('contact.address.country') ?: null,
        ]);
        $orgAddress = count($orgAddress) > 1 ? $orgAddress : null;
    @endphp
    @fonts

    {{-- AEO: site-wide Organization + WebSite graph so answer engines can
         attribute facts (name, location, contact, search endpoint) to us. --}}
    {{-- The key is written as '@'.'context' deliberately: Blade compiles a bare
         `@context` as its own directive, even inside {!! !!}, which replaced this
         key with raw PHP source and made Google discard the whole block. --}}
    <script type="application/ld+json">{!! json_encode([
        '@'.'context' => 'https://schema.org',
        '@graph' => [
            array_filter([
                '@type' => 'Organization',
                '@id' => url('/#organization'),
                'name' => config('app.name'),
                'url' => url('/'),
                'logo' => url('/brand/logo-600.png'),
                'description' => 'B2B marketplace connecting verified Cameroonian timber suppliers with international buyers.',
                'email' => config('contact.emails.0'),
                'telephone' => $orgPhone,
                'address' => $orgAddress,
                'areaServed' => 'Worldwide',
                'knowsAbout' => ['Timber export', 'Hardwood species', 'Iroko', 'Sapelli', 'Ayous', 'Tali', 'FLEGT compliance', 'Legal origin verification'],
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
            [
                '@type' => 'WebSite',
                '@id' => url('/#website'),
                'url' => url('/'),
                'name' => config('app.name'),
                'publisher' => ['@id' => url('/#organization')],
                'inLanguage' => app()->getLocale(),
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => ['@type' => 'EntryPoint', 'urlTemplate' => url('/search') . '?q={search_term_string}'],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ],
    ], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

    @if ($breadcrumbs)
        {{-- '@'.'context' for the same reason as the graph block above. --}}
        <script type="application/ld+json">{!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($breadcrumbs)->values()->map(fn ($crumb, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb['label'],
                'item' => $crumb['url'] ?? null,
            ])->all(),
        ], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif

    @if ($schema)
        {{-- JSON_HEX_TAG hex-escapes angle brackets so admin-authored free text
             cannot close this script block; it stays valid JSON-LD. --}}
        <script type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white text-ink antialiased">

    {{-- ---------------- Utility bar (desktop) ---------------- --}}
    <div class="hidden overflow-hidden whitespace-nowrap bg-bark-800 text-white lg:block" data-utility-bar>
        <div class="mx-auto flex h-9 max-w-[1400px] items-center gap-6 overflow-hidden px-6 text-[11px]">
            <ul class="flex min-w-0 items-center gap-5 overflow-hidden">
                @foreach ([__('messages.utility.verified_suppliers'), __('messages.utility.export_documentation'), __('messages.utility.global_buyer_network')] as $i => $item)
                    <li @class(['flex shrink-0 items-center gap-1.5 whitespace-nowrap', 'hidden xl:flex' => $i === 1, 'hidden 2xl:flex' => $i === 2])>
                        <x-heroicon-s-check-badge class="h-3.5 w-3.5 text-forest-300" />
                        <span>{{ $item }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="ml-auto flex shrink-0 items-center gap-5 whitespace-nowrap">
                @if ($headerPhone = config('contact.phones.0'))
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $headerPhone) }}" class="flex shrink-0 items-center whitespace-nowrap gap-1.5 transition hover:text-forest-200">
                        <x-heroicon-s-phone class="h-3.5 w-3.5 text-forest-300" />
                        {{ $headerPhone }}
                    </a>
                @endif
                @php($waDigits = preg_replace('/\D/', '', (string) config('contact.whatsapp')))
                @if ($waDigits !== '')
                    <a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener noreferrer" class="flex shrink-0 items-center gap-1.5 whitespace-nowrap transition hover:text-forest-200">
                        <x-heroicon-s-chat-bubble-left-ellipsis class="h-3.5 w-3.5 text-forest-300" />
                        {{ __('site.header.whatsapp') }}
                    </a>
                @endif
                @if ($headerEmail = config('contact.emails.0'))
                    <a href="mailto:{{ $headerEmail }}" class="hidden shrink-0 items-center whitespace-nowrap xl:flex gap-1.5 transition hover:text-forest-200">
                        <x-heroicon-s-envelope class="h-3.5 w-3.5 text-forest-300" />
                        {{ $headerEmail }}
                    </a>
                @endif
                <x-lang-toggle variant="bar" :labels="$localeLabels" />
            </div>
        </div>
    </div>

    {{-- ---------------- Header ---------------- --}}
    <header x-data="{ mobileMenu: false, mobileSearch: false, resources: false, domesticMarket: false }"
            class="sticky top-0 z-40 border-b border-sand-200 bg-white">
        <div class="mx-auto flex h-16 max-w-[1400px] items-center gap-2 px-4 sm:gap-4 xl:h-[72px] xl:px-6">

            {{-- Mobile: back on deep screens, hamburger elsewhere --}}
            @if ($showBack)
                <a href="javascript:history.back()" data-native-ignore
                   class="-ml-1 flex h-10 w-10 items-center justify-center rounded-lg text-ink xl:hidden"
                   aria-label="Go back">
                    <x-heroicon-m-chevron-left class="h-7 w-7" />
                </a>
            @else
                <button type="button" @click="mobileMenu = true"
                        class="-ml-1 flex h-10 w-10 items-center justify-center rounded-lg text-ink xl:hidden"
                        aria-label="Open menu">
                    <x-heroicon-o-bars-3 class="h-7 w-7" />
                </button>
            @endif

            <a href="{{ route('home') }}" class="flex shrink-0 items-center">
                <img src="/brand/logo-600.png" alt="Cameroon Timber Hub"
                     class="h-9 w-auto sm:h-10 xl:h-12" width="600" height="200">
            </a>

            {{-- Instant search (wide screens); lg-only gets an icon link to /search. --}}
            <x-search-suggest id="header-search" class="ml-4 hidden w-72 2xl:block" />

            {{-- Desktop nav --}}
            <nav class="ml-auto hidden items-center gap-5 whitespace-nowrap xl:flex 2xl:gap-7">
                <a href="{{ url('/search') }}" class="shrink-0 text-ink hover:text-forest-700 2xl:hidden" aria-label="{{ __('messages.nav.search') }}">
                    <x-heroicon-o-magnifying-glass class="h-5 w-5" />
                </a>
                @foreach ($nav as $item)
                    <a href="{{ $item['url'] }}" @class([
                        'relative whitespace-nowrap py-2 text-sm font-medium transition',
                        'text-forest-700 after:absolute after:inset-x-0 after:-bottom-px after:h-0.5 after:rounded-full after:bg-forest-700' => $item['active'],
                        'text-ink hover:text-forest-700' => ! $item['active'],
                    ])>{{ $item['label'] }}</a>
                @endforeach

                <div class="relative shrink-0" @mouseenter="resources = true" @mouseleave="resources = false">
                    <button type="button" class="flex items-center gap-1 whitespace-nowrap py-2 text-sm font-medium text-ink transition hover:text-forest-700">
                        {{ __('messages.nav.resources') }} <x-heroicon-m-chevron-down class="h-4 w-4" />
                    </button>
                    <div x-show="resources" x-cloak x-transition.opacity
                         class="absolute left-0 top-full z-50 w-52 rounded-xl border border-sand-200 bg-white py-2 shadow-lg">
                        @foreach ($resources as $r)
                            <a href="{{ $r['url'] }}" class="block px-4 py-2 text-sm text-ink transition hover:bg-sand-100 hover:text-forest-700">{{ $r['label'] }}</a>
                        @endforeach
                        <div class="mt-1 border-t border-sand-200 pt-1 2xl:hidden">
                            <a href="{{ route('about') }}" class="block whitespace-nowrap px-4 py-2 text-sm text-ink transition hover:bg-sand-100 hover:text-forest-700">{{ __('messages.nav.about_us') }}</a>
                            <a href="{{ route('contact') }}" class="block whitespace-nowrap px-4 py-2 text-sm text-ink transition hover:bg-sand-100 hover:text-forest-700">{{ __('messages.nav.contact') }}</a>
                            <a href="{{ route('mobile.app') }}" class="block whitespace-nowrap px-4 py-2 text-sm text-ink transition hover:bg-sand-100 hover:text-forest-700">{{ __('messages.nav.mobile_app') }}</a>
                        </div>
                    </div>
                </div>

                <div class="relative shrink-0" @mouseenter="domesticMarket = true" @mouseleave="domesticMarket = false">
                    <button type="button" class="flex items-center gap-1 whitespace-nowrap py-2 text-sm font-medium text-ink transition hover:text-forest-700">
                        {{ __('messages.nav.domestic_market') }} <x-heroicon-m-chevron-down class="h-4 w-4" />
                    </button>
                    <div x-show="domesticMarket" x-cloak x-transition.opacity
                         class="absolute left-0 top-full z-50 w-56 rounded-xl border border-sand-200 bg-white py-2 shadow-lg">
                        @foreach ($domesticMarket as $d)
                            <a href="{{ $d['url'] }}" class="block px-4 py-2 text-sm text-ink transition hover:bg-sand-100 hover:text-forest-700">{{ $d['label'] }}</a>
                        @endforeach
                    </div>
                </div>

                <a href="{{ route('about') }}" @class([
                    'hidden whitespace-nowrap py-2 text-sm font-medium transition 2xl:inline',
                    'text-forest-700' => request()->routeIs('about'),
                    'text-ink hover:text-forest-700' => ! request()->routeIs('about'),
                ])>{{ __('messages.nav.about_us') }}</a>
                <a href="{{ route('contact') }}" @class([
                    'hidden whitespace-nowrap py-2 text-sm font-medium transition 2xl:inline',
                    'text-forest-700' => request()->routeIs('contact'),
                    'text-ink hover:text-forest-700' => ! request()->routeIs('contact'),
                ])>{{ __('messages.nav.contact') }}</a>
                <a href="{{ route('mobile.app') }}" @class([
                    'hidden whitespace-nowrap py-2 text-sm font-medium transition 2xl:inline',
                    'text-forest-700' => request()->routeIs('mobile.app'),
                    'text-ink hover:text-forest-700' => ! request()->routeIs('mobile.app'),
                ])>{{ __('messages.nav.mobile_app') }}</a>
                <a href="{{ route('sme.programme') }}" data-nav-sme
                   class="shrink-0 whitespace-nowrap rounded-full bg-forest-700 px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-forest-600">{{ __('messages.home.join_as_a_supplier') }}</a>
            </nav>

            {{-- Desktop auth actions --}}
            <div class="ml-4 hidden shrink-0 items-center gap-2 whitespace-nowrap xl:flex 2xl:ml-6 2xl:gap-3">
                @auth
                    <a href="{{ route('account.index') }}"
                       class="rounded-lg border border-forest-700 whitespace-nowrap px-4 py-2 text-sm font-semibold 2xl:px-5 text-forest-700 transition hover:bg-forest-50">{{ __('messages.nav.account') }}</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="rounded-lg bg-forest-700 whitespace-nowrap px-4 py-2 text-sm font-semibold 2xl:px-5 text-white transition hover:bg-forest-600">{{ __('messages.nav.log_out') }}</button>
                    </form>
                @else
                    <a href="{{ route('login') }}"
                       class="rounded-lg border border-forest-700 whitespace-nowrap px-4 py-2 text-sm font-semibold 2xl:px-5 text-forest-700 transition hover:bg-forest-50">{{ __('messages.nav.log_in') }}</a>
                    <a href="{{ route('register') }}"
                       class="rounded-lg bg-forest-700 whitespace-nowrap px-4 py-2 text-sm font-semibold 2xl:px-5 text-white transition hover:bg-forest-600">{{ __('messages.nav.join_now') }}</a>
                @endauth
            </div>

            {{-- Mobile actions --}}
            <div class="ml-auto flex items-center gap-1 xl:hidden">
                <x-lang-toggle variant="header" :labels="$localeLabels" :more="false" class="mr-1" />
                <button type="button" @click="mobileSearch = ! mobileSearch; $nextTick(() => mobileSearch && document.getElementById('mobile-header-search').focus())"
                        class="flex h-10 w-10 items-center justify-center rounded-lg text-ink" aria-label="{{ __('messages.nav.search') }}"
                        aria-controls="mobile-search-panel" :aria-expanded="mobileSearch ? 'true' : 'false'">
                    <x-heroicon-o-magnifying-glass class="h-6 w-6" />
                </button>
                <a href="{{ auth()->check() ? route('account.index') : route('login') }}" class="relative flex h-10 w-10 items-center justify-center rounded-lg text-ink" aria-label="{{ __('messages.nav.account') }}">
                    <x-heroicon-o-user class="h-6 w-6" />
                </a>
            </div>
        </div>

        {{-- Mobile instant search panel --}}
        <div id="mobile-search-panel" x-show="mobileSearch" x-cloak class="border-t border-sand-200 px-4 py-2 xl:hidden">
            <x-search-suggest id="mobile-header-search" class="w-full" />
        </div>

        {{-- Mobile slide-in menu --}}
        <div x-show="mobileMenu" x-cloak class="fixed inset-0 z-50 xl:hidden">
            <div class="absolute inset-0 bg-black/40" @click="mobileMenu = false"></div>
            <div x-show="mobileMenu" x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
                 class="absolute inset-y-0 left-0 flex w-[85%] max-w-xs flex-col bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-sand-200 px-4 py-4">
                    <img src="/brand/logo-600.png" alt="Cameroon Timber Hub" class="h-9 w-auto" width="600" height="200">
                    <button type="button" @click="mobileMenu = false" class="flex h-9 w-9 items-center justify-center rounded-lg text-ink" aria-label="Close menu">
                        <x-heroicon-o-x-mark class="h-6 w-6" />
                    </button>
                </div>
                <nav class="flex-1 overflow-y-auto p-3">
                    @foreach ($nav as $item)
                        <a href="{{ $item['url'] }}" @class([
                            'block rounded-lg px-3 py-3 text-[15px] font-medium',
                            'bg-forest-50 text-forest-700' => $item['active'],
                            'text-ink' => ! $item['active'],
                        ])>{{ $item['label'] }}</a>
                    @endforeach
                    <a href="{{ route('about') }}" class="block rounded-lg px-3 py-3 text-[15px] font-medium text-ink">{{ __('messages.nav.about_us') }}</a>
                    <a href="{{ route('contact') }}" class="block rounded-lg px-3 py-3 text-[15px] font-medium text-ink">{{ __('messages.nav.contact') }}</a>
                    <a href="{{ route('mobile.app') }}" class="block rounded-lg px-3 py-3 text-[15px] font-medium text-ink">{{ __('messages.nav.mobile_app') }}</a>
                    <a href="{{ route('sme.programme') }}" data-drawer-sme class="mx-3 mb-1 mt-3 block rounded-lg bg-forest-700 px-4 py-2.5 text-center text-sm font-semibold text-white">{{ __('messages.home.join_as_a_supplier') }}</a>
                    <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-ink-soft">{{ __('messages.nav.resources') }}</p>
                    @foreach ($resources as $r)
                        <a href="{{ $r['url'] }}" class="block rounded-lg px-3 py-2.5 text-[15px] text-ink">{{ $r['label'] }}</a>
                    @endforeach
                    <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-ink-soft">{{ __('messages.nav.domestic_market') }}</p>
                    @foreach ($domesticMarket as $d)
                        <a href="{{ $d['url'] }}" class="block rounded-lg px-3 py-2.5 text-[15px] text-ink">{{ $d['label'] }}</a>
                    @endforeach
                </nav>
                <div class="space-y-2 border-t border-sand-200 p-4">
                    @auth
                        <a href="{{ route('account.index') }}" class="block rounded-lg border border-forest-700 px-4 py-2.5 text-center text-sm font-semibold text-forest-700">{{ __('messages.nav.account') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full rounded-lg bg-forest-700 px-4 py-2.5 text-center text-sm font-semibold text-white">{{ __('messages.nav.log_out') }}</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="block rounded-lg border border-forest-700 px-4 py-2.5 text-center text-sm font-semibold text-forest-700">{{ __('messages.nav.log_in') }}</a>
                        <a href="{{ route('register') }}" class="block rounded-lg bg-forest-700 px-4 py-2.5 text-center text-sm font-semibold text-white">{{ __('messages.nav.join_now') }}</a>
                    @endauth
                    <div class="flex items-center gap-1 pt-1">
                        @foreach ($localeLabels as $code => $label)
                            <form method="POST" action="{{ route('locale.set', $code) }}" class="flex-1">
                                @csrf
                                <button type="submit" title="{{ $label }}" @class([
                                    'w-full rounded-lg border px-3 py-2 text-center text-sm font-semibold transition',
                                    'border-forest-700 bg-forest-50 text-forest-700' => app()->getLocale() === $code,
                                    'border-sand-200 text-ink' => app()->getLocale() !== $code,
                                ])>{{ strtoupper(explode('_', $code)[0]) }}</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </header>

    {{-- Pull-to-refresh indicator (driven by resources/js/app.js) --}}
    <div id="pull-indicator" class="pointer-events-none fixed inset-x-0 top-16 z-20 flex justify-center opacity-0" aria-hidden="true">
        <span class="mt-2 flex h-9 w-9 items-center justify-center rounded-full bg-white text-forest-700 shadow-md">
            <x-heroicon-m-arrow-path class="h-5 w-5" />
        </span>
    </div>

    {{-- ---------------- Page ---------------- --}}
    <main id="app-main" class="pb-[calc(4.5rem+env(safe-area-inset-bottom))] lg:pb-0">
        {{ $slot }}
    </main>

    {{-- Install-to-home-screen chip (PWA). Android/desktop: shown on beforeinstallprompt.
         iOS Safari (never fires that event): shown as a manual hint. Dismissal is snoozed 14 days in app.js. --}}
    <div x-data="{ installable: false, ios: false }"
         @pwa-installable.window="installable = true"
         @pwa-ios-hint.window="installable = true; ios = true"
         @pwa-dismissed.window="installable = false"
         x-show="installable" x-cloak x-transition
         class="fixed inset-x-3 z-40 mx-auto max-w-sm rounded-2xl bg-forest-800 p-3 text-white shadow-xl lg:hidden"
         style="bottom: calc(5rem + env(safe-area-inset-bottom))">
        <div class="flex items-center gap-3">
            <img src="/brand/icon-96.png" alt="" class="h-9 w-9 shrink-0" width="96" height="94">
            <p class="flex-1 text-sm" x-show="!ios">{{ __('messages.footer.install_app') }}</p>
            <p class="flex-1 text-sm" x-show="ios" x-cloak>{{ __('messages.footer.install_ios_hint') }}</p>
            <button x-show="!ios" @click="window.__installPwa && window.__installPwa(); installable = false"
                    class="rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-forest-800">{{ __('messages.footer.install') }}</button>
            <button @click="installable = false; window.__dismissInstall && window.__dismissInstall()" class="text-forest-200" aria-label="Dismiss">
                <x-heroicon-m-x-mark class="h-5 w-5" />
            </button>
        </div>
    </div>

    {{-- Floating WhatsApp button (mobile only; rendered only when a number is configured).
         Sits above the bottom tab bar and lifts above the install chip when that is shown. --}}
    @if (! empty($waDigits))
        <div x-data="{ lifted: false }" @pwa-installable.window="lifted = true"
             class="fixed right-3 z-30 lg:hidden"
             :style="'bottom: calc(' + (lifted ? '9rem' : '5.25rem') + ' + env(safe-area-inset-bottom))'"
             style="bottom: calc(5.25rem + env(safe-area-inset-bottom))">
            <a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener noreferrer"
               aria-label="{{ __('site.header.whatsapp_aria') }}"
               class="flex h-11 items-center gap-1.5 rounded-full bg-forest-700 px-3.5 text-[13px] font-semibold text-white shadow-lg ring-1 ring-white/30 transition hover:bg-forest-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest-700">
                <x-heroicon-s-chat-bubble-left-ellipsis class="h-5 w-5" />
                {{ __('site.header.whatsapp') }}
            </a>
        </div>
    @endif

    {{-- ---------------- Footer ---------------- --}}
    <footer class="bg-bark-700 text-sand-200">
        <div class="mx-auto max-w-[1400px] px-6 py-12">
            <div class="grid gap-10 lg:grid-cols-[minmax(0,1.6fr)_repeat(4,minmax(0,1fr))_minmax(0,1.6fr)]">
                <div>
                    <img src="/brand/logo-600.png" alt="Cameroon Timber Hub" class="h-11 w-auto brightness-0 invert" width="600" height="200" loading="lazy">
                    <p class="mt-4 max-w-xs text-[13px] leading-relaxed text-sand-300/80">
                        {{ __('messages.footer.tagline') }}
                    </p>
                    <div class="mt-5 flex items-center gap-2">
                        @foreach ([
                            ['key' => 'linkedin', 'label' => 'LinkedIn', 'path' => 'M4.98 3.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM3 9h4v12H3zM9 9h3.8v1.7h.05c.53-.95 1.83-1.95 3.76-1.95 4.02 0 4.76 2.5 4.76 5.76V21h-4v-5.6c0-1.34-.03-3.07-1.9-3.07-1.9 0-2.19 1.46-2.19 2.97V21H9z'],
                            ['key' => 'facebook', 'label' => 'Facebook', 'path' => 'M13.5 21v-8h2.7l.4-3.1h-3.1V7.9c0-.9.25-1.5 1.54-1.5h1.65V3.6c-.29-.04-1.27-.12-2.4-.12-2.38 0-4.01 1.45-4.01 4.12v2.3H7.6V13h2.68v8z'],
                            ['key' => 'x', 'label' => 'X', 'path' => 'M17.53 3H20l-5.46 6.24L21 21h-5.06l-3.96-5.18L7.44 21H4.97l5.84-6.68L4 3h5.19l3.58 4.73zm-.87 16.2h1.37L8.4 4.72H6.93z'],
                            ['key' => 'youtube', 'label' => 'YouTube', 'path' => 'M21.6 7.2c-.23-.86-.9-1.53-1.76-1.76C18.28 5 12 5 12 5s-6.28 0-7.84.44c-.86.23-1.53.9-1.76 1.76C2 8.76 2 12 2 12s0 3.24.4 4.8c.23.86.9 1.53 1.76 1.76C5.72 19 12 19 12 19s6.28 0 7.84-.44c.86-.23 1.53-.9 1.76-1.76.4-1.56.4-4.8.4-4.8s0-3.24-.4-4.8zM10 15.05v-6.1L15.2 12z'],
                        ] as $social)
                            {{-- Rendered only when the profile URL is configured (CONTACT_SOCIAL_*): no dead links. --}}
                            @continue(! str_starts_with((string) config('contact.social.'.$social['key']), 'http'))
                            <a href="{{ config('contact.social.'.$social['key']) }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $social['label'] }}"
                               class="flex h-8 w-8 items-center justify-center rounded-md bg-white/10 text-sand-200 transition hover:bg-forest-600 hover:text-white">
                                <svg viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4"><path d="{{ $social['path'] }}" /></svg>
                            </a>
                        @endforeach
                    </div>
                </div>

                @foreach ([
                    ['title' => __('messages.footer.col_marketplace'), 'links' => [
                        [__('messages.footer.link_browse_products'), '/marketplace'],
                        [__('messages.footer.link_timber_species'), '/species'],
                        [__('messages.footer.link_suppliers'), '/companies'],
                        [__('messages.footer.link_rfq_center'), '/request-quote'],
                    ]],
                    ['title' => __('messages.footer.col_domestic_market'), 'links' => [
                        [__('messages.footer.link_buy_cameroon_wood'), route('domestic.marketplace')],
                        [__('messages.footer.link_transformation_network'), route('transformation-network')],
                        [__('messages.footer.link_made_in_cameroon'), route('made-in-cameroon')],
                        [__('messages.footer.link_logistics_directory'), route('logistics-directory')],
                        ...($showCarbonLinks ? [[__('messages.footer.link_carbon_projects'), route('carbon-projects')]] : []),
                    ]],
                    ['title' => __('messages.footer.col_company'), 'links' => [
                        [__('messages.footer.link_about_us'), '/about'],
                        [__('messages.footer.link_how_it_works'), '/how-it-works'],
                        [__('site.nav.how_we_verify'), route('about').'#how-we-verify'],
                        [__('site.nav.sme_programme'), route('sme.programme')],
                        [__('messages.footer.link_pricing'), '/pricing'],
                        [__('messages.footer.link_mobile_app'), route('mobile.app')],
                        [__('messages.footer.link_contact_us'), '/contact'],
                    ]],
                    ['title' => __('messages.footer.col_resources'), 'links' => [
                        [__('messages.footer.link_knowledge_centre'), route('knowledge.index')],
                        [__('messages.footer.link_timber_grades'), route('insights.category', 'guides')],
                        [__('messages.footer.link_export_guide'), route('insights.category', 'export')],
                        [__('messages.footer.link_market_insights'), route('insights.category', 'market')],
                        [__('messages.footer.link_blog'), route('insights.index')],
                        [__('messages.footer.link_glossary'), route('glossary.index')],
                    ]],
                    ['title' => __('messages.footer.col_support'), 'links' => [
                        [__('messages.footer.link_help_center'), '/help'],
                        [__('messages.footer.link_report_dispute'), '/contact#contact-category'],
                        [__('messages.footer.link_terms'), '/terms'],
                        [__('messages.footer.link_privacy'), '/privacy'],
                        [__('messages.footer.link_cookies'), '/cookies'],
                        [__('site.delete_account.footer_link'), route('account.delete.info')],
                    ]],
                ] as $col)
                    <div>
                        <h3 class="text-sm font-semibold text-white">{{ $col['title'] }}</h3>
                        <ul class="mt-4 space-y-2.5">
                            @foreach ($col['links'] as [$label, $href])
                                <li><a href="{{ url($href) }}" class="text-[13px] text-sand-300/80 transition hover:text-white">{{ $label }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                <div>
                    <h3 class="text-sm font-semibold text-white">{{ __('messages.footer.newsletter_heading') }}</h3>
                    <p class="mt-4 text-[13px] leading-relaxed text-sand-300/80">
                        {{ __('messages.footer.newsletter_body') }}
                    </p>
                    <form action="{{ url('/newsletter') }}" method="POST" class="mt-4 flex">
                        @csrf
                        <input type="email" name="email" required placeholder="{{ __('messages.footer.newsletter_placeholder') }}"
                               class="w-full rounded-l-lg border-0 bg-white px-3 py-2.5 text-[13px] text-ink placeholder:text-ink-soft focus:outline-none focus:ring-2 focus:ring-forest-500">
                        <button type="submit" class="shrink-0 rounded-r-lg bg-forest-600 px-4 py-2.5 text-[13px] font-semibold text-white transition hover:bg-forest-700">{{ __('messages.footer.newsletter_subscribe') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="border-t border-white/10">
            <div class="mx-auto flex max-w-[1400px] flex-col items-center gap-2 px-6 py-4 text-[12px] text-sand-300/70 sm:flex-row">
                <p>&copy; {{ __('messages.footer.all_rights_reserved', ['year' => date('Y')]) }}</p>
                <p class="sm:ml-auto">{{ __('messages.footer.made_in_cameroon') }}</p>
            </div>
        </div>
    </footer>

    {{-- ---------------- Bottom tab bar (mobile) ---------------- --}}
    <nav class="tab-bar fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-t border-sand-200 bg-white pb-[env(safe-area-inset-bottom)] lg:hidden">
        @foreach ($tabs as $tab)
            <a href="{{ $tab['url'] }}" @class([
                'relative flex flex-col items-center justify-center gap-1 py-2.5 text-[11px] font-medium',
                'text-forest-700 after:absolute after:inset-x-5 after:bottom-0 after:h-0.5 after:rounded-full after:bg-forest-700' => $tab['active'],
                'text-ink-soft' => ! $tab['active'],
            ])>
                <x-dynamic-component :component="($tab['active'] ? 'heroicon-s-' : 'heroicon-o-') . $tab['icon']" class="h-6 w-6" />
                {{ $tab['label'] }}
            </a>
        @endforeach
    </nav>

    @livewireScripts
</body>
</html>
