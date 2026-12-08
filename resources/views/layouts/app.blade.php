@use('App\Support\Locale')
@php
    $locale = Locale::current();
    $pageTitle = trim($__env->yieldContent('title'));
    $fullTitle = $pageTitle !== '' ? $pageTitle.' — PALERMOCRAFT' : 'PALERMOCRAFT — '.__('Ехо Безодні');
    $description = trim($__env->yieldContent('description')) ?: __('PALERMOCRAFT — сюжетний SMP у світі темного фентезі. Сезон I «Ехо Безодні»: поселення з жителями, підземелля й Повелителі-боси. Minecraft Java :version, без модів.', ['version' => config('palermo.game_version')]);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="theme-color" content="#08070c">
    @hasSection('noindex')
        <meta name="robots" content="noindex">
    @endif
    <link rel="canonical" href="{{ Locale::pageUrl($locale) }}">
    @sectionMissing('noindex')
        @foreach (array_keys(Locale::SUPPORTED) as $code)
            <link rel="alternate" hreflang="{{ $code }}" href="{{ Locale::pageUrl($code) }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ Locale::pageUrl(Locale::DEFAULT) }}">
    @endif

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="PALERMOCRAFT">
    <meta property="og:locale" content="{{ Locale::SUPPORTED[$locale]['og'] }}">
    @foreach (Locale::SUPPORTED as $code => $lang)
        @if ($code !== $locale)
            <meta property="og:locale:alternate" content="{{ $lang['og'] }}">
        @endif
    @endforeach
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ Locale::pageUrl($locale) }}">
    <meta property="og:image" content="{{ asset('images/og.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    @if (request()->routeIs('home'))
        @php
            // Schema.org для Google: назва, логотип і соцмережі проєкту (лише на головній)
            $home = url('/');
            $sameAs = array_values(array_filter(
                [config('palermo.community.telegram'), config('palermo.community.discord')],
                fn ($link) => is_string($link) && str_starts_with($link, 'https://'),
            ));
            $organization = ['@type' => 'Organization', '@id' => $home.'#org', 'name' => 'PALERMOCRAFT', 'url' => $home, 'logo' => asset('apple-touch-icon.png')];
            if ($sameAs !== []) {
                $organization['sameAs'] = $sameAs;
            }
            $schema = ['@context' => 'https://schema.org', '@graph' => [
                $organization,
                ['@type' => 'WebSite', '@id' => $home.'#site', 'name' => 'PALERMOCRAFT', 'url' => $home, 'inLanguage' => $locale, 'publisher' => ['@id' => $home.'#org']],
            ]];
        @endphp
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endif

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preload" href="{{ asset('fonts/comfortaa-cyrillic-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ \App\Support\Assets::url('css/palermo.css') }}">
    <script>document.documentElement.classList.add('js');</script>
    <script src="{{ \App\Support\Assets::url('js/palermo.js') }}" defer></script>
    @stack('head')
</head>
<body class="@yield('body-class')">
    <a class="skip-link" href="#main">{{ __('Перейти до вмісту') }}</a>

    @include('partials.header')

    <main id="main" tabindex="-1">
        @yield('content')
    </main>

    @include('partials.footer')

    @stack('scripts')
</body>
</html>
