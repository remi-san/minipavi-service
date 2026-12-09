<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Message\Messages;

/**
 * The framework's display elements, those of StandardElement: <background>, <image>, <text>,
 * <line>, <key>, <endkey>, or those of them a service keeps
 */
final readonly class StandardElements implements PageElements
{
    /** @var list<StandardElement> the elements left out */
    private array $removed;

    /**
     * @param StandardElement ...$removed the elements left out, e.g. one a service replaces with
     *                                    its own (its tag is then free for an element of the
     *                                    service, ElementSets); none by default, as
     *                                    PageXmlParser's
     */
    public function __construct(StandardElement ...$removed)
    {
        $this->removed = array_values($removed);
    }

    /**
     * The same elements, but those given too
     */
    public function without(StandardElement ...$elements): self
    {
        return new self(...$this->removed, ...$elements);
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
