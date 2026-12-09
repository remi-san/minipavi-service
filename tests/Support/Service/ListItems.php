<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Service;

use MiniPaviService\Controller\Pagination\PaginatedList;
use MiniPaviService\Controller\Pagination\Paginator;

/**
 * List of items, each page's template getting its items as items
 */
final readonly class ListItems implements PaginatedList
{
    /**
     * @param list<string> $items
     */
    public function __construct(
        private array $items,
    ) {}

    public function itemCount(): int
    {
        return \count($this->items);
    }

    public function pageData(Paginator $paginator): array
    {
        return ['items' => $paginator->slice($this->items)];
    }
}
