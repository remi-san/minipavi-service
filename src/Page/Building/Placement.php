<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Building;

use MiniPaviService\Minitel\ScreenSize;

/**
 * Where a display element is in its page, given to its ElementBuilder, which places itself or
 * refuses to be there: on the page itself, or inside a <foreach>, whose items' rows are known
 * only when they are drawn; and, when the page is read, after which other elements. Each of
 * its methods answers in all three.
 */
final readonly class Placement
{
    /**
     * @param bool $inLoop whether it is inside a <foreach>
     * @param ?Rows $itemRows the rows of the current item of the <foreach>; null on the page, or
     *                        in a <foreach> when the page is read
     * @param list<string> $tagsBefore tags of the display elements before it in the page, when
     *                                 the page is read; none when it is drawn, the page read
     */
    private function __construct(
        private bool $inLoop,
        private ?Rows $itemRows,
        private array $tagsBefore = [],
    ) {}

    /**
     * On the page, outside of any <foreach>
     *
     * @param list<string> $tagsBefore tags of the display elements before it, when the page is
     *                                 read
     */
    public static function page(array $tagsBefore = []): self
    {
        return new self(inLoop: false, itemRows: null, tagsBefore: $tagsBefore);
    }

    /**
     * Inside a <foreach>, when the page is read: the rows of its items aren't known yet
     *
     * @param list<string> $tagsBefore tags of the display elements before it in the page
     */
    public static function loop(array $tagsBefore = []): self
    {
        return new self(inLoop: true, itemRows: null, tagsBefore: $tagsBefore);
    }

    /**
     * Inside an item of a <foreach>, whose rows are itemRows, when it is drawn
     */
    public static function loopItem(Rows $itemRows): self
    {
        return new self(inLoop: true, itemRows: $itemRows);
    }

    /**
     * Attributes of an element placed by its row attribute, with row its row of the page:
     * inside an item of a <foreach>, its row (0 by default) is relative to the item's first
     * row; inside a <foreach> when the page is read, on the last row, where an element of any
     * size can be (a tall text can't on rows 0 and 1), its own row checked when the items are
     * drawn
     */
    public function placeByRow(AttributeValues $attributes): AttributeValues
    {
        if (!$this->inLoop) {
            return $attributes;
        }
        if ($this->itemRows === null) {
            return $attributes->with('row', (string) ScreenSize::ROWS);
        }

        return $attributes->with('row', (string) $this->itemRows->rowOf($attributes->int('row', default: 0)));
    }

    /**
     * Refuses an element inside a <foreach> (e.g. one drawn once per page)
     *
     * @throws PageXmlException inside a <foreach>
     */
    public function refuseInLoop(): void
    {
        if ($this->inLoop) {
            throw new PageXmlException('not inside <foreach>');
        }
    }

    /**
     * Refuses an element after another of its tag in the page (e.g. one drawn once per page),
     * when the page is read
     *
     * @throws PageXmlException after an element of the tag
     */
    public function refuseSecond(string $tag): void
    {
        if (\in_array($tag, $this->tagsBefore, strict: true)) {
            throw new PageXmlException("only one <{$tag}> per page");
        }
    }
}
