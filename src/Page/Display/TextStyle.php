<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;

/**
 * How a text (Text) is drawn: its colour, its background colour and its size
 */
final readonly class TextStyle
{
    /**
     * @param Color $color of the characters
     * @param ?Color $bg behind them; null: none written
     * @param ?CharacterSize $size of the characters; null: normal, none written
     */
    public function __construct(
        public Color $color,
        public ?Color $bg,
        public ?CharacterSize $size,
    ) {}
}
