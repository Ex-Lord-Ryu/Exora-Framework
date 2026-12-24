<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Exora\Core\Support\Locale;
use Exora\Http\Request;
use Exora\Http\Response;

class LocaleController
{
    public function update(Request $request, string $locale): Response
    {
        // Back to the page they were on. Only its path is used, so the
        // Referer header cannot send anyone to another site.
        $path = '/' . ltrim((string) parse_url($request->getHeaderLine('Referer'), PHP_URL_PATH), '/\\');
        $response = Response::redirect($path);

        if (!in_array($locale, Locale::available(), true)) {
            return $response;
        }

        return $response->withAddedHeader('Set-Cookie', Locale::COOKIE . '=' . $locale . '; Path=/; Max-Age=31536000; SameSite=Lax; HttpOnly');
    }
}
