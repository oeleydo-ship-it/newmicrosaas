@php
    $siteName = config('app.name', 'NewMicroSaaS');
    $homeTitle = $siteName.' — Discover the Best Micro-SaaS & AI Tools';
    $homeDescription = 'Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches.';
    $logoUrl = '';
    $googleVerify = '';
    $bingVerify = '';
    $gaId = '';
    $gtmId = '';
    $bingUetId = '';
    $clarityId = '';
    $customHeadScripts = '';
    $customBodyScripts = '';

    try {
        /** @var \App\Domain\Admin\Services\Settings $siteSettings */
        $siteSettings = app(\App\Domain\Admin\Services\Settings::class);
        $siteName = trim((string) $siteSettings->get('app_name', $siteName)) ?: $siteName;
        $homeTitle = trim((string) $siteSettings->get('seo_home_title', '')) ?: ($siteName.' — Discover the Best Micro-SaaS & AI Tools');
        $homeDescription = trim((string) $siteSettings->get('seo_home_description', ''))
            ?: trim((string) $siteSettings->get('app_description', $homeDescription))
            ?: $homeDescription;
        $logoUrl = trim((string) $siteSettings->get('app_logo_url', ''));
        $googleVerify = trim((string) $siteSettings->get('seo_google_site_verification', ''));
        $bingVerify = trim((string) $siteSettings->get('seo_bing_site_verification', ''));
        $gaId = trim((string) $siteSettings->get('seo_google_analytics_id', ''));
        $gtmId = trim((string) $siteSettings->get('seo_google_tag_manager_id', ''));
        $bingUetId = trim((string) $siteSettings->get('seo_bing_uet_tag_id', ''));
        $clarityId = trim((string) $siteSettings->get('seo_clarity_id', ''));
        $customHeadScripts = (string) $siteSettings->get('seo_custom_head_scripts', '');
        $customBodyScripts = (string) $siteSettings->get('seo_custom_body_scripts', '');
    } catch (\Throwable) {
        // Fallback safely when DB/settings table is unavailable.
    }

    $resolveAssetUrl = function (string $path): string {
        if ($path === '') {
            return '';
        }
        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
            ? $path
            : url($path);
    };

    $resolvedLogoUrl = $resolveAssetUrl($logoUrl);
    $siteUrl = url('/');

    // Every page's head tags come from its `seo` prop (App\Support\Seo\SeoMeta). The same array goes to the
    // client as `seo_meta`, where <SeoHead> keeps it current on navigation. Tags carry inertia="key" so the
    // client replaces them instead of adding duplicates.
    $seoMeta = app(\App\Support\Seo\SeoMeta::class)->forPage($page, request());
    $page['props']['seo_meta'] = $seoMeta;
    $isHome = request()->path() === '/';

    // Ask the server renderer now (same variables as @inertiaHead / @inertia, which then reuse the answer). When it
    // replies, its <head> already holds every managed tag, so the Blade copies below are only the fallback.
    if (! isset($__inertiaSsrDispatched)) {
        $__inertiaSsrDispatched = true;
        $__inertiaSsrResponse = app(\Inertia\Ssr\Gateway::class)->dispatch($page);
    }
    $fallback = $__inertiaSsrResponse ? null : \App\Support\Seo\PageFallback::forPage($page);

    $schemaGraph = [
        [
            '@type' => 'Organization',
            '@id' => $siteUrl.'#organization',
            'name' => $siteName,
            'url' => $siteUrl,
            'description' => $homeDescription,
            ...($resolvedLogoUrl !== '' ? ['logo' => ['@type' => 'ImageObject', 'url' => $resolvedLogoUrl]] : []),
        ],
        [
            '@type' => 'WebSite',
            '@id' => $siteUrl.'#website',
            'url' => $siteUrl,
            'name' => $siteName,
            'description' => $homeDescription,
            'publisher' => ['@id' => $siteUrl.'#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => url('/search').'?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ],
    ];

    $homeItemList = $page['props']['seo']['item_list'] ?? null;
    if (is_array($homeItemList) && count($homeItemList) > 0) {
        $schemaGraph[] = [
            '@type' => 'ItemList',
            'name' => $homeTitle,
            'url' => $siteUrl,
            'numberOfItems' => count($homeItemList),
            'itemListElement' => $homeItemList,
        ];
    }

    $globalJsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => $schemaGraph,
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        @if (! $__inertiaSsrResponse)
        <title inertia>{{ $seoMeta['title'] }}</title>
        <meta inertia="description" name="description" content="{{ $seoMeta['description'] }}">
        <meta inertia="robots" name="robots" content="{{ $seoMeta['robots'] }}">
        <link inertia="canonical" rel="canonical" href="{{ $seoMeta['canonical'] }}">
        @foreach ($seoMeta['og'] as $property => $content)
            <meta inertia="{{ $property }}" property="{{ $property }}" content="{{ $content }}">
        @endforeach
        @foreach ($seoMeta['twitter'] as $name => $content)
            <meta inertia="{{ $name }}" name="{{ $name }}" content="{{ $content }}">
        @endforeach
        @foreach ($seoMeta['json_ld'] as $i => $schema)
            <script inertia="ld-{{ $i }}" type="application/ld+json">{!! \App\Support\Seo\SeoMeta::encodeJsonLd($schema) !!}</script>
        @endforeach
        @endif

        @if ($googleVerify !== '')
            <meta name="google-site-verification" content="{{ $googleVerify }}">
        @endif
        @if ($bingVerify !== '')
            <meta name="msvalidate.01" content="{{ $bingVerify }}">
        @endif

        @if ($isHome)
            {{-- Organization + WebSite (with the site search SearchAction) belong to the homepage. --}}
            <script type="application/ld+json">{!! \App\Support\Seo\SeoMeta::encodeJsonLd($globalJsonLd) !!}</script>
        @endif

        <script>
            window.__SITE_NAME__ = @json($siteName);
            (function () {
                try {
                    var t = localStorage.getItem('theme');
                    var dark = t === 'dark' || (t !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                } catch (e) {}
            })();
        </script>

        @if ($gtmId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $gtmId))
            <!-- Google Tag Manager -->
            <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
            new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
            j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
            'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
            })(window,document,'script','dataLayer',@json($gtmId));</script>
            <!-- End Google Tag Manager -->
        @endif

        @if ($gaId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $gaId))
            <!-- Google tag (gtag.js) -->
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($gaId) }}"></script>
            <script>
                window.dataLayer = window.dataLayer || [];
                function gtag(){dataLayer.push(arguments);}
                gtag('js', new Date());
                gtag('config', @json($gaId));
            </script>
        @endif

        @if ($bingUetId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $bingUetId))
            <!-- Microsoft Advertising / Bing UET Tag -->
            <script>(function(w,d,t,r,u){var f,n,i;w[u]=w[u]||[],f=function(){var o={ti:@json($bingUetId), enableAutoSpaTracking: true};o.q=w[u],w[u]=new UET(o),w[u].push("pageLoad")},n=d.createElement(t),n.src=r,n.async=1,n.onload=n.onreadystatechange=function(){var s=this.readyState;s&&s!=="loaded"&&s!=="complete"||(f(),n.onload=n.onreadystatechange=null)},i=d.getElementsByTagName(t)[0],i.parentNode.insertBefore(n,i)})(window,document,"script","//bat.bing.com/bat.js","uetq");</script>
        @endif

        @if ($clarityId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $clarityId))
            <!-- Microsoft Clarity -->
            <script type="text/javascript">
                (function(c,l,a,r,i,t,y){
                    c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
                    t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
                    y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
                })(window, document, "clarity", "script", @json($clarityId));
            </script>
        @endif

        @if (trim($customHeadScripts) !== '')
            {!! $customHeadScripts !!}
        @endif

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @if ($gtmId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $gtmId))
            <!-- Google Tag Manager (noscript) -->
            <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ urlencode($gtmId) }}"
            height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
            <!-- End Google Tag Manager (noscript) -->
        @endif

        {{-- No server renderer: the same mount element as @inertia, with the page's heading, text and links inside it. --}}
        @if ($fallback !== null)
            <div id="app" data-page="{{ json_encode($page) }}">@include('seo.fallback')</div>
        @else
            @inertia
        @endif

        @if (trim($customBodyScripts) !== '')
            {!! $customBodyScripts !!}
        @endif
    </body>
</html>
