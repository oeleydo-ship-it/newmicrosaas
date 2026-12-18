@php
    $siteName = config('app.name', 'NewMicroSaaS');
    $homeTitle = $siteName.' — Discover the Best Micro-SaaS & AI Tools';
    $homeDescription = 'Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches.';
    $ogImage = '';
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
        $ogImage = trim((string) $siteSettings->get('seo_default_og_image', ''));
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

    $resolvedOgImage = $resolveAssetUrl($ogImage ?: $logoUrl ?: '/og-image.png');
    $resolvedLogoUrl = $resolveAssetUrl($logoUrl);
    $canonicalUrl = url()->current();
    $siteUrl = url('/');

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

        <title inertia>{{ $homeTitle }}</title>
        <meta head-key="description" name="description" content="{{ $homeDescription }}">
        <link head-key="canonical" rel="canonical" href="{{ $canonicalUrl }}">
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">

        <meta head-key="og:site_name" property="og:site_name" content="{{ $siteName }}">
        <meta head-key="og:type" property="og:type" content="website">
        <meta head-key="og:title" property="og:title" content="{{ $homeTitle }}">
        <meta head-key="og:description" property="og:description" content="{{ $homeDescription }}">
        <meta head-key="og:url" property="og:url" content="{{ $canonicalUrl }}">
        @if ($resolvedOgImage !== '')
            <meta head-key="og:image" property="og:image" content="{{ $resolvedOgImage }}">
        @endif

        <meta head-key="twitter:card" name="twitter:card" content="{{ $resolvedOgImage !== '' ? 'summary_large_image' : 'summary' }}">
        <meta head-key="twitter:title" name="twitter:title" content="{{ $homeTitle }}">
        <meta head-key="twitter:description" name="twitter:description" content="{{ $homeDescription }}">
        @if ($resolvedOgImage !== '')
            <meta head-key="twitter:image" name="twitter:image" content="{{ $resolvedOgImage }}">
        @endif

        @if ($googleVerify !== '')
            <meta name="google-site-verification" content="{{ $googleVerify }}">
        @endif
        @if ($bingVerify !== '')
            <meta name="msvalidate.01" content="{{ $bingVerify }}">
        @endif

        <script type="application/ld+json">{!! json_encode($globalJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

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

        @inertia

        @if (trim($customBodyScripts) !== '')
            {!! $customBodyScripts !!}
        @endif
    </body>
</html>
