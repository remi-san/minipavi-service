<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Message\Messages;

/**
 * The display elements of several sets, e.g. the framework's (StandardElements) and a
 * service's: two elements of the same tag are refused when PageXmlParser is built
 */
final readonly class ElementSets implements PageElements
{
    /** @var array<PageElements> */
    private array $sets;

    public function __construct(PageElements ...$sets)
    {
        $this->sets = $sets;
    }

    public function builders(PageFiles $files, Messages $messages): array
    {
        $builders = [];
        foreach ($this->sets as $set) {
            // Keys ignored: two sets may use the same ones
            foreach ($set->builders($files, $messages) as $builder) {
                $builders[] = $builder;
            }
        }

        return $builders;
    }

    public function placementRules(): array
    {
        $rules = [];
        foreach ($this->sets as $set) {
            // Keys ignored: two sets may use the same ones
            foreach ($set->placementRules() as $rule) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }
}
