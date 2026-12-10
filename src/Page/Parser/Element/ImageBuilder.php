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
 * at row and col. Each picture is moved once to each place: templates build their elements on
 * each display, and once per item inside a <foreach>.
 */
final class ImageBuilder implements ElementBuilder
{
    /** @var array<string, array<int, array<int, Image>>> pictures moved to their place, by file, row and col */
    private array $images = [];

    public function __construct(
        private readonly PageFiles $files,
    ) {}

    public function tag(): string
    {
        return StandardElement::Image->value;
    }

    public function build(AttributeValues $attributes, string $text, Placement $placement): Element
    {
        $position = $placement->placeByRow($attributes)->position();
        $path = $this->files->path($text);

        return $this->images[$path][$position->row][$position->col] ??= new Image(
            new Vdt($this->files->read($text)),
            $position,
        );
    }
}
