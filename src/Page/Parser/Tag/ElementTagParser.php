<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Parser\ElementFactory;
use MiniPaviService\Page\Template\ElementNode;

/**
 * A display element (<text>, <line>, <image>...), built by its ElementBuilder: {{placeholders}}
 * only in a page of type="template", whose elements without any are built now too, so that
 * their errors (e.g. a missing file) are found when the page is read, as in a static page.
 * Any other tag is an unknown element, and any attribute but its builder's is refused.
 */
final readonly class ElementTagParser implements TagParser
{
    public function __construct(
        private ElementFactory $factory,
    ) {}

    public function parse(XmlTag $tag, TagPosition $position, NodesParser $nodes): ParsedNodes
    {
        $builder = $tag->check(function () use ($tag, $position): ElementBuilder {
            $builder = $this->factory->builder($tag->name) ?? throw new PageXmlException('unknown element');
            $values = $tag->values(...$builder->attributes());
            $placement = $position->placement();
            $this->factory->checkPlacement($tag->name, $placement);
            $hasPlaceholder = $tag->hasPlaceholder();
            if ($hasPlaceholder && !$position->template) {
                throw new PageXmlException('{{placeholders}} only in a page of type="template"');
            }
            if ($position->template && !$hasPlaceholder) {
                // Built now only to find its errors while parsing (the template builds it again
                // when displayed), where it is: in a <foreach>, the rows of the items aren't known
                $builder->build($values, $tag->text, $placement);
            }

            return $builder;
        });

        return ParsedNodes::element(
            new ElementNode($builder, $tag->attributes, $tag->text, $tag->location),
            $tag->name,
        );
    }
}
