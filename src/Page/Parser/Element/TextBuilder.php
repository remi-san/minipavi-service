<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Element;

use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Element;
use MiniPaviService\Page\Display\Text;
use MiniPaviService\Page\Display\TextStyle;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;

/**
 * <text row col align color bg size fill>: text at a position, or centered on its row
 */
final readonly class TextBuilder implements ElementBuilder
{
    /** The sizes of size="...", by name */
    public const SIZES = [
        'normal' => CharacterSize::Normal,
        'double-height' => CharacterSize::DoubleHeight,
        'double-width' => CharacterSize::DoubleWidth,
        'double' => CharacterSize::Double,
    ];

    public function tag(): string
    {
        return StandardElement::Text->value;
    }

    public function attributes(): array
    {
        return ['row', 'col', 'align', 'color', 'bg', 'size', 'fill'];
    }

    public function build(AttributeValues $attributes, string $text, Placement $placement): Element
    {
        $attributes = $placement->placeByRow($attributes);
        return new Text(
            $text,
            $attributes->position(),
            centered: $attributes->choice('align', values: ['left' => false, 'center' => true], default: false),
            style: new TextStyle(
                color: $attributes->color('color'),
                bg: $attributes->optionalBackground('bg'),
                size: $attributes->choice('size', values: self::SIZES, default: null),
            ),
            fill: $attributes->choice('fill', values: ['yes' => true, 'no' => false], default: false),
        );
    }
}
