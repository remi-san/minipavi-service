<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Element;

use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\Messages;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Element;
use MiniPaviService\Page\Display\EndKey;
use MiniPaviService\Page\Display\Key;
use MiniPaviService\Page\Parser\StandardElement;

/**
 * <endkey row color/>: how to come back to the screen, its labels the page's messages
 * (FrameworkMessage::EndKey, EndKeyShift). Once per page: not inside <foreach>.
 */
final readonly class EndKeyBuilder implements ElementBuilder
{
    /**
     * @param Messages $messages of the page
     */
    public function __construct(
        private Messages $messages,
    ) {}

    public function tag(): string
    {
        return StandardElement::EndKey->value;
    }

    public function attributes(): array
    {
        return ['row', 'color'];
    }

    public function build(AttributeValues $attributes, string $text, Placement $placement): Element
    {
        // Never in a <foreach> (OncePerPage, StandardElement::placementRules()): its row is the page's
        return new EndKey(
            $this->messages->get(FrameworkMessage::EndKey),
            $this->messages->get(FrameworkMessage::EndKeyShift),
            $attributes->optionalInt('row'),
            color: $attributes->color('color', default: Key::DEFAULT_COLOR),
        );
    }
}
