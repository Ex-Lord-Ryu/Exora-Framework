<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Pdf\Engine\Qr;

/**
 * A QR code for a web page, with the same maker the PDFs use:
 *
 *   {!! QrCode::svg('https://example.com', 200) !!}
 */
class QrCode
{
    /**
     * Black on white with its margin, so it also scans on a dark page. Nothing
     * of the text ends up in the markup as text.
     */
    public static function svg(string $data, int $pixels = 200): string
    {
        $matrix = Qr::matrix($data);
        $size = count($matrix) + 8;
        $path = '';

        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $pixels . '" height="' . $pixels . '" viewBox="0 0 ' . $size . ' ' . $size
            . '" shape-rendering="crispEdges" role="img" aria-label="QR"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
    }
}
