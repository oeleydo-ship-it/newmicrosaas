<?php

use App\Domain\Forum\Support\ForumBody;

const UPLOADED_IMG = '/media/forum/img-0123456789abcdef.webp';

it('keeps editor formatting', function () {
    $html = '<h2>Stack</h2><p><strong>Bold</strong>, <em>italic</em>, <s>gone</s> and <code>npm i</code></p>'
        .'<ul><li>one</li></ul><ol><li>two</li></ol><blockquote><p>quoted</p></blockquote>';

    $clean = ForumBody::sanitize($html);

    foreach (['<h2>', '<strong>', '<em>', '<s>', '<code>', '<ul>', '<ol>', '<blockquote>'] as $tag) {
        expect($clean)->toContain($tag);
    }
});

it('removes scripts, iframes, event handlers and javascript links', function () {
    $clean = ForumBody::sanitize(
        '<p onclick="steal()">hi</p><script>alert(1)</script><iframe src="https://evil.test"></iframe>'
        .'<a href="javascript:alert(1)">click</a><img src="'.UPLOADED_IMG.'" onerror="alert(1)">'
    );

    expect($clean)
        ->not->toContain('<script')
        ->not->toContain('alert(1)')
        ->not->toContain('<iframe')
        ->not->toContain('onclick')
        ->not->toContain('onerror')
        ->not->toContain('javascript:')
        ->toContain('click')                       // link text survives, the link is unwrapped
        ->toContain('src="'.UPLOADED_IMG.'"');
});

it('only keeps images uploaded to the forum, and drops figures left empty', function () {
    $clean = ForumBody::sanitize(
        '<figure><img src="https://tracker.test/pixel.gif" alt="x"></figure>'
        .'<p><img src="/media/blog/img-0123456789abcdef.webp"></p>'
        .'<figure><img src="'.UPLOADED_IMG.'" alt="ok"></figure>'
    );

    expect($clean)
        ->not->toContain('tracker.test')
        ->not->toContain('/media/blog/')
        ->toContain(UPLOADED_IMG)
        ->and(substr_count($clean, '<figure>'))->toBe(1);
});

it('marks external links ugc nofollow and opens them in a new tab', function () {
    $clean = ForumBody::sanitize('<p>See <a href="https://example.com" rel="dofollow" target="_self">this</a></p>');

    expect($clean)
        ->toContain('rel="ugc nofollow noopener noreferrer"')
        ->toContain('target="_blank"')
        ->not->toContain('dofollow');
});

it('keeps links to this site as ordinary followed links', function () {
    config(['app.url' => 'https://newmicrosaas.com']);
    $clean = ForumBody::sanitize(
        '<p><a href="/products/acme" rel="nofollow" target="_blank">a</a> '
        .'<a href="https://www.newmicrosaas.com/forum/t/general">b</a> '
        .'<a href="https://newmicrosaas.com.evil.io/x">c</a> '
        .'<a href="//evil.io/x">d</a></p>'
    );

    expect($clean)
        ->toContain('<a href="/products/acme">a</a>')
        ->toContain('<a href="https://www.newmicrosaas.com/forum/t/general">b</a>')
        ->toContain('<a href="https://newmicrosaas.com.evil.io/x" target="_blank" rel="ugc nofollow noopener noreferrer">c</a>')
        ->toContain('<a href="//evil.io/x" target="_blank" rel="ugc nofollow noopener noreferrer">d</a>');
});

it('turns legacy plain text into escaped paragraphs', function () {
    $html = ForumBody::toHtml("If a < b && c > d\nline two\n\nSecond para");

    expect($html)->toBe("<p>If a &lt; b &amp;&amp; c &gt; d<br>\nline two</p>\n<p>Second para</p>");
});

it('treats old text that contains tags as HTML and sanitizes it', function () {
    expect(ForumBody::toHtml('Hello <b>world</b><script>alert(1)</script>'))
        ->toContain('<b>world</b>')
        ->not->toContain('script');
});

it('extracts readable text with spaces between blocks', function () {
    expect(ForumBody::plainText('<p>First&nbsp;para</p><ul><li>a</li><li>b</li></ul><p>Tom &amp; Jerry</p>'))
        ->toBe('First para a b Tom & Jerry')
        ->and(ForumBody::plainText("plain\n\n text"))->toBe('plain text');
});

it('finds the first uploaded image for the feed', function () {
    expect(ForumBody::firstImage('<p>x</p><img src="https://elsewhere.test/a.png"><img src="'.UPLOADED_IMG.'">'))
        ->toBe(UPLOADED_IMG)
        ->and(ForumBody::firstImage('<p>no images</p>'))->toBeNull();
});

it('detects links that leave the site', function () {
    config(['app.url' => 'https://newmicrosaas.test']);

    expect(ForumBody::hasExternalLinks('<a href="/products/x">in</a><a href="#top">anchor</a>'))->toBeFalse()
        ->and(ForumBody::hasExternalLinks('<a href="https://newmicrosaas.test/forum">same host</a>'))->toBeFalse()
        ->and(ForumBody::hasExternalLinks('<a href="https://spam.test">out</a>'))->toBeTrue()
        ->and(ForumBody::hasExternalLinks('<a href="//spam.test">protocol-relative</a>'))->toBeTrue();
});
