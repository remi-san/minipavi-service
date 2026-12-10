<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Building;

/**
 * Where an element of a tag may be in its page, checked when the page is read: e.g. once per
 * page, and not inside a <foreach> (OncePerPage). Given apart from the elements' builders, by a
 * PageElements, for its own elements or another set's. An element without any may be anywhere.
 */
interface PlacementRule
{
    /**
     * Tag of the element it is about, e.g. endkey for <endkey>
     */
    public function tag(): string;

    /**
     * Checks that the element can be where it is: e.g. refuses a <foreach>
     * (Placement::refuseInLoop()), or another element of its tag before it
     * (Placement::refuseSecond())
     *
     * @throws PageXmlException if it can't, without location
     */
    public function check(Placement $placement): void;
}
