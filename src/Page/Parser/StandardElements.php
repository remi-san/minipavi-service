<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Message\Messages;

/**
 * The framework's display elements, those of StandardElement: <background>, <image>, <text>,
 * <line>, <key>, <endkey>, or those of them a service keeps (without()). Immutable: not
 * readonly only because without() sets the elements left out on a clone, its constructor
 * building all of them (e.g. PageXmlParser's default).
 */
final class StandardElements implements PageElements
{
    /** @var list<StandardElement> the elements left out */
    private array $removed = [];

    /**
     * The same elements, but those given, e.g. to replace one with a service's: its tag is then
     * free for an element of the service (ElementSets)
     */
    public function without(StandardElement ...$elements): self
    {
        $without = clone $this;
        foreach ($elements as $element) {
            $without->removed[] = $element;
        }

        return $without;
    }

    public function builders(PageFiles $files, Messages $messages): array
    {
        $builders = [];
        foreach (StandardElement::cases() as $element) {
            if (\in_array($element, $this->removed, strict: true)) {
                continue;
            }
            $builders[] = $element->builder($files, $messages);
        }

        return $builders;
    }
}
