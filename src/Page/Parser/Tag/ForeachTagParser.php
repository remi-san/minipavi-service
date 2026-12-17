<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Template\ForeachLoop;
use MiniPaviService\Page\Template\ForeachNode;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Text\Placeholders;

/**
 * <foreach items as row step>: its children drawn once per item, in a page of type="template".
 * Its row is absolute outside of any <foreach>, relative to the enclosing item inside.
 */
final readonly class ForeachTagParser implements TagParser
{
    public function parse(XmlTag $tag, TagPosition $position, NodesParser $nodes): ParsedNodes
    {
        $loop = $tag->check(static function () use ($tag, $position): ForeachLoop {
            $position->requireTemplate();
            $values = $tag->values('items', 'as', 'row', 'step');
            $items = $values->required('items');
            if (!Placeholders::isPath($items)) {
                throw new PageXmlException("items=\"{$items}\" must be a variable");
            }
            $as = $values->required('as');
            if (!Placeholders::isName($as) || $as === 'loop') {
                throw new PageXmlException("as=\"{$as}\" must be a variable name, other than loop");
            }

            return new ForeachLoop(
                $items,
                $as,
                $values->int('row', default: $position->inLoop ? 0 : 1),
                $values->int('step', default: 1),
            );
        });
        $children = $nodes->parse($tag->element, $position->enteringLoop());

        return $children->heldBy(new ForeachNode($loop, new Nodes($children->nodes), $tag->location));
    }
}
