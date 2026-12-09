<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Service;

use MiniPaviService\Controller\Pagination\PaginatedList;
use MiniPaviService\Controller\Pagination\Paginator;

/**
 * List whose page data gives, besides its items, variables the paginator gives too: page and
 * itemCount
 */
final readonly class ListGivingPaginatorVariables implements PaginatedList
{
    public function itemCount(): int
    {
        return 3;
    }

    public function pageData(Paginator $paginator): array
    {
        return ['page' => 'one', 'items' => ['a', 'b'], 'itemCount' => 'three'];
    }
}
