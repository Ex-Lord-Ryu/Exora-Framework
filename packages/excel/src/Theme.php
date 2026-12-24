<?php

declare(strict_types=1);

namespace Exora\Excel;

/**
 * The look of a workbook. Start from a built-in one and change what you need:
 *
 *   Theme::clean()->with(['headFill' => '#1d4ed8', 'headText' => '#ffffff'])
 */
final class Theme
{
    public string $font = 'Calibri';

    public float $size = 11;

    public float $titleSize = 16;

    public string $headFill = '#f2f2f2';

    public string $headText = '#111111';

    /** Fill of every second row, or "" for none. */
    public string $stripe = '';

    public string $border = '#d4d4d4';

    /** "lines" under rows, a full "grid", or "none". */
    public string $borders = 'lines';

    /** One of Excel's PivotTable styles. */
    public string $pivotStyle = 'PivotStyleLight1';

    public static function clean(): self
    {
        return new self();
    }

    public static function bold(): self
    {
        return self::clean()->with(['titleSize' => 20, 'headFill' => '#111111', 'headText' => '#ffffff', 'stripe' => '#f5f5f5', 'borders' => 'none', 'pivotStyle' => 'PivotStyleMedium1']);
    }

    public static function compact(): self
    {
        return self::clean()->with(['size' => 9, 'titleSize' => 12, 'borders' => 'grid', 'pivotStyle' => 'PivotStyleLight15']);
    }

    public static function named(string $name): self
    {
        return match ($name) {
            'clean' => self::clean(),
            'bold' => self::bold(),
            'compact' => self::compact(),
            default => throw new ExcelException("Unknown theme [{$name}]. Use clean, bold, compact, or a Theme object."),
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
                throw new ExcelException("Unknown theme setting [{$name}].");
            }

            // PHP refuses a wrong type itself (strict_types).
            $theme->{$name} = $value;
        }

        return $theme;
    }
}
