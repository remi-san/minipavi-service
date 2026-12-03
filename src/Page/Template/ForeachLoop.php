<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Template;

/**
 * The attributes of a <foreach> (ForeachNode): the variable holding the items, the name of
 * each, the row of the first and the rows from one to the next
 */
final readonly class ForeachLoop
{
    /**
     * @param string $items variable holding the items (array or iterable)
     * @param string $as name of each item in the children
     * @param int $row first row of the first item; relative to the enclosing item if nested
     * @param int $step rows from an item to the next
     */
    public function __construct(
        public string $items,
        public string $as,
        public int $row,
        public int $step,
    ) {}
}
