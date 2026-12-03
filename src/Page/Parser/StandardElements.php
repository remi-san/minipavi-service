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
        foreach ($this->kept() as $element) {
            $builders[] = $element->builder($files, $messages);
        }

        return $builders;
    }

    public function placementRules(): array
    {
        $rules = [];
        foreach ($this->kept() as $element) {
            foreach ($element->placementRules() as $rule) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }

    /**
     * The elements not left out: those of the rules too, so that a service's element may take
     * the tag of one left out, wherever it may be
     *
     * @return array<StandardElement>
     */
    private function kept(): array
    {
        return array_filter(
            StandardElement::cases(),
            fn(StandardElement $element) => !\in_array($element, $this->removed, strict: true),
        );
    }
}
