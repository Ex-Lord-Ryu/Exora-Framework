<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Http\Response;
use Exora\Pdf\Blocks\LineBlock;
use Exora\Pdf\Blocks\TextBlock;
use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;
use Exora\Pdf\Engine\Writer;

/**
 * A PDF built in PHP, without Dompdf.
 *
 *   return Pdf::make('A4')
 *       ->theme('clean')
 *       ->header(['name' => 'Toko Maju', 'address' => 'Jl. Melati 1'])
 *       ->title('Invoice')
 *       ->table($items, ['name' => 'Item', 'price' => Column::money('Price')])
 *       ->download('invoice.pdf');
 */
class Document extends Content
{
    /** Paper in millimetres, portrait. A roll has no height of its own. */
    private const PAPERS = [
        'a4' => [210, 297], 'a5' => [148, 210], 'f4' => [210, 330], 'letter' => [215.9, 279.4],
        '58mm' => [58, 0], '80mm' => [80, 0],
    ];

    private Theme $theme;

    private float $width;

    private float $height;

    private ?Content $header = null;

    private bool $headerEveryPage = true;

    private string $footer = '';

    private ?bool $numbered = null;

    private string $numberFormat = '';

    /** @var array<string, string> */
    private array $information = [];

    private string $stamp = '';

    private string $stampColor = '';

    private readonly bool $roll;

    private ?string $frame = null;

    private string $font = '';

    /**
     * @param string|array{int|float, int|float} $paper "A4", "A5", "F4", "Letter", "58mm", "80mm",
     *                                                  or [width, height] in mm
     */
    public function __construct(string|array $paper = 'A4', string $orientation = 'portrait')
    {
        $size = is_array($paper) ? $paper : (self::PAPERS[strtolower($paper)]
            ?? throw new PdfException("Unknown paper [{$paper}]. Use A4, A5, F4, Letter, 58mm, 80mm, or [width, height] in mm."));

        $this->roll = !is_array($paper) && (float) $size[1] === 0.0;

        if ($size[0] < 20 || ($size[1] < 20 && !$this->roll)) {
            throw new PdfException('Paper must be at least 20 x 20 mm.');
        }

        $this->theme = $this->roll ? Theme::receipt() : Theme::clean();
        [$this->width, $this->height] = [(float) $size[0], (float) $size[1]];

        if ($orientation === 'landscape' && !$this->roll) {
            $this->landscape();
        }
    }

    public function landscape(): static
    {
        if ($this->roll) {
            return $this;
        }

        [$this->width, $this->height] = [max($this->width, $this->height), min($this->width, $this->height)];

        return $this;
    }

    /**
     * "clean", "bold", "compact", or a Theme of your own.
     */
    public function theme(Theme|string $theme): static
    {
        $this->theme = is_string($theme) ? Theme::named($theme) : $theme;

        return $this;
    }

    /**
     * Change one or two settings of the current theme.
     *
     * @param array<string, float|int|string> $settings
     */
    public function style(array $settings): static
    {
        $this->theme = $this->theme->with($settings);

        return $this;
    }

    /**
     * "helvetica", "times", "courier", or a name given to Pdf::font(). Stays
     * when the theme changes.
     */
    public function font(string $name): static
    {
        $this->font = $name;

        return $this;
    }

    /**
     * The letterhead. Give the company, or a closure to build your own.
     *
     * @param array{name?: string, address?: string|list<string>, phone?: string, email?: string, logo?: string}|\Closure(Content): mixed $company
     */
    public function header(array|\Closure $company, bool $everyPage = true): static
    {
        $header = new Content();

        if ($company instanceof \Closure) {
            $company($header);
        } else {
            $this->letterhead($header, $company);
        }

        $this->header = $header;
        $this->headerEveryPage = $everyPage;

        return $this;
    }

    /**
     * A line at the bottom of every page.
     */
    public function footer(string $text): static
    {
        $this->footer = $text;

        return $this;
    }

    /**
     * Numbers show by themselves from two pages on. Call this to show them
     * always, hide them, or word them: ":page / :pages".
     */
    public function pageNumbers(bool $show = true, string $format = ''): static
    {
        $this->numbered = $show;
        $this->numberFormat = $format;

        return $this;
    }

    /**
     * A word such as "PAID" or "DRAFT", large and faint across every page.
     */
    public function stamp(string $text, string $color = ''): static
    {
        $this->stamp = $text;
        $this->stampColor = $color;

        return $this;
    }

    /**
     * A border around every page, as on a certificate.
     */
    public function frame(string $color = ''): static
    {
        $this->frame = $color;

        return $this;
    }

    /**
     * Properties shown by the PDF reader.
     */
    public function metadata(string $title, string $author = '', string $subject = ''): static
    {
        $this->information = array_filter(['Title' => $title, 'Author' => $author, 'Subject' => $subject]);

        return $this;
    }

    /**
     * The PDF file's bytes.
     */
    public function output(): string
    {
        $theme = $this->font === '' ? $this->theme : $this->theme->with(['font' => $this->font]);
        $mm = Flow::MM;
        [$width, $height, $margin] = [$this->width * $mm, $this->height * $mm, $theme->margin * $mm];
        $inner = $width - 2 * $margin;
        $small = max(6.0, $theme->size - 2);

        $footer = (new Content())->text($this->footer, $small, color: 'muted', align: 'center');
        $footerHeight = 0.0;

        if ($this->footer !== '') {
            $measure = new Flow($theme, 0, $inner);
            $footer->drawOn($measure);
            $footerHeight += $measure->y;
        }

        // A roll is one page as long as its content, without numbers.
        $numbering = $this->roll ? false : $this->numbered;

        if ($numbering !== false) {
            $footerHeight += $small * $theme->lineHeight;
        }

        if ($this->roll) {
            $measure = new Flow($theme, 0, $inner);
            $this->drawHeader($measure);
            $this->drawOn($measure);
            $tail = $footerHeight > 0 ? $footerHeight + $theme->gap * $mm : 0;
            $height = max(20 * $mm, $measure->y + $tail + 2 * $margin + 1);
        }

        $bottom = $height - $margin - $footerHeight - ($footerHeight > 0 ? $theme->gap * $mm : 0);
        $least = 3 * $theme->size * $theme->lineHeight;

        if ($inner <= 0 || $bottom - $margin < $least) {
            throw new PdfException('The margins or footer leave no room on this paper.');
        }

        $writer = new Writer($width, $height);
        $flow = new Flow($theme, $margin, $inner, $writer, $margin, $bottom, function (Flow $flow) use ($writer): void {
            if ($this->headerEveryPage || count($writer->pages()) === 1) {
                $this->drawHeader($flow);
            }
        });

        $flow->newPage();

        if ($flow->remaining() < $least) {
            throw new PdfException('The header leaves no room on this paper.');
        }

        $this->drawOn($flow);

        // The total is known only now, so footers are written last.
        $pages = $writer->pages();
        $numbered = $numbering ?? count($pages) > 1;
        $format = $this->numberFormat !== '' ? $this->numberFormat : Wording::get('Page :page of :pages');

        foreach ($pages as $i => $page) {
            $end = (new Flow($theme, $margin, $inner))->column($margin, $inner);
            $end->page = $page;
            $end->y = $height - $margin - $footerHeight;

            if ($this->footer !== '') {
                $footer->drawOn($end);
            }

            if ($numbered) {
                (new Content())
                    ->text(strtr($format, [':page' => (string) ($i + 1), ':pages' => (string) count($pages)]), $small, color: 'muted', align: 'right')
                    ->drawOn($end);
            }
        }

        if ($this->stamp !== '') {
            $font = Font::of($theme->font, true);

            foreach ($pages as $page) {
                $page->stamp(Font::clean($this->stamp), $font, $width, $this->stampColor ?: $theme->accent);
            }
        }

        if ($this->frame !== null) {
            $color = $this->frame ?: $theme->accent;

            foreach ($pages as $page) {
                $page->frame($margin / 2, $margin / 2, $width - $margin, $height - $margin, $color, 2);
                $page->frame($margin / 2 + 4, $margin / 2 + 4, $width - $margin - 8, $height - $margin - 8, $color, 0.5);
            }
        }

        return $writer->build($this->information + ['Producer' => 'Exora']);
    }

    public function save(string $path): void
    {
        if (file_put_contents($path, $this->output(), LOCK_EX) === false) {
            throw new PdfException("Unable to write [{$path}].");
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

    private function drawHeader(Flow $flow): void
    {
        if ($this->header === null) {
            return;
        }

        $part = $flow->column($flow->x, $flow->width);
        $this->header->drawOn($part);
        $flow->y = $part->y + $flow->mm($flow->theme->gap) / 2;
        $rule = $flow->column($flow->x, $flow->width);
        (new LineBlock(dashed: $this->roll))->draw($rule);
        $flow->y = $rule->y + $flow->mm($flow->theme->gap) / 2;
    }

    /**
     * @param array{name?: string, address?: string|list<string>, phone?: string, email?: string, logo?: string} $company
     */
    private function letterhead(Content $header, array $company): void
    {
        $contact = implode('  |  ', array_filter([$company['phone'] ?? '', $company['email'] ?? '']));
        $address = implode("\n", array_filter([...(array) ($company['address'] ?? []), $contact]));
        $details = static function (Content $content, string $align) use ($company, $address): void {
            $content->spaced = false;

            if (($company['name'] ?? '') !== '') {
                $content->add(static fn (Theme $theme) => new TextBlock($company['name'], $theme->headingSize + 2, bold: true, align: $align));
            }

            if ($address !== '') {
                $content->text($address, color: 'muted', align: $align);
            }
        };

        $logo = $company['logo'] ?? '';

        // A roll is too narrow to put them side by side.
        if ($this->roll) {
            if ($logo !== '') {
                $header->image($logo, height: 12, align: 'center');
            }

            $details($header, 'center');

            return;
        }

        if ($logo === '') {
            $details($header, 'left');

            return;
        }

        $header->columns([
            static fn (Content $left) => $left->image($logo, height: 16),
            static fn (Content $right) => $details($right, 'right'),
        ], [1, 2]);
    }
}
