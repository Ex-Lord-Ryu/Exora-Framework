<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\PdfException;

/**
 * A picture ready to be embedded. JPG and plain PNG go in as they are; other
 * pictures (transparent PNG, WebP, GIF) are converted with ext-gd.
 *
 * @internal
 */
final class Picture
{
    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly string $dictionary,
        public readonly string $data,
        public readonly ?string $alpha = null,
    ) {
    }

    /**
     * @param string $source a file path, or the picture's bytes
     */
    public static function load(string $source): self
    {
        $isBytes = str_starts_with($source, "\x89PNG") || str_starts_with($source, "\xFF\xD8\xFF");

        if (!$isBytes) {
            // Local files only: nothing is fetched from the network.
            if (str_contains($source, '://') || str_contains($source, "\0") || !is_file($source)) {
                throw new PdfException('Image not found: ' . substr($source, 0, 200));
            }

            $source = (string) file_get_contents($source);
        }

        $info = @getimagesizefromstring($source);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new PdfException('This file is not an image the PDF can show.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $space = match ($info['channels'] ?? 3) {
                1 => '/DeviceGray',
                4 => '/DeviceCMYK /Decode [1 0 1 0 1 0 1 0]',
                default => '/DeviceRGB',
            };

            return new self($info[0], $info[1], "/ColorSpace {$space} /BitsPerComponent 8 /Filter /DCTDecode", $source);
        }

        if ($info[2] === IMAGETYPE_PNG && ($plain = self::plainPng($source)) !== null) {
            return $plain;
        }

        return self::converted($source, $info[0] * $info[1]);
    }

    /**
     * A PNG without transparency or interlacing is already what PDF expects.
     */
    private static function plainPng(string $png): ?self
    {
        $header = unpack('Nwidth/Nheight/Cdepth/Ctype/Ccompression/Cfilter/Cinterlace', substr($png, 16, 13));

        if ($header === false || $header['depth'] > 8 || $header['interlace'] !== 0 || !in_array($header['type'], [0, 2, 3], true)) {
            return null;
        }

        [$data, $palette, $offset] = ['', '', 8];

        while ($offset + 8 <= strlen($png)) {
            $length = (ord($png[$offset]) << 24) | (ord($png[$offset + 1]) << 16) | (ord($png[$offset + 2]) << 8) | ord($png[$offset + 3]);
            $type = substr($png, $offset + 4, 4);

            if ($type === 'tRNS') {
                return null;
            }

            if ($type === 'IDAT') {
                $data .= substr($png, $offset + 8, $length);
            } elseif ($type === 'PLTE') {
                $palette = substr($png, $offset + 8, $length);
            }

            $offset += 12 + $length;
        }

        if ($data === '' || ($header['type'] === 3 && $palette === '')) {
            return null;
        }

        $colors = $header['type'] === 2 ? 3 : 1;
        $space = match ($header['type']) {
            0 => '/DeviceGray',
            2 => '/DeviceRGB',
            default => '[/Indexed /DeviceRGB ' . (intdiv(strlen($palette), 3) - 1) . ' <' . bin2hex($palette) . '>]',
        };

        return new self(
            (int) $header['width'],
            (int) $header['height'],
            "/ColorSpace {$space} /BitsPerComponent {$header['depth']} /Filter /FlateDecode "
                . "/DecodeParms << /Predictor 15 /Colors {$colors} /BitsPerComponent {$header['depth']} /Columns {$header['width']} >>",
            $data,
        );
    }

    private static function converted(string $source, int $pixels): self
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('gzcompress')) {
            throw new PdfException('This picture needs the gd and zlib extensions. A JPG works without them.');
        }

        // Read pixel by pixel below, so keep it to what a logo or photo needs.
        if ($pixels > 4_000_000) {
            throw new PdfException('This picture is too large for a PDF. Shrink it first, for example with Exora\\Image\\Image.');
        }

        $image = @imagecreatefromstring($source);

        if ($image === false) {
            throw new PdfException('This image is damaged and cannot be read.');
        }

        imagepalettetotruecolor($image);
        [$width, $height] = [imagesx($image), imagesy($image)];
        [$colors, $alpha, $transparent] = ['', '', false];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixel = (int) imagecolorat($image, $x, $y);
                $opacity = 127 - (($pixel >> 24) & 0x7F);
                $transparent = $transparent || $opacity < 127;
                $colors .= chr(($pixel >> 16) & 0xFF) . chr(($pixel >> 8) & 0xFF) . chr($pixel & 0xFF);
                $alpha .= chr(intdiv($opacity * 255, 127));
            }
        }

        return new self(
            $width,
            $height,
            '/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode',
            (string) gzcompress($colors),
            $transparent ? (string) gzcompress($alpha) : null,
        );
    }
}
