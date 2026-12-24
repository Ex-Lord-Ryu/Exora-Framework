<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\PdfException;

/**
 * Drawing commands of one page. Positions are in points from the top left.
 *
 * @internal
 */
final class Page
{
    public string $content = '';

    public function __construct(private readonly Writer $writer, private readonly float $height)
    {
    }

    /**
     * @param string $text encoded with Font::encode()
     * @param float  $y    the baseline
     */
    public function text(float $x, float $y, string $text, Font $font, float $size, string $color): void
    {
        if ($text === '') {
            return;
        }

        $this->content .= sprintf(
            "BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n",
            $this->writer->font($font),
            $size,
            self::color($color),
            $x,
            $this->height - $y,
            Writer::escape($text),
        );
    }

    /**
     * A rectangle's outline.
     */
    public function frame(float $x, float $y, float $width, float $height, string $color, float $thickness): void
    {
        $this->content .= sprintf("%s RG %.2F w %.2F %.2F %.2F %.2F re S\n", self::color($color), $thickness, $x, $this->height - $y - $height, $width, $height);
    }

    /**
     * Large faint text across the middle of the page, rising to the right.
     *
     * @param string $text encoded with Font::encode()
     */
    public function stamp(string $text, Font $font, float $pageWidth, string $color): void
    {
        $unit = $font->width($text, 1);

        if ($unit <= 0) {
            return;
        }

        $angle = atan2($this->height, $pageWidth);
        $size = min(150.0, 0.7 * hypot($pageWidth, $this->height) / $unit);
        [$cos, $sin] = [cos($angle), sin($angle)];
        $x = $pageWidth / 2 - $cos * $unit * $size / 2 + $sin * $size * 0.35;
        $y = $this->height / 2 - $sin * $unit * $size / 2 - $cos * $size * 0.35;
        $this->content .= sprintf(
            "q /Faint gs BT /%s %.2F Tf %s rg %.4F %.4F %.4F %.4F %.2F %.2F Tm (%s) Tj ET Q\n",
            $this->writer->font($font),
            $size,
            self::color($color),
            $cos,
            $sin,
            -$sin,
            $cos,
            $x,
            $y,
            Writer::escape($text),
        );
    }

    public function fill(float $x, float $y, float $width, float $height, string $color): void
    {
        $this->content .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", self::color($color), $x, $this->height - $y - $height, $width, $height);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color, float $thickness = 0.6, bool $dashed = false): void
    {
        $this->content .= sprintf(
            $dashed ? "%s RG %.2F w [3 2] 0 d %.2F %.2F m %.2F %.2F l S [] 0 d\n" : "%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n",
            self::color($color),
            $thickness,
            $x1,
            $this->height - $y1,
            $x2,
            $this->height - $y2,
        );
    }

    public function picture(Picture $picture, float $x, float $y, float $width, float $height): void
    {
        $this->content .= sprintf(
            "q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n",
            $width,
            $height,
            $x,
            $this->height - $y - $height,
            $this->writer->picture($picture),
        );
    }

    private static function color(string $hex): string
    {
        $code = ltrim($hex, '#');
        $code = strlen($code) === 3 ? $code[0] . $code[0] . $code[1] . $code[1] . $code[2] . $code[2] : $code;

        if (strlen($code) !== 6 || !ctype_xdigit($code)) {
            throw new PdfException("Invalid colour [{$hex}]. Use the form #1a2b3c.");
        }

        return sprintf('%.3F %.3F %.3F', hexdec(substr($code, 0, 2)) / 255, hexdec(substr($code, 2, 2)) / 255, hexdec(substr($code, 4, 2)) / 255);
    }
}
