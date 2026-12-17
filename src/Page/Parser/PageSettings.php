<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Minitel\Keyboard;
use MiniPaviService\Minitel\LocalEcho;
use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Parser\Tag\XmlTag;
use MiniPaviService\Page\Setup;

/**
 * The settings of a page, the attributes of its <page> element: its type, which says what it
 * may hold, and how it sets up the Minitel (keyboard, echo and scroll)
 *
 * @internal
 */
final readonly class PageSettings
{
    private function __construct(
        public PageType $type,
        public Setup $setup,
    ) {}

    /**
     * The settings of a <page> element, read as the attributes of the other elements
     * (AttributeValues), its errors given its file and line
     *
     * @param string $name name of the page, in errors
     *
     * @throws PageXmlException for a missing type, or an attribute whose value is unknown
     */
    public static function of(\SimpleXMLElement $page, string $name): self
    {
        $tag = new XmlTag('page', $page, $name);

        return $tag->check(static function () use ($tag): self {
            $values = $tag->values('type', 'keyboard', 'echo', 'scroll');

            return new self(
                $values->requiredEnum('type', ...PageType::cases()),
                new Setup(
                    $values->enum('keyboard', ...Keyboard::cases()),
                    $values->enum('echo', ...LocalEcho::cases()),
                    $values->enum('scroll', ...Scroll::cases()),
                ),
            );
        });
    }
}
