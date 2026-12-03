<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Message\Messages;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Building\PlacementRule;

/**
 * The display elements of the page XML format, by tag: the ElementBuilder of each, and the
 * PlacementRule of where it may be. Used by PageXmlParser, and by TemplateContent at display
 * time (ElementNode), once placeholders are replaced.
 */
final readonly class ElementFactory
{
    /** @var array<string, ElementBuilder> */
    private array $builders;

    /** @var array<string, list<PlacementRule>> by tag */
    private array $rules;

    /**
     * @param array<ElementBuilder> $builders its keys are ignored
     * @param array<PlacementRule> $placementRules of the elements, several may be about one; its
     *                                             keys are ignored
     *
     * @throws \LogicException for two builders of the same tag, or a rule about no element
     */
    public function __construct(array $builders, array $placementRules)
    {
        $byTag = [];
        foreach ($builders as $builder) {
            $tag = $builder->tag();
            if (array_key_exists($tag, $byTag)) {
                throw new \LogicException(\sprintf(
                    'Two elements <%s>: %s and %s',
                    $tag,
                    $byTag[$tag]::class,
                    $builder::class,
                ));
            }
            $byTag[$tag] = $builder;
        }
        $this->builders = $byTag;

        $rules = [];
        foreach ($placementRules as $rule) {
            $tag = $rule->tag();
            if (!array_key_exists($tag, $byTag)) {
                throw new \LogicException(\sprintf('%s is about <%s>, which is no element', $rule::class, $tag));
            }
            $rules[$tag][] = $rule;
        }
        $this->rules = $rules;
    }

    /**
     * The elements of a page
     *
     * @param PageFiles $files the files of the page's folder
     * @param Messages $messages the page's messages
     *
     * @throws \LogicException for two elements of the same tag, or a rule about no element
     */
    public static function of(PageFiles $files, Messages $messages, PageElements $elements): self
    {
        return new self($elements->builders($files, $messages), $elements->placementRules());
    }

    /**
     * Builder of the element of a tag, null if it isn't one
     */
    public function builder(string $tag): ?ElementBuilder
    {
        return $this->builders[$tag] ?? null;
    }

    /**
     * Checks, with its rules, that the element of a tag can be where it is
     *
     * @throws PageXmlException if it can't, without location
     */
    public function checkPlacement(string $tag, Placement $placement): void
    {
        foreach ($this->rules[$tag] ?? [] as $rule) {
            $rule->check($placement);
        }
    }

    /**
     * Tags of the elements
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return array_keys($this->builders);
    }
}
