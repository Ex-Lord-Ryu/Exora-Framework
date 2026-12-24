<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Pdf\Engine\TrueType;

/**
 * Your own .ttf fonts, by name. Register once, for example in a service
 * provider, then use the name as a theme's font:
 *
 *   Pdf::font('brand', base_path('resources/fonts/Brand.ttf'), bold: ...);
 *   Pdf::make()->font('brand')
 */
final class Fonts
{
    private const BUILT_IN = ['helvetica', 'times', 'courier'];

    /** @var array<string, array{string, ?string, ?string, ?string}> */
    private static array $families = [];

    /** @var array<string, TrueType> */
    private static array $loaded = [];

    /**
     * A style left out is drawn with the regular font.
     */
    public static function register(string $name, string $regular, ?string $bold = null, ?string $italic = null, ?string $boldItalic = null): void
    {
        $name = strtolower($name);

        if (in_array($name, self::BUILT_IN, true) || preg_match('/^[a-z0-9 _-]+$/', $name) !== 1) {
            throw new PdfException("Choose another name for this font, not [{$name}].");
        }

        foreach ([$regular, $bold, $italic, $boldItalic] as $path) {
            if ($path !== null && !is_file($path)) {
                throw new PdfException("Font file not found: {$path}");
            }
        }

        self::$families[$name] = [$regular, $bold, $italic, $boldItalic];
    }

    public static function has(string $name): bool
    {
        return isset(self::$families[strtolower($name)]);
    }

    /**
     * @internal
     */
    public static function face(string $name, bool $bold, bool $italic): TrueType
    {
        $family = self::$families[strtolower($name)]
            ?? throw new PdfException("Unknown font [{$name}]. Use helvetica, times, courier, or register yours with Pdf::font().");
        $path = $family[($bold ? 1 : 0) + ($italic ? 2 : 0)] ?? ($bold ? $family[1] : null) ?? $family[0];

        return self::$loaded[$path] ??= TrueType::load($path);
    }
}
