<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Building\Placement;

/**
 * Where the elements a TagParser reads are: in a page of type="template" or not, inside a
 * <foreach> or not, at the top level of the page or not, and after which display elements
 */
final readonly class TagPosition
{
    /**
     * @param list<string> $tagsBefore tags of the display elements before them in the page
     */
    private function __construct(
        public bool $template,
        public bool $inLoop,
        private bool $topLevel,
        private array $tagsBefore = [],
    ) {}

    /**
     * The children of <page>
     *
     * @param bool $template whether it is of type="template"
     */
    public static function page(bool $template): self
    {
        return new self($template, inLoop: false, topLevel: true);
    }

    /**
     * The children of a <foreach> here
     */
    public function enteringLoop(): self
    {
        return new self($this->template, inLoop: true, topLevel: false, tagsBefore: $this->tagsBefore);
    }

    /**
     * Where the elements here are, for their ElementBuilder, when the page is read
     */
    public function placement(): Placement
    {
        return $this->inLoop ? Placement::loop($this->tagsBefore) : Placement::page($this->tagsBefore);
    }

    /**
     * Where the elements after those read here are
     */
    public function after(ParsedNodes $read): self
    {
        return new self($this->template, $this->inLoop, $this->topLevel, [...$this->tagsBefore, ...$read->tags]);
    }

    /**
     * Refuses an element anywhere but at the top level of the page (e.g. its <input>)
     *
     * @throws PageXmlException elsewhere
     */
    public function requireTopLevel(): void
    {
        if (!$this->topLevel) {
            throw new PageXmlException('only at the top level of the page');
        }
    }

    /**
     * Refuses an element of the templates (e.g. <foreach>) in a page that isn't one
     *
     * @throws PageXmlException in a page that isn't of type="template"
     */
    public function requireTemplate(): void
    {
        if (!$this->template) {
            throw new PageXmlException('only in a page of type="template"');
        }
    }

    /**
     * The children of an element here that isn't a loop (e.g. <if>)
     */
    public function nested(): self
    {
        return new self($this->template, $this->inLoop, topLevel: false, tagsBefore: $this->tagsBefore);
    }
}
