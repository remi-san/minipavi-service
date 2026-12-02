<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Message\Messages;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Parser\Element\BackgroundBuilder;
use MiniPaviService\Page\Parser\Element\EndKeyBuilder;
use MiniPaviService\Page\Parser\Element\ImageBuilder;
use MiniPaviService\Page\Parser\Element\KeyBuilder;
use MiniPaviService\Page\Parser\Element\LineBuilder;
use MiniPaviService\Page\Parser\Element\TextBuilder;

/**
 * The framework's display elements (StandardElement): <background>, <image>, <text>, <line>,
 * <key>, <endkey>, or those of them a service keeps (without()). Immutable: not readonly only
 * because without() sets the elements left out on a clone, its constructor building all of
 * them (e.g. PageXmlParser's default).
 */
final class StandardElements implements PageElements
{
    /** @var list<string> the tags of the elements left out */
    private array $removed = [];

    /**
     * The same elements, but those given, e.g. to replace one with a service's: its tag is then
     * free for an element of the service (ElementSets)
     */
    public function without(StandardElement ...$elements): self
    {
        $without = clone $this;
        foreach ($elements as $element) {
            $without->removed[] = $element->value;
        }

        return $without;
    }

    public function builders(PageFiles $files, Messages $messages): array
    {
        return array_filter(
            [
                new BackgroundBuilder($files),
                new ImageBuilder($files),
                new TextBuilder(),
                new LineBuilder(),
                new KeyBuilder(),
                new EndKeyBuilder($messages),
            ],
            fn(ElementBuilder $builder): bool => !\in_array($builder->tag(), $this->removed, strict: true),
        );
    }
}
