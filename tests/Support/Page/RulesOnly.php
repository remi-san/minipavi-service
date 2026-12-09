<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Page;

use MiniPaviService\Message\Messages;
use MiniPaviService\Page\Building\PlacementRule;
use MiniPaviService\Page\Parser\PageElements;
use MiniPaviService\Page\Parser\PageFiles;

/**
 * A set of a service with no element of its own, only rules of where other sets' elements may
 * be
 */
final readonly class RulesOnly implements PageElements
{
    /** @var list<PlacementRule> */
    private array $rules;

    public function __construct(PlacementRule ...$rules)
    {
        $this->rules = array_values($rules);
    }

    public function builders(PageFiles $files, Messages $messages): array
    {
        return [];
    }

    public function placementRules(): array
    {
        return $this->rules;
    }
}
