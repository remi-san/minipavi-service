<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Element;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Element;
use MiniPaviService\Page\Display\Image;
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\StandardElement;

/**
 * <image row col>file.vdt</image>: a Videotex picture of a file of the page's folder, drawn
 * at row and col; an error drawing it names the file. Each picture is moved once to each
 * place: templates build their elements on each display, and once per item inside a
 * <foreach>.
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

    public function attributes(): array
    {
        return ['row', 'col'];
    }

    public function build(AttributeValues $attributes, string $text, Placement $placement): Element
    {
        $position = $placement->placeByRow($attributes)->position();
        $path = $this->files->path($text);

        return $this->images[$path][$position->row][$position->col] ??= $this->image($text, $position);
    }

    /**
     * The picture of the file, moved to position
     *
     * @throws InvalidValueException for a picture that can't be drawn there, naming the file,
     *     which a template's data may give
     */
    private function image(string $file, Position $position): Image
    {
        $vdt = $this->files->read($file);
        try {
            return new Image($vdt, $position);
        } catch (InvalidValueException $e) {
            throw new InvalidValueException(trim($file) . ": {$e->getMessage()}", previous: $e);
        }
    }
}
