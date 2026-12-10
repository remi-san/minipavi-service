<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Gateway\Command\ReadingCommand;
use MiniPaviService\Page\Template\Node;

/**
 * What elements of a page XML file are read as: the nodes that draw the page, the command
 * reading its <input> or <form> if one is among them, and the tags of the display elements
 * among them, nested ones too (for the elements after them: TagPosition::after())
 */
final readonly class ParsedNodes
{
    /**
     * @param list<Node> $nodes
     * @param list<string> $tags of the display elements, in their order in the page
     */
    private function __construct(
        public array $nodes = [],
        public ?ReadingCommand $input = null,
        public array $tags = [],
    ) {}

    /**
     * Nothing: no node, no input
     */
    public static function none(): self
    {
        return new self();
    }

    /**
     * The node of a display element of a tag, without input
     */
    public static function element(Node $node, string $tag): self
    {
        return new self([$node], tags: [$tag]);
    }

    /**
     * The command reading an <input> or a <form>, without node
     */
    public static function input(ReadingCommand $input): self
    {
        return new self(input: $input);
    }

    /**
     * The node of an element holding these (a <foreach>, an <if>), made of their nodes: the
     * tags of their display elements kept, without input (an <input> is at the top level only)
     */
    public function heldBy(Node $node): self
    {
        return new self([$node], tags: $this->tags);
    }

    /**
     * These, then others; null if both have an <input> or a <form>: a page has one at most
     */
    public function with(self $others): ?self
    {
        if ($this->input !== null && $others->input !== null) {
            return null;
        }

        return new self([...$this->nodes, ...$others->nodes], $this->input ?? $others->input, [
            ...$this->tags,
            ...$others->tags,
        ]);
    }
}
