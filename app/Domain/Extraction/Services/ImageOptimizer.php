<?php

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Data\OptimizedImage;
use App\Domain\Extraction\Exceptions\ImageRejectedException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

/**
 * Turns untrusted image bytes into a clean WebP, or refuses them. See docs/SCREENSHOTS.md.
 *
 * Order matters: size cap -> magic-byte sniff (the declared Content-Type is never trusted) -> SVG refusal -> dimension
 * check from the HEADER ONLY (a 30000x30000 PNG a few hundred bytes long is rejected before any pixel is allocated)
 * -> decode -> scale down -> re-encode. Re-encoding drops every trailing byte and every metadata block, so a polyglot
 * (valid image + HTML/zip appended) or an EXIF/XMP payload cannot survive into storage. GIFs are structure-checked
 * first (one frame only, frame inside the logical screen) and decoded first-frame-only; animated GIFs are refused
 * (`animated_gif`) because frame coalescing can exhaust memory.
 *
 * Supported inputs: PNG, JPEG, GIF (single frame only; animated = rejected), WebP, ICO (PNG or BMP payload; decoded here because GD cannot read ICO).
 */
class ImageOptimizer
{
    /** Hard cap on either edge of an INPUT image. 4096x4096 truecolor is ~64MB of pixels: safe under memory_limit. */
    public const MAX_EDGE = 4096;

    public const QUALITY = 80;

    /** profile => [max input bytes, max output edge (null = keep)] */
    private const PROFILES = [
        'screenshot' => [10 * 1024 * 1024, null],
        'logo' => [2 * 1024 * 1024, 512],
        'favicon' => [2 * 1024 * 1024, 512],
        'og-image' => [2 * 1024 * 1024, 1200],
    ];

    /** Hard cap on decoded pixels (width x height), independent of the per-edge cap. */
    public const MAX_PIXELS = 16_777_216;

    /** Decoding needs roughly 4 bytes per pixel plus a working copy; require this multiple of headroom. */
    private const BYTES_PER_PIXEL_BUDGET = 12;

    private const ICO_MAX_ENTRIES = 64;

    public function __construct(private readonly ?ImageManager $manager = null) {}

    /** @throws ImageRejectedException */
    public function optimize(string $bytes, string $profile): OptimizedImage
    {
        [$maxBytes, $maxOut] = self::PROFILES[$profile] ?? self::PROFILES['logo'];
        $image = $this->decode($bytes, $maxBytes);
        if ($maxOut !== null && ($image->width() > $maxOut || $image->height() > $maxOut)) {
            $image = $image->scaleDown($maxOut, $maxOut);
        }

        return $this->encode($image);
    }

    /** @throws ImageRejectedException */
    public function thumbnail(string $bytes, int $width = 640): OptimizedImage
    {
        $image = $this->decode($bytes, self::PROFILES['screenshot'][0]);
        if ($image->width() > $width) {
            $image = $image->scaleDown(width: $width);
        }

        return $this->encode($image);
    }

    private function encode(ImageInterface $image): OptimizedImage
    {
        try {
            $out = $image->toWebp(self::QUALITY)->toString();

            return new OptimizedImage($out, $image->width(), $image->height());
        } catch (Throwable) {
            throw new ImageRejectedException('encode_failed');
        }
    }

    private function decode(string $bytes, int $maxBytes): ImageInterface
    {
        if (strlen($bytes) > $maxBytes) {
            throw new ImageRejectedException('too_large');
        }
        $type = $this->sniff($bytes);
        if ($type === 'gif') {
            $this->assertSingleFrameGif($bytes);
        }
        if ($type === 'ico') {
            $bytes = $this->icoToPng($bytes);
            $type = 'png';
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
            throw new ImageRejectedException('bad_dimensions');
        }
        if ($info[0] > self::MAX_EDGE || $info[1] > self::MAX_EDGE || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new ImageRejectedException('dimensions_too_large');
        }
        $this->assertMemoryHeadroom($info[0] * $info[1]);
        $expected = ['png' => IMAGETYPE_PNG, 'jpeg' => IMAGETYPE_JPEG, 'gif' => IMAGETYPE_GIF, 'webp' => IMAGETYPE_WEBP][$type];
        if ($info[2] !== $expected) {
            throw new ImageRejectedException('unsupported_type');
        }

        try {
            // decodeAnimation: false = first frame only. The default coalesces EVERY frame onto a full-size truecolor canvas,
            // which let a 12KB GIF exhaust memory (uncatchable fatal).
            return ($this->manager ?? new ImageManager(new Driver, decodeAnimation: false))->read($bytes);
        } catch (Throwable) {
            throw new ImageRejectedException('decode_failed');
        }
    }

    /** @throws ImageRejectedException when decoding $pixels would not fit comfortably in the remaining memory */
    private function assertMemoryHeadroom(int $pixels): void
    {
        $limit = $this->memoryLimitBytes();
        if ($limit > 0 && $pixels * self::BYTES_PER_PIXEL_BUDGET > $limit - memory_get_usage(true)) {
            throw new ImageRejectedException('insufficient_memory');
        }
    }

    private function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return 0;
        }
        $n = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /**
     * Walks the GIF block structure WITHOUT decoding any pixels. Rejects animation (more than one image descriptor), a
     * logical screen or frame beyond the dimension caps, and a frame that does not fit inside the logical screen.
     *
     * @throws ImageRejectedException
     */
    private function assertSingleFrameGif(string $b): void
    {
        $len = strlen($b);
        if ($len < 13) {
            throw new ImageRejectedException('decode_failed');
        }
        $screen = unpack('vw/vh/Cflags', substr($b, 6, 5));
        if ($screen['w'] < 1 || $screen['h'] < 1 || $screen['w'] > self::MAX_EDGE || $screen['h'] > self::MAX_EDGE || $screen['w'] * $screen['h'] > self::MAX_PIXELS) {
            throw new ImageRejectedException('dimensions_too_large');
        }
        $pos = 13 + (($screen['flags'] & 0x80) ? 3 * (1 << (($screen['flags'] & 7) + 1)) : 0);
        $frames = 0;
        while ($pos < $len) {
            $marker = ord($b[$pos]);
            if ($marker === 0x3B) { // trailer
                break;
            }
            if ($marker === 0x21) { // extension: label + sub-blocks
                $pos = $this->skipGifSubBlocks($b, $pos + 2);
            } elseif ($marker === 0x2C) { // image descriptor
                if ($pos + 10 > $len) {
                    throw new ImageRejectedException('decode_failed');
                }
                $f = unpack('vleft/vtop/vw/vh/Cflags', substr($b, $pos + 1, 9));
                if (++$frames > 1) {
                    throw new ImageRejectedException('animated_gif');
                }
                if ($f['w'] < 1 || $f['h'] < 1 || $f['left'] + $f['w'] > $screen['w'] || $f['top'] + $f['h'] > $screen['h']) {
                    throw new ImageRejectedException('bad_dimensions');
                }
                $pos += 10 + (($f['flags'] & 0x80) ? 3 * (1 << (($f['flags'] & 7) + 1)) : 0);
                $pos = $this->skipGifSubBlocks($b, $pos + 1); // skip the LZW minimum code size byte, then data
            } else {
                throw new ImageRejectedException('decode_failed');
            }
        }
        if ($frames === 0) {
            throw new ImageRejectedException('decode_failed');
        }
    }

    private function skipGifSubBlocks(string $b, int $pos): int
    {
        $len = strlen($b);
        while ($pos < $len) {
            $size = ord($b[$pos]);
            $pos += 1 + $size;
            if ($size === 0) {
                return $pos;
            }
        }

        return $len; // truncated: the caller's loop ends and the decode step rejects it
    }

    /** @return 'png'|'jpeg'|'gif'|'webp'|'ico' */
    private function sniff(string $b): string
    {
        if (str_starts_with($b, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (str_starts_with($b, "\xFF\xD8\xFF")) {
            return 'jpeg';
        }
        if (str_starts_with($b, 'GIF87a') || str_starts_with($b, 'GIF89a')) {
            return 'gif';
        }
        if (strlen($b) > 12 && str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (str_starts_with($b, "\x00\x00\x01\x00")) {
            return 'ico';
        }
        $head = ltrim(substr($b, 0, 4096), "\xEF\xBB\xBF \t\r\n");
        if ($head !== '' && $head[0] === '<' && (stripos($head, '<svg') !== false || stripos($head, 'image/svg') !== false)) {
            throw new ImageRejectedException('svg_not_supported');
        }

        throw new ImageRejectedException('unsupported_type');
    }

    /**
     * ICO -> PNG bytes of the largest entry. PNG payloads are passed through for the normal checks; BMP payloads
     * (32/24/8/4/1 bpp, uncompressed) are rebuilt pixel by pixel because GD has no ICO reader.
     */
    private function icoToPng(string $b): string
    {
        $len = strlen($b);
        if ($len < 22) {
            throw new ImageRejectedException('decode_failed');
        }
        $count = unpack('v', substr($b, 4, 2))[1];
        if ($count < 1 || $count > self::ICO_MAX_ENTRIES || $len < 6 + 16 * $count) {
            throw new ImageRejectedException('decode_failed');
        }
        $best = null;
        for ($i = 0; $i < $count; $i++) {
            $e = unpack('Cw/Ch/Ccolors/Cres/vplanes/vbpp/Vsize/Voffset', substr($b, 6 + 16 * $i, 16));
            $w = $e['w'] ?: 256;
            $h = $e['h'] ?: 256;
            if ($e['size'] < 1 || $len < $e['offset'] + $e['size']) {
                continue;
            }
            if ($best === null || $w * $h > $best['area']) {
                $best = ['area' => $w * $h, 'size' => $e['size'], 'offset' => $e['offset']];
            }
        }
        if ($best === null) {
            throw new ImageRejectedException('decode_failed');
        }
        $payload = substr($b, $best['offset'], $best['size']);
        if (str_starts_with($payload, "\x89PNG\r\n\x1a\n")) {
            return $payload;
        }

        return $this->dibToPng($payload);
    }

    private function dibToPng(string $d): string
    {
        if (strlen($d) < 40) {
            throw new ImageRejectedException('decode_failed');
        }
        $h = unpack('VhdrSize/lwidth/lheight/vplanes/vbpp/Vcompression/VimageSize/lxppm/lyppm/Vused/Vimportant', substr($d, 0, 40));
        $w = $h['width'];
        $ht = intdiv(abs($h['height']), 2); // ICO stores XOR + AND mask heights
        $bpp = $h['bpp'];
        if ($h['hdrSize'] !== 40 || $h['compression'] !== 0 || $w < 1 || $ht < 1 || $w > 256 || $ht > 256 || ! in_array($bpp, [1, 4, 8, 24, 32], true)) {
            throw new ImageRejectedException('decode_failed');
        }
        $paletteSize = $bpp <= 8 ? ($h['used'] ?: (1 << $bpp)) : 0;
        $palette = [];
        for ($i = 0; $i < $paletteSize; $i++) {
            $p = substr($d, 40 + 4 * $i, 4);
            if (strlen($p) < 4) {
                throw new ImageRejectedException('decode_failed');
            }
            $palette[$i] = [ord($p[2]), ord($p[1]), ord($p[0])];
        }
        $pixelOffset = 40 + 4 * $paletteSize;
        $stride = intdiv($w * $bpp + 31, 32) * 4;
        $maskStride = intdiv($w + 31, 32) * 4;
        $maskOffset = $pixelOffset + $stride * $ht;
        if (strlen($d) < $pixelOffset + $stride * $ht) {
            throw new ImageRejectedException('decode_failed');
        }
        $hasMask = strlen($d) >= $maskOffset + $maskStride * $ht;

        $im = imagecreatetruecolor($w, $ht);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $anyAlpha = false;
        if ($bpp === 32) {
            for ($y = 0; $y < $ht && ! $anyAlpha; $y++) {
                $row = substr($d, $pixelOffset + $stride * $y, $stride);
                for ($x = 0; $x < $w; $x++) {
                    if ($row[4 * $x + 3] !== "\x00") {
                        $anyAlpha = true;
                        break;
                    }
                }
            }
        }
        for ($y = 0; $y < $ht; $y++) {
            $srcY = $ht - 1 - $y; // bottom-up
            $row = substr($d, $pixelOffset + $stride * $srcY, $stride);
            $mask = $hasMask ? substr($d, $maskOffset + $maskStride * $srcY, $maskStride) : '';
            for ($x = 0; $x < $w; $x++) {
                $a = 0; // GD alpha: 0 opaque .. 127 transparent
                switch ($bpp) {
                    case 32:
                        [$r, $g, $bl] = [ord($row[4 * $x + 2]), ord($row[4 * $x + 1]), ord($row[4 * $x])];
                        if ($anyAlpha) {
                            $a = 127 - intdiv(ord($row[4 * $x + 3]) * 127, 255);
                        }
                        break;
                    case 24:
                        [$r, $g, $bl] = [ord($row[3 * $x + 2]), ord($row[3 * $x + 1]), ord($row[3 * $x])];
                        break;
                    default:
                        $perByte = intdiv(8, $bpp);
                        $byte = ord($row[intdiv($x, $perByte)]);
                        $shift = 8 - $bpp * (($x % $perByte) + 1);
                        $idx = ($byte >> $shift) & ((1 << $bpp) - 1);
                        [$r, $g, $bl] = $palette[$idx] ?? [0, 0, 0];
                }
                if ($mask !== '' && ($bpp !== 32 || ! $anyAlpha)) {
                    if ((ord($mask[intdiv($x, 8)]) >> (7 - ($x % 8))) & 1) {
                        $a = 127;
                    }
                }
                imagesetpixel($im, $x, $y, imagecolorallocatealpha($im, $r, $g, $bl, $a));
            }
        }
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }
}
