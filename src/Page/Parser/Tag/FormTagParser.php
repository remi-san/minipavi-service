<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Page\Building\PageXmlException;

/**
 * <form validwith><input name row col length mask/>...</form>: the form of the page (InputForm),
 * once, at its top level, instead of an <input>, and without {{placeholders}}. Its fields are
 * its <input>s, in their order: one line each, read by name.
 */
final readonly class FormTagParser implements TagParser
{
    public function parse(XmlTag $tag, TagPosition $position, NodesParser $nodes): ParsedNodes
    {
        $validWith = $tag->check(static function () use ($tag, $position): array {
            if (!$position->topLevel) {
                throw new PageXmlException('only at the top level of the page');
            }
            if ($tag->hasPlaceholder()) {
                throw new PageXmlException('no {{placeholders}} in <form>');
            }

            return $tag->values()->functionKeys('validwith', default: 'envoi');
        });
        $fields = array_map(self::field(...), $tag->children());

        return ParsedNodes::input(new FormCommand($tag->check(static fn() => new InputForm($fields, $validWith))));
    }

    /**
     * The field of an <input> of the form
     *
     * @throws PageXmlException for another element, or an invalid attribute
     */
    private static function field(XmlTag $tag): FormField
    {
        return $tag->check(static function () use ($tag): FormField {
            if ($tag->name !== 'input') {
                throw new PageXmlException('not a field: a <form> has only <input> fields');
            }
            if ($tag->hasPlaceholder()) {
                throw new PageXmlException('no {{placeholders}} in <input>');
            }
            $attributes = $tag->values();
            // A field of a form is one line, validated with the form's keys
            foreach (['lines', 'validwith'] as $name) {
                if ($attributes->has($name)) {
                    throw new PageXmlException(
                        "no {$name} on a field of a <form>: it is one line, validated with the form's keys",
                    );
                }
            }

            return new FormField(
                $attributes->required('name'),
                new Span($attributes->position(), $attributes->optionalInt('length')),
                $attributes->mask('mask'),
            );
        });
    }
}
