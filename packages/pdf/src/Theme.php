<?php

declare(strict_types=1);

namespace Exora\Pdf;

/**
 * Colours, type, and spacing of a document. Start from a built-in one and
 * change what you need:
 *
 *   Theme::clean()->with(['accent' => '#1d4ed8', 'font' => 'times'])
 *
 * Font sizes are in points, margins and padding in millimetres.
 */
final class Theme
{
    public string $font = 'helvetica';

    public float $size = 10;

    public float $titleSize = 20;

    public float $headingSize = 12;

    public float $lineHeight = 1.35;

    public float $margin = 15;

    public float $gap = 3;

    public float $cellPadding = 2;

    public string $text = '#111111';

    public string $muted = '#666666';

    public string $accent = '#111111';

    public string $border = '#d4d4d4';

    public string $headFill = '#f2f2f2';

    public string $headText = '#111111';

    /** Fill of every second row, or "" for none. */
    public string $stripe = '';

    /** "lines" between rows, a full "grid", or "none". */
    public string $borders = 'lines';

    public static function clean(): self
    {
        return new self();
    }

    public static function bold(): self
    {
        return self::clean()->with([
            'titleSize' => 26, 'headingSize' => 13, 'headFill' => '#111111', 'headText' => '#ffffff',
            'stripe' => '#f5f5f5', 'borders' => 'none', 'cellPadding' => 2.4,
        ]);
    }

    public static function compact(): self
    {
        return self::clean()->with([
            'size' => 8, 'titleSize' => 14, 'headingSize' => 9.5, 'lineHeight' => 1.25,
            'margin' => 10, 'gap' => 2, 'cellPadding' => 1.2, 'borders' => 'grid',
        ]);
    }

    public static function named(string $name): self
    {
        return match ($name) {
            'clean' => self::clean(),
            'bold' => self::bold(),
            'compact' => self::compact(),
            default => throw new PdfException("Unknown theme [{$name}]. Use clean, bold, compact, or a Theme object."),
        };
    }

    /**
     * A copy with some settings changed.
     *
     * @param array<string, float|int|string> $settings
     */
    public function with(array $settings): self
    {
        $theme = clone $this;

        foreach ($settings as $name => $value) {
            if (!property_exists($theme, $name)) {
                throw new PdfException("Unknown theme setting [{$name}].");
            }

            // PHP refuses a wrong type itself (strict_types).
            $theme->{$name} = $value;
        }

        return $theme;
    }
}
