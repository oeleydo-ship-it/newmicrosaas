<?php

use App\Domain\Forum\Support\VideoEmbed;

it('recognises YouTube links in their common shapes', function (string $url) {
    $video = VideoEmbed::fromUrl($url);

    expect($video)->not->toBeNull()
        ->and($video['provider'])->toBe('youtube')
        ->and($video['id'])->toBe('dQw4w9WgXcQ')
        ->and($video['embed_url'])->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->and($video['thumbnail_url'])->toBe('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg');
})->with([
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://youtube.com/watch?v=dQw4w9WgXcQ&t=42s&list=PL123',
    'https://m.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://youtu.be/dQw4w9WgXcQ',
    'https://youtu.be/dQw4w9WgXcQ?si=abc',
    'https://www.youtube.com/shorts/dQw4w9WgXcQ',
    'https://www.youtube.com/embed/dQw4w9WgXcQ',
    '  https://www.youtube.com/live/dQw4w9WgXcQ  ',
]);

it('recognises Vimeo and Loom links', function () {
    expect(VideoEmbed::fromUrl('https://vimeo.com/76979871'))
        ->toMatchArray(['provider' => 'vimeo', 'id' => '76979871', 'embed_url' => 'https://player.vimeo.com/video/76979871?dnt=1'])
        ->and(VideoEmbed::fromUrl('https://player.vimeo.com/video/76979871'))->toMatchArray(['provider' => 'vimeo'])
        ->and(VideoEmbed::fromUrl('https://www.loom.com/share/0123456789abcdef0123456789abcdef'))
        ->toMatchArray(['provider' => 'loom', 'embed_url' => 'https://www.loom.com/embed/0123456789abcdef0123456789abcdef']);
});

it('rejects anything that is not a supported video', function (?string $url) {
    expect(VideoEmbed::fromUrl($url))->toBeNull();
})->with([
    'empty' => [''],
    'null' => [null],
    'not a url' => ['just some text'],
    'javascript scheme' => ['javascript:alert(1)//youtube.com/watch?v=dQw4w9WgXcQ'],
    'look-alike host' => ['https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ'],
    'other host' => ['https://evil.test/embed/dQw4w9WgXcQ'],
    'id too short' => ['https://youtu.be/abc'],
    'id with injection' => ['https://www.youtube.com/watch?v=dQw4w9WgX"><'],
    'youtube channel' => ['https://www.youtube.com/@somechannel'],
    'vimeo non-numeric' => ['https://vimeo.com/channels/staffpicks'],
    'loom bad id' => ['https://www.loom.com/share/not-a-real-id'],
    'ftp scheme' => ['ftp://youtu.be/dQw4w9WgXcQ'],
]);

it('only ever embeds from the hosts the CSP allows', function () {
    foreach (['https://youtu.be/dQw4w9WgXcQ', 'https://vimeo.com/76979871', 'https://loom.com/share/0123456789abcdef0123456789abcdef'] as $url) {
        $embed = VideoEmbed::fromUrl($url)['embed_url'];
        $host = 'https://'.parse_url($embed, PHP_URL_HOST);
        expect(VideoEmbed::FRAME_HOSTS)->toContain($host);
    }
});
