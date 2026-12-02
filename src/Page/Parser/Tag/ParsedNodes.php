<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Gateway\Command\ReadingCommand;
use MiniPaviService\Page\Template\Node;

/**
 * What elements of a page XML file are read as: the nodes that draw the page, and the command
 * reading its <input> or <form> if one is among them
 */
final readonly class ParsedNodes
{
    /**
     * @param list<Node> $nodes
     */
    private function __construct(
        public array $nodes = [],
        public ?ReadingCommand $input = null,
    ) {}

    /**
     * Nothing: no node, no input
     */
    public static function none(): self
    {
        return new self();
    }

    /**
     * This node alone, without input
     */
    public static function node(Node $node): self
    {
        return new self([$node]);
    }

    /**
     * The command reading an <input> or a <form>, without node
     */
    public static function input(ReadingCommand $input): self
    {
        return new self(input: $input);
    }

    /**
     * These, then others; null if both have an <input> or a <form>: a page has one at most
     */
    public function with(self $others): ?self
    {
        if ($this->input !== null && $others->input !== null) {
            return null;
        }

        return new self([...$this->nodes, ...$others->nodes], $this->input ?? $others->input);
    }
}
