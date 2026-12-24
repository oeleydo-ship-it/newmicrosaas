{{-- Shown until the React page takes over, and to visitors and crawlers without JavaScript (App\Support\Seo\PageFallback). --}}
<div data-server-fallback class="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
    <nav aria-label="Main" class="mb-8 flex flex-wrap gap-4 text-sm text-muted-foreground">
        @foreach (['/' => 'Home', '/products' => 'Products', '/categories' => 'Categories', '/alternatives' => 'Alternatives', '/launches' => 'Launches', '/collections' => 'Collections', '/blog' => 'Blog', '/forum' => 'Forum', '/tools' => 'Free tools'] as $url => $label)
            <a href="{{ $url }}">{{ $label }}</a>
        @endforeach
        @foreach ($fallback['nav'] as $link)
            <a href="{{ $link['url'] }}">{{ $link['name'] }}</a>
        @endforeach
    </nav>
    <main class="max-w-3xl space-y-4 text-foreground">
        <h1 class="text-3xl font-semibold tracking-tight">{{ $fallback['heading'] }}</h1>
        @if ($fallback['intro'] !== '')
            <p class="text-muted-foreground">{{ $fallback['intro'] }}</p>
        @endif
        @foreach ($fallback['text'] as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
        {{-- Sanitized in PageFallback. --}}
        @if ($fallback['html'] !== '')
            <div class="space-y-4">{!! $fallback['html'] !!}</div>
        @endif
        @if ($fallback['links'] !== [])
            <ul class="space-y-2">
                @foreach ($fallback['links'] as $link)
                    <li><a href="{{ $link['url'] }}" class="font-medium">{{ $link['name'] }}</a>@if ($link['note'] !== '') <span class="text-sm text-muted-foreground">{{ $link['note'] }}</span>@endif</li>
                @endforeach
            </ul>
        @endif
        @foreach ($fallback['groups'] as $title => $links)
            <h2 class="pt-4 text-lg font-semibold">{{ $title }}</h2>
            <ul class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                @foreach ($links as $link)
                    <li><a href="{{ $link['url'] }}">{{ $link['name'] }}</a></li>
                @endforeach
            </ul>
        @endforeach
    </main>
    <footer class="mt-12 space-y-3 border-t border-border pt-6 text-sm text-muted-foreground">
        @foreach ($fallback['footer'] as $title => $links)
            <nav aria-label="{{ $title }}" class="flex flex-wrap gap-x-4 gap-y-2">
                @foreach ($links as $link)
                    <a href="{{ $link['url'] }}">{{ $link['name'] }}</a>
                @endforeach
            </nav>
        @endforeach
    </footer>
</div>
