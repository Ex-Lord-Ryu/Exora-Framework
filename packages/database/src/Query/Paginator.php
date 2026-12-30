<?php

declare(strict_types=1);

namespace Exora\Database\Query;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * @implements IteratorAggregate<int, mixed>
 */
class Paginator implements Countable, IteratorAggregate, JsonSerializable
{
    /**
     * The "page" of the request being handled; $_GET outside of one.
     */
    public static function requestedPage(): int
    {
        $app = \Exora\Core\Application::getInstance();
        $request = $app !== null && $app->has(\Psr\Http\Message\ServerRequestInterface::class)
            ? $app->make(\Psr\Http\Message\ServerRequestInterface::class)
            : null;
        $page = $request instanceof \Psr\Http\Message\ServerRequestInterface
            ? ($request->getQueryParams()['page'] ?? 1)
            : ($_GET['page'] ?? 1);

        return is_numeric($page) ? max(1, min((int) $page, 1_000_000_000_000)) : 1;
    }

    /**
     * @param list<mixed> $items
     */
    public function __construct(
        protected array $items,
        protected int $total,
        protected int $perPage,
        protected int $currentPage,
    ) {
        $this->currentPage = max(1, $currentPage);
        $this->perPage = max(1, $perPage);
    }

    /**
     * @return list<mixed>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasMorePages(): bool
    {
        return $this->currentPage < $this->lastPage();
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    /**
     * Page links as HTML, keeping the rest of the query string. In a view:
     * {!! $cars->links() !!}
     */
    public function links(int $around = 2): \Stringable
    {
        $last = $this->lastPage();
        $html = '';

        if ($last > 1) {
            [$path, $query] = $this->address();
            $link = function (int $page, string $label, string $extra = '') use ($path, $query): string {
                $url = $path . '?' . http_build_query(['page' => $page] + $query);

                return '<a class="pagination__link" href="' . htmlspecialchars($url, ENT_QUOTES) . '"' . $extra . '>' . htmlspecialchars($label, ENT_QUOTES) . '</a>';
            };

            if ($this->currentPage > 1) {
                $html .= $link(min($this->currentPage - 1, $last), $this->word('Previous'), ' rel="prev"');
            }

            $shown = 0;

            for ($page = 1; $page <= $last; $page++) {
                if ($page !== 1 && $page !== $last && abs($page - $this->currentPage) > $around) {
                    continue;
                }

                if ($page - $shown > 1) {
                    $html .= '<span class="pagination__gap">&hellip;</span>';
                }

                $html .= $page === $this->currentPage
                    ? '<span class="pagination__link pagination__link--current" aria-current="page">' . $page . '</span>'
                    : $link($page, (string) $page);
                $shown = $page;
            }

            if ($this->hasMorePages()) {
                $html .= $link($this->currentPage + 1, $this->word('Next'), ' rel="next"');
            }

            $html = '<nav class="pagination" aria-label="' . htmlspecialchars($this->word('Pages'), ENT_QUOTES) . '">' . $html . '</nav>';
        }

        return new \Exora\View\HtmlString($html);
    }

    /**
     * @return array{string, array<mixed>} the path and query of this request
     */
    private function address(): array
    {
        $app = \Exora\Core\Application::getInstance();
        $request = $app !== null && $app->has(\Psr\Http\Message\ServerRequestInterface::class)
            ? $app->make(\Psr\Http\Message\ServerRequestInterface::class)
            : null;

        if (!$request instanceof \Psr\Http\Message\ServerRequestInterface) {
            return ['', []];
        }

        // One leading slash: "//host" would lead away from this site.
        return ['/' . ltrim($request->getUri()->getPath(), '/'), $request->getQueryParams()];
    }

    private function word(string $text): string
    {
        $translated = function_exists('__') ? __($text) : $text;

        if ($translated === $text && function_exists('config') && config('app.locale') === 'id') {
            return ['Previous' => 'Sebelumnya', 'Next' => 'Berikutnya', 'Pages' => 'Halaman'][$text] ?? $text;
        }

        return $translated;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = array_map(static function (mixed $item): mixed {
            if ($item instanceof JsonSerializable) {
                return $item->jsonSerialize();
            }

            if (is_object($item) && method_exists($item, 'toArray')) {
                return $item->toArray();
            }

            return $item;
        }, $this->items);

        return [
            'data' => $data,
            'meta' => [
                'current_page' => $this->currentPage,
                'per_page' => $this->perPage,
                'total' => $this->total,
                'last_page' => $this->lastPage(),
                'has_more' => $this->hasMorePages(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
