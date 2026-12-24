<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

/**
 * Puts pages, fonts, and pictures together as a PDF 1.4 file.
 *
 * @internal
 */
final class Writer
{
    /** @var array<string, string> font name => resource name */
    private array $fonts = [];

    /** @var array<string, TrueType> resource name => your font */
    private array $files = [];

    /** @var array<string, array<int, int>> resource name => glyph => character */
    private array $used = [];

    /** @var list<Picture> */
    private array $pictures = [];

    /** @var list<Page> */
    private array $pages = [];

    public function __construct(private readonly float $width, private readonly float $height)
    {
    }

    public function addPage(): Page
    {
        return $this->pages[] = new Page($this, $this->height);
    }

    /**
     * @return list<Page>
     */
    public function pages(): array
    {
        return $this->pages;
    }

    public function font(Font $font): string
    {
        $resource = $this->fonts[$font->name] ??= 'F' . (count($this->fonts) + 1);

        if ($font->file !== null) {
            $this->files[$resource] = $font->file;
        }

        return $resource;
    }

    /**
     * The operand of a text-showing command, remembering which glyphs of your
     * own fonts are needed.
     */
    public function show(Font $font, string $text): string
    {
        if ($font->file === null) {
            return '(' . self::escape(Font::western($text)) . ')';
        }

        $resource = $this->font($font);
        $hex = '';

        foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
            $code = (int) mb_ord($character, 'UTF-8');
            $glyph = $font->file->glyph($code);
            $this->used[$resource][$glyph] ??= $code;
            $hex .= sprintf('%04X', $glyph);
        }

        return '<' . $hex . '>';
    }

    public function picture(Picture $picture): string
    {
        $index = array_search($picture, $this->pictures, true);

        if ($index === false) {
            $index = count($this->pictures);
            $this->pictures[] = $picture;
        }

        return 'I' . ($index + 1);
    }

    public static function escape(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '\\r', '\\n'], $text);
    }

    /**
     * @param array<string, string> $information document properties, in UTF-8
     */
    public function build(array $information): string
    {
        // 1 catalog, 2 page tree, 3 resources; the rest are numbered as added.
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => ''];
        $add = static function (string $body) use (&$objects): int {
            $objects[] = $body;

            return count($objects);
        };

        $fonts = '';

        foreach ($this->fonts as $name => $resource) {
            $number = isset($this->files[$resource])
                ? $this->embed($this->files[$resource], $this->used[$resource] ?? [], $add)
                : $add("<< /Type /Font /Subtype /Type1 /BaseFont /{$name} /Encoding /WinAnsiEncoding >>");
            $fonts .= "/{$resource} {$number} 0 R ";
        }

        $pictures = '';

        foreach ($this->pictures as $i => $picture) {
            $image = "/Type /XObject /Subtype /Image /Width {$picture->width} /Height {$picture->height}";
            $mask = '';

            if ($picture->alpha !== null) {
                $mask = ' /SMask ' . $add(self::stream("{$image} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode", $picture->alpha)) . ' 0 R';
            }

            $pictures .= '/I' . ($i + 1) . ' ' . $add(self::stream("{$image} {$picture->dictionary}{$mask}", $picture->data)) . ' 0 R ';
        }

        $objects[3] = "<< /Font << {$fonts}>> /XObject << {$pictures}>> /ExtGState << /Faint << /Type /ExtGState /ca 0.12 >> >> >>";
        $kids = '';

        foreach ($this->pages as $page) {
            $stream = $add(function_exists('gzcompress')
                ? self::stream('/Filter /FlateDecode', (string) gzcompress($page->content))
                : self::stream('', $page->content));
            $kids .= $add("<< /Type /Page /Parent 2 0 R /Resources 3 0 R /Contents {$stream} 0 R >>") . ' 0 R ';
        }

        $box = sprintf('[0 0 %.2F %.2F]', $this->width, $this->height);
        $objects[2] = "<< /Type /Pages /Kids [{$kids}] /Count " . count($this->pages) . " /MediaBox {$box} >>";

        $properties = '';

        foreach ($information as $key => $value) {
            // UTF-16 with a byte order mark, so any language reads correctly.
            $properties .= "/{$key} <" . bin2hex("\xFE\xFF" . mb_convert_encoding($value, 'UTF-16BE', 'UTF-8')) . '> ';
        }

        $info = $add("<< {$properties}>>");
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        ksort($offsets);
        $start = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . "trailer\n<< /Size {$size} /Root 1 0 R /Info {$info} 0 R >>\nstartxref\n{$start}\n%%EOF\n";
    }

    /**
     * A TrueType font with only the glyphs used, plus the table that lets
     * readers copy and search the text.
     *
     * @param array<int, int>        $used glyph => character
     * @param \Closure(string): int $add
     */
    private function embed(TrueType $font, array $used, \Closure $add): int
    {
        ksort($used);
        $subset = $font->subset(array_keys($used));
        $compress = function_exists('gzcompress');
        $file = $add(self::stream(
            ($compress ? '/Filter /FlateDecode ' : '') . '/Length1 ' . strlen($subset),
            $compress ? (string) gzcompress($subset) : $subset,
        ));

        // Six letters in front mark a subset.
        $tag = '';

        foreach (str_split(substr(md5($font->name . implode(',', array_keys($used))), 0, 6)) as $digit) {
            $tag .= chr(65 + (int) hexdec($digit));
        }

        $name = $tag . '+' . $font->name;
        $info = $font->descriptor();
        $descriptor = $add(sprintf(
            '<< /Type /FontDescriptor /FontName /%s /Flags %d /FontBBox [%s] /ItalicAngle %.2F /Ascent %d /Descent %d /CapHeight %d /StemV 80 /FontFile2 %d 0 R >>',
            $name,
            $info['flags'],
            implode(' ', $info['box']),
            $info['italicAngle'],
            $info['ascent'],
            $info['descent'],
            $info['capHeight'],
            $file,
        ));
        [$widths, $map] = ['', []];

        foreach ($used as $glyph => $character) {
            $widths .= "{$glyph} [{$font->width($glyph)}] ";
            $map[] = sprintf('<%04X> <%s>', $glyph, strtoupper(bin2hex((string) mb_convert_encoding(mb_chr($character, 'UTF-8'), 'UTF-16BE', 'UTF-8'))));
        }

        $cid = $add("<< /Type /Font /Subtype /CIDFontType2 /BaseFont /{$name} /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> "
            . "/FontDescriptor {$descriptor} 0 R /CIDToGIDMap /Identity /W [{$widths}] >>");
        $cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n"
            . "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
            . "/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";

        foreach (array_chunk($map, 100) as $chunk) {
            $cmap .= count($chunk) . " beginbfchar\n" . implode("\n", $chunk) . "\nendbfchar\n";
        }

        $cmap .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
        $unicode = $add(self::stream('', $cmap));

        return $add("<< /Type /Font /Subtype /Type0 /BaseFont /{$name} /Encoding /Identity-H /DescendantFonts [{$cid} 0 R] /ToUnicode {$unicode} 0 R >>");
    }

    private static function stream(string $dictionary, string $data): string
    {
        return "<< {$dictionary} /Length " . strlen($data) . " >>\nstream\n{$data}\nendstream";
    }
}
