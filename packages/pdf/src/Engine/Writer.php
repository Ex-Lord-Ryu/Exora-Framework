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
        return $this->fonts[$font->name] ??= 'F' . (count($this->fonts) + 1);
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
            $fonts .= "/{$resource} " . $add("<< /Type /Font /Subtype /Type1 /BaseFont /{$name} /Encoding /WinAnsiEncoding >>") . ' 0 R ';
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

    private static function stream(string $dictionary, string $data): string
    {
        return "<< {$dictionary} /Length " . strlen($data) . " >>\nstream\n{$data}\nendstream";
    }
}
