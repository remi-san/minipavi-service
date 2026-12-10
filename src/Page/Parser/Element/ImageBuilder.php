<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Element;

use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Element;
use MiniPaviService\Page\Display\Image;
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Vdt\Vdt;

/**
 * <image row col>file.vdt</image>: a Videotex picture of a file of the page's folder, drawn
 * at row and col
 */
final readonly class ImageBuilder implements ElementBuilder
{
    public function __construct(
        private PageFiles $files,
    ) {}

    public function tag(): string
    {
        return StandardElement::Image->value;
    }

    public function build(AttributeValues $attributes, string $text, Placement $placement): Element
    {
        $attributes = $placement->placeByRow($attributes);

        return new Image(new Vdt($this->files->read($text)), $attributes->position());
    }
}
