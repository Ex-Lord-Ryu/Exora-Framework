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

        return is_numeric($page) ? max(1, (int) $page) : 1;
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
