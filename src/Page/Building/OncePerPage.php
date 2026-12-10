<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Building;

/**
 * The element of a tag is drawn once per page, e.g. <endkey>: one in the page at most (even
 * one in an <if> and one in its opposite: it goes outside them), not inside a <foreach>
 */
final readonly class OncePerPage implements PlacementRule
{
    /**
     * @param string $tag of the element
     */
    public function __construct(
        private string $tag,
    ) {}

    public function tag(): string
    {
        return $this->tag;
    }

    public function check(Placement $placement): void
    {
        $placement->refuseInLoop();
        $placement->refuseSecond($this->tag);
    }
}
