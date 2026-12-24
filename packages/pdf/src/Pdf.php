<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Exora\Core\Application;
use Exora\Http\Response;
use Exora\View\View;

/**
 * make() builds a document in PHP and needs nothing extra. html() and view()
 * turn HTML into a PDF with Dompdf (composer require dompdf/dompdf).
 *
 * For HTML:
 * Nothing is loaded from the network and PHP or JavaScript in the document is
 * not run. Images come from data: URIs or from files under public/.
 * Escape user input in the template as you would for a page.
 */
class Pdf
{
    protected string $paper = 'a4';

    protected string $orientation = 'portrait';

    protected function __construct(protected string $html)
    {
    }

    /**
     * A document built in PHP: text, tables, images, letterhead.
     *
     * @param string|array{int|float, int|float} $paper "A4", "A5", "F4", "Letter", "58mm", "80mm", or [width, height] in mm
     */
    public static function make(string|array $paper = 'A4', string $orientation = 'portrait'): Document
    {
        return new Document($paper, $orientation);
    }

    /**
     * A ready-made document: Pdf::template(new Invoice($data))->download(...).
     * Keep adding to it or change its theme before using it.
     */
    public static function template(Template $template): Document
    {
        $document = new Document($template->paper(), $template->orientation());
        $template->build($document);

        return $document;
    }

    /**
     * Name your own .ttf font, then use it with ->font('name').
     */
    public static function font(string $name, string $regular, ?string $bold = null, ?string $italic = null, ?string $boldItalic = null): void
    {
        Fonts::register($name, $regular, $bold, $italic, $boldItalic);
    }

    public static function html(string $html): self
    {
        return new self($html);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function view(string $name, array $data = []): self
    {
        $view = view($name, $data);

        if (!$view instanceof View) {
            throw new \RuntimeException("Unable to render view [{$name}].");
        }

        return new self($view->render());
    }

    public function paper(string $size, string $orientation = 'portrait'): self
    {
        $this->paper = $size;
        $this->orientation = $orientation;

        return $this;
    }

    public function landscape(): self
    {
        $this->orientation = 'landscape';

        return $this;
    }

    /**
     * The PDF file's bytes.
     */
    public function output(): string
    {
        if (!class_exists(Dompdf::class)) {
            throw new \RuntimeException('PDF needs Dompdf. Run: composer require dompdf/dompdf');
        }

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');

        $app = Application::getInstance();

        if ($app !== null && is_dir($public = $app->basePath('public'))) {
            $options->setChroot([$public]);
        }

        $dompdf = new Dompdf($options);
        $dompdf->setPaper($this->paper, $this->orientation);
        $dompdf->loadHtml($this->html, 'UTF-8');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function save(string $path): void
    {
        if (file_put_contents($path, $this->output(), LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write [{$path}].");
        }
    }

    public function download(string $filename): Response
    {
        return Response::download($this->output(), $filename, 'application/pdf');
    }

    /**
     * Show in the browser instead of saving.
     */
    public function inline(string $filename): Response
    {
        return Response::download($this->output(), $filename, 'application/pdf', inline: true);
    }
}
