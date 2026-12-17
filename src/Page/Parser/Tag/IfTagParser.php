<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Text\Placeholders;

/**
 * <if test="variable"> or <if test="!variable">: its children drawn or not, in a page of
 * type="template"
 */
final readonly class IfTagParser implements TagParser
{
    public function parse(XmlTag $tag, TagPosition $position, NodesParser $nodes): ParsedNodes
    {
        $test = $tag->check(static function () use ($tag, $position): IfTest {
            $position->requireTemplate();
            $test = trim($tag->values('test')->string('test'));
            // One ! at most, then the variable, as in schema/page.xsd
            $negate = str_starts_with($test, '!');
            $variable = $negate ? substr($test, offset: 1) : $test;
            if ($variable === '') {
                throw new PageXmlException('test is missing');
            }
            if (!Placeholders::isPath($variable)) {
                throw new PageXmlException("test=\"{$test}\" must be a variable, or !variable");
            }

            return new IfTest($variable, $negate);
        });
        $children = $nodes->parse($tag->element, $position->nested());

        return $children->heldBy($test->node(new Nodes($children->nodes), $tag->location));
    }
}
