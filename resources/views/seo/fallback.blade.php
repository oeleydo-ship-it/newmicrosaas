{{-- Shown until the React page takes over, and to visitors and crawlers without JavaScript (App\Support\Seo\PageFallback). --}}
<div data-server-fallback class="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
    <nav aria-label="Main" class="mb-8 flex flex-wrap gap-4 text-sm text-muted-foreground">
        @foreach (['/' => 'Home', '/products' => 'Products', '/categories' => 'Categories', '/alternatives' => 'Alternatives', '/launches' => 'Launches', '/collections' => 'Collections', '/blog' => 'Blog', '/forum' => 'Forum', '/tools' => 'Free tools'] as $url => $label)
            <a href="{{ $url }}">{{ $label }}</a>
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
    </main>
</div>
