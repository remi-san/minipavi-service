<?php

declare(strict_types=1);

namespace MiniPaviService\Controller\Pagination;

/**
 * Items a PaginatedController shows one page at a time: how many there are, and the data of
 * a page
 */
interface PaginatedList
{
    /**
     * Number of items, on all the pages
     */
    public function itemCount(): int;

    /**
     * Data of the template showing a page, besides the paginator's variables
     * (Paginator::toArray(): {{page}}, {{pageCount}}, {{itemCount}}...)
     *
     * @return array<string, mixed>
     */
    public function pageData(Paginator $paginator): array;
}
