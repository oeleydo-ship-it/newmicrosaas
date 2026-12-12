<?php

namespace Tests\Support\Images;

/** Builds tiny real image files in memory (GD) plus hostile variants. No files on disk, no network. */
final class ImageFixtures
{
    public static function png(int $w = 64, int $h = 48, bool $alpha = false): string
    {
        $im = imagecreatetruecolor($w, $h);
        if ($alpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 10, 120, 200, 64));
        } else {
            imagefill($im, 0, 0, imagecolorallocate($im, 10, 120, 200));
        }
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    public static function jpeg(int $w = 64, int $h = 48): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 40, 40));
        ob_start();
        imagejpeg($im, null, 85);

        return (string) ob_get_clean();
    }

    public static function webp(int $w = 64, int $h = 48): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 40, 200, 40));
        ob_start();
        imagewebp($im, null, 80);

        return (string) ob_get_clean();
    }

    public static function gif(int $w = 64, int $h = 48): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 90, 90, 90));
        ob_start();
        imagegif($im);

        return (string) ob_get_clean();
    }

    /** ICO whose single entry is an embedded PNG (the modern favicon encoding). */
    public static function icoPng(int $size = 32): string
    {
        $png = self::png($size, $size, true);

        return pack('vvv', 0, 1, 1).pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($png), 22).$png;
    }

    /** ICO whose single entry is a classic 32-bit BMP (DIB) with an AND mask. */
    public static function icoBmp(int $size = 16): string
    {
        $pixels = '';
        for ($y = 0; $y < $size; $y++) { // bottom-up BGRA
            for ($x = 0; $x < $size; $x++) {
                $pixels .= "\x20\x80\xE0\xFF"; // B G R A
            }
        }
        $maskRow = str_repeat("\x00", (int) (ceil($size / 32) * 4));
        $mask = str_repeat($maskRow, $size);
        $dib = pack('VVVvvVVVVVV', 40, $size, $size * 2, 1, 32, 0, strlen($pixels) + strlen($mask), 0, 0, 0, 0).$pixels.$mask;

        return pack('vvv', 0, 1, 1).pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($dib), 22).$dib;
    }

    /** A real tiny PNG whose IHDR claims $w x $h (a decompression-bomb header). */
    public static function pngClaiming(int $w, int $h): string
    {
        $png = self::png(4, 4);
        $ihdrData = pack('NN', $w, $h).substr($png, 24, 5);
        $crc = pack('N', crc32('IHDR'.$ihdrData));

        return substr($png, 0, 16).$ihdrData.$crc.substr($png, 33);
    }

    public static function svg(): string
    {
        return '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script><rect width="10" height="10"/></svg>';
    }

    /** Hand-built GIF: $w x $h logical screen with $frames 1x1 frames (or custom frame size). Tiny file, huge canvas. */
    public static function gifFrames(int $w, int $h, int $frames, int $frameW = 1, int $frameH = 1): string
    {
        $out = 'GIF89a'.pack('vvCCC', $w, $h, 0x80, 0, 0)."\xff\xff\xff\x00\x00\x00";
        for ($i = 0; $i < $frames; $i++) {
            $out .= "!\xf9\x04\x01\x00\x00\x00\x00".',' .pack('vvvvC', 0, 0, $frameW, $frameH, 0)."\x02\x02D\x01\x00";
        }

        return $out.';';
    }
}
