<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\PageXmlException;

/**
 * <input row col length lines validwith mask/>: the field of the page, once, at its top level, and
 * without {{placeholders}}
 */
final readonly class InputTagParser implements TagParser
{
    public function parse(XmlTag $tag, TagPosition $position, NodesParser $nodes): ParsedNodes
    {
        return ParsedNodes::input(new InputCommand($tag->check(static function () use ($tag, $position): InputField {
            if (!$position->topLevel) {
                throw new PageXmlException('only at the top level of the page');
            }
            if ($tag->hasPlaceholder()) {
                throw new PageXmlException('no {{placeholders}} in <input>');
            }

            return self::field($tag->values());
        })));
    }

    /**
     * @throws PageXmlException for an invalid attribute
     */
    private static function field(AttributeValues $attributes): InputField
    {
        return new InputField(
            new Span($attributes->position(defaultRow: 13), $attributes->optionalInt('length')),
            lines: $attributes->int('lines', default: 2),
            validWith: $attributes->functionKeys('validwith', default: 'envoi'),
            mask: $attributes->mask('mask'),
        );
    }
}
