<?php

declare(strict_types=1);

namespace Exora\Excel;

/**
 * Collects the looks cells use into a workbook's styles.xml.
 *
 * @internal
 */
final class Styles
{
    /** @var array<string, int> xml => index */
    private array $fonts = [];

    /** @var array<string, int> */
    private array $fills = [];

    /** @var array<string, int> */
    private array $borders = [];

    /** @var array<string, int> format code => id */
    private array $formats = [];

    /** @var array<string, int> */
    private array $cells = [];

    /** @var list<string> */
    private array $differences = [];

    public function __construct(private readonly Theme $theme)
    {
        // Index 0 and the two fills are what Excel expects to find first.
        $this->font(false, false, '', $theme->size);
        $this->index($this->fills, '<fill><patternFill patternType="none"/></fill>');
        $this->index($this->fills, '<fill><patternFill patternType="gray125"/></fill>');
        $this->index($this->borders, '<border><left/><right/><top/><bottom/><diagonal/></border>');
        $this->cell([]);
    }

    /**
     * The number of the style with these settings, for a cell's "s".
     *
     * @param array{format?: string, align?: ?string, wrap?: bool, bold?: bool, italic?: bool, color?: string, fill?: string, size?: float, border?: string} $style
     */
    public function cell(array $style): int
    {
        $format = $this->format($style['format'] ?? '');

        $font = $this->font($style['bold'] ?? false, $style['italic'] ?? false, $style['color'] ?? '', $style['size'] ?? $this->theme->size);
        $fill = 0;

        if (($color = $style['fill'] ?? '') !== '') {
            $fill = $this->index($this->fills, '<fill><patternFill patternType="solid"><fgColor rgb="' . self::color($color) . '"/><bgColor indexed="64"/></patternFill></fill>');
        }

        $border = $this->border($style['border'] ?? 'none');
        $align = $style['align'] ?? null;
        $alignment = '<alignment vertical="top"'
            . (in_array($align, ['left', 'center', 'right'], true) ? ' horizontal="' . $align . '"' : '')
            . (($style['wrap'] ?? false) ? ' wrapText="1"' : '') . '/>';
        $xml = '<xf numFmtId="' . $format . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
            . ' applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">' . $alignment . '</xf>';

        return $this->index($this->cells, $xml);
    }

    /**
     * The id of a number format, 0 for none.
     */
    public function format(string $code): int
    {
        return $code === '' ? 0 : ($this->formats[$code] ??= 164 + count($this->formats));
    }

    /**
     * A look for conditional formatting.
     */
    public function difference(string $fill, string $color = ''): int
    {
        $this->differences[] = '<dxf>'
            . ($color === '' ? '' : '<font><color rgb="' . self::color($color) . '"/></font>')
            . '<fill><patternFill patternType="solid"><bgColor rgb="' . self::color($fill) . '"/></patternFill></fill></dxf>';

        return count($this->differences) - 1;
    }

    public function xml(): string
    {
        $formats = '';

        foreach ($this->formats as $code => $id) {
            $formats .= '<numFmt numFmtId="' . $id . '" formatCode="' . htmlspecialchars((string) $code, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"/>';
        }

        $list = static fn (string $tag, array $items): string => '<' . $tag . ' count="' . count($items) . '">' . implode('', $items) . '</' . $tag . '>';

        return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($formats === '' ? '' : '<numFmts count="' . count($this->formats) . '">' . $formats . '</numFmts>')
            . $list('fonts', array_keys($this->fonts))
            . $list('fills', array_keys($this->fills))
            . $list('borders', array_keys($this->borders))
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . $list('cellXfs', array_keys($this->cells))
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . $list('dxfs', $this->differences)
            . '</styleSheet>';
    }

    private function font(bool $bold, bool $italic, string $color, float $size): int
    {
        return $this->index($this->fonts, '<font>' . ($bold ? '<b/>' : '') . ($italic ? '<i/>' : '')
            . '<sz val="' . $size . '"/>' . ($color === '' ? '' : '<color rgb="' . self::color($color) . '"/>')
            . '<name val="' . htmlspecialchars($this->theme->font, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"/></font>');
    }

    /**
     * "none", "bottom", "top", or "all" sides.
     */
    private function border(string $sides): int
    {
        $xml = '<border>';

        foreach (['left', 'right', 'top', 'bottom'] as $side) {
            $xml .= $sides === 'all' || $sides === $side
                ? '<' . $side . ' style="thin"><color rgb="' . self::color($this->theme->border) . '"/></' . $side . '>'
                : '<' . $side . '/>';
        }

        return $this->index($this->borders, $xml . '<diagonal/></border>');
    }

    /**
     * @param array<string, int> $list
     */
    private function index(array &$list, string $xml): int
    {
        return $list[$xml] ??= count($list);
    }

    private static function color(string $hex): string
    {
        $code = ltrim($hex, '#');
        $code = strlen($code) === 3 ? $code[0] . $code[0] . $code[1] . $code[1] . $code[2] . $code[2] : $code;

        if (strlen($code) !== 6 || !ctype_xdigit($code)) {
            throw new ExcelException("Invalid colour [{$hex}]. Use the form #1a2b3c.");
        }

        return 'FF' . strtoupper($code);
    }
}
