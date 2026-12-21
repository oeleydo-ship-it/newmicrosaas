<?php

use App\Domain\Extraction\Exceptions\ImageRejectedException;
use App\Domain\Extraction\Services\ImageOptimizer;
use Tests\Support\Images\ImageFixtures;

function optimizer(): ImageOptimizer
{
    return new ImageOptimizer;
}

function isWebp(string $b): bool
{
    return str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP';
}

it('re-encodes png jpeg webp gif and ico (png and bmp payloads) to webp', function (string $kind, string $bytes, int $w, int $h) {
    $out = optimizer()->optimize($bytes, 'logo');

    expect(isWebp($out->bytes))->toBeTrue()
        ->and($out->mime)->toBe('image/webp')
        ->and($out->width)->toBe($w)->and($out->height)->toBe($h)
        ->and($out->sha256)->toBe(hash('sha256', $out->bytes));
    $info = getimagesizefromstring($out->bytes);
    expect([$info[0], $info[1]])->toBe([$w, $h]);
})->with([
    'png' => ['png', fn () => ImageFixtures::png(64, 48, true), 64, 48],
    'jpeg' => ['jpeg', fn () => ImageFixtures::jpeg(80, 40), 80, 40],
    'webp' => ['webp', fn () => ImageFixtures::webp(50, 50), 50, 50],
    'gif' => ['gif', fn () => ImageFixtures::gif(30, 20), 30, 20],
    'ico with png payload' => ['ico', fn () => ImageFixtures::icoPng(32), 32, 32],
    'ico with bmp payload' => ['ico', fn () => ImageFixtures::icoBmp(16), 16, 16],
]);

it('rejects svg, whether or not it has an xml prolog, and says so', function () {
    optimizer()->optimize(ImageFixtures::svg(), 'logo');
})->throws(ImageRejectedException::class, 'svg_not_supported');

it('rejects svg without prolog', function () {
    try {
        optimizer()->optimize('<svg xmlns="http://www.w3.org/2000/svg"/>', 'logo');
        $this->fail('expected rejection');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->toBe('svg_not_supported');
    }
});

it('rejects html and random bytes as unsupported', function (string $bytes) {
    try {
        optimizer()->optimize($bytes, 'logo');
        $this->fail('expected rejection');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->toBe('unsupported_type');
    }
})->with(['html' => ['<html><body>hi</body></html>'], 'junk' => [str_repeat("\x01\x02", 50)], 'empty' => ['']]);

it('rejects oversized input before decoding', function () {
    $big = ImageFixtures::png(8, 8).str_repeat('A', 10 * 1024 * 1024);
    try {
        optimizer()->optimize($big, 'logo');
        $this->fail('expected rejection');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->toBe('too_large');
    }
});

it('rejects a decompression bomb from the header alone, without decoding', function () {
    $bomb = ImageFixtures::pngClaiming(30000, 30000);
    expect(strlen($bomb))->toBeLessThan(500);
    $before = memory_get_peak_usage(true);
    try {
        optimizer()->optimize($bomb, 'logo');
        $this->fail('expected rejection');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->toBe('dimensions_too_large');
    }
    // Decoding 30000x30000 truecolor would need ~3.6GB; we must not have come near it.
    expect(memory_get_peak_usage(true) - $before)->toBeLessThan(64 * 1024 * 1024);
});

it('accepts 8192 and rejects 8193 on either edge', function () {
    $ok = ImageFixtures::pngClaiming(8192, 1);
    // header-only pass: the real data is 4x4 so decode fails AFTER the dimension gate, with a different reason
    try {
        optimizer()->optimize($ok, 'logo');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->not->toBe('dimensions_too_large');
    }
    foreach ([[8193, 1], [1, 8193]] as [$w, $h]) {
        try {
            optimizer()->optimize(ImageFixtures::pngClaiming($w, $h), 'logo');
            $this->fail('expected rejection');
        } catch (ImageRejectedException $e) {
            expect($e->reason)->toBe('dimensions_too_large');
        }
    }
});

it('rejects a corrupt image that passes the header sniff', function () {
    $png = substr(ImageFixtures::png(40, 40), 0, 60); // truncated
    try {
        optimizer()->optimize($png, 'logo');
        $this->fail('expected rejection');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->toBeIn(['decode_failed', 'bad_dimensions']);
    }
});

it('neutralises polyglots: trailing html and zip bytes do not survive re-encoding', function (string $trailer) {
    $evil = ImageFixtures::png(20, 20).$trailer;
    $out = optimizer()->optimize($evil, 'logo');

    expect(isWebp($out->bytes))->toBeTrue()
        ->and($out->bytes)->not->toContain('<script')
        ->and($out->bytes)->not->toContain('PK'."\x03\x04")
        ->and($out->bytes)->not->toContain('alert(1)');
})->with([
    'html' => ['<html><script>alert(1)</script></html>'],
    'zip' => ["PK\x03\x04".str_repeat('x', 40)],
]);

it('strips exif and other metadata', function () {
    $jpeg = ImageFixtures::jpeg(40, 40);
    $exif = "\xFF\xE1".pack('n', 2 + 6 + 14)."Exif\0\0SECRETGPSDATA";
    $jpeg = substr($jpeg, 0, 2).$exif.substr($jpeg, 2);

    $out = optimizer()->optimize($jpeg, 'og-image');

    expect($out->bytes)->not->toContain('SECRETGPSDATA')->and($out->bytes)->not->toContain('Exif');
});

it('scales large logos down but never up', function () {
    $big = optimizer()->optimize(ImageFixtures::png(1000, 500), 'logo');
    expect($big->width)->toBe(512)->and($big->height)->toBe(256);

    $small = optimizer()->optimize(ImageFixtures::png(40, 40), 'logo');
    expect($small->width)->toBe(40);
});

it('builds a 640px wide thumbnail for screenshots', function () {
    $shot = optimizer()->optimize(ImageFixtures::png(1440, 900), 'screenshot');
    expect($shot->width)->toBe(1440);

    $thumb = optimizer()->thumbnail(ImageFixtures::png(1440, 900), 640);
    expect($thumb->width)->toBe(640)->and($thumb->height)->toBe(400)->and(isWebp($thumb->bytes))->toBeTrue();
});

it('rejects animated gifs by block structure without decoding (21 frames on a 4096x4096 canvas)', function () {
    $gif = ImageFixtures::gifFrames(4096, 4096, 21);
    expect(strlen($gif))->toBeLessThan(2000);
    $before = memory_get_peak_usage(true);

    try {
        optimizer()->optimize($gif, 'logo');
        $this->fail('expected rejection');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->toBe('animated_gif');
    }
    expect(memory_get_peak_usage(true) - $before)->toBeLessThan(64 * 1024 * 1024);
});

it('decodes a single-frame gif on a big canvas as first frame only within a small memory delta', function () {
    $before = memory_get_peak_usage(true);
    $out = optimizer()->optimize(ImageFixtures::gifFrames(1024, 1024, 1), 'logo');

    expect($out->width)->toBeLessThanOrEqual(512)->and(memory_get_peak_usage(true) - $before)->toBeLessThan(64 * 1024 * 1024);
});

it('rejects a gif frame that exceeds its logical screen, and screens over the caps', function (string $gif, string $reason) {
    try {
        optimizer()->optimize($gif, 'logo');
        $this->fail('expected rejection');
    } catch (ImageRejectedException $e) {
        expect($e->reason)->toBe($reason);
    }
})->with([
    'frame bigger than screen' => [fn () => ImageFixtures::gifFrames(10, 10, 1, 20, 20), 'bad_dimensions'],
    'screen over 8192' => [fn () => ImageFixtures::gifFrames(8200, 10, 1), 'dimensions_too_large'],
    'truncated structure' => [fn () => substr(ImageFixtures::gifFrames(10, 10, 1), 0, 15), 'decode_failed'],
]);
