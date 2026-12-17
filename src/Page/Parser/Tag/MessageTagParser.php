<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

/**
 * <message name="...">: a message of the service the page redefines, only at its top level.
 * Its text is read with the page's messages (PageMessages), before the display: no node.
 */
final readonly class MessageTagParser implements TagParser
{
    public function parse(XmlTag $tag, TagPosition $position, NodesParser $nodes): ParsedNodes
    {
        $tag->check(static function () use ($tag, $position): void {
            $position->requireTopLevel();
            // Its name read with the page's messages (PageMessages), and checked here
            $tag->values('name');
        });

        return ParsedNodes::none();
    }
}
