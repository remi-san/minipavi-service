<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;

/**
 * How a text (Text) is drawn: its colour, its background colour and its size
 */
final readonly class TextStyle
{
    /**
     * @param Color $color of the characters
     * @param ?BackgroundColor $bg behind them; null: none written
     * @param ?CharacterSize $size of the characters; null: normal, none written
     */
    public function __construct(
        public Color $color,
        public ?BackgroundColor $bg,
        public ?CharacterSize $size,
    ) {}

    /**
     * Refuses a size the Minitel discards on row, drawing the text at normal size there: any
     * on row 0, the status row, and a tall one on row 1 (CharacterSize::appliesOn()). Normal
     * size changes nothing there
     *
     * @param string $text the text in this style, named in the error
     *
     * @throws InvalidValueException for such a size
     */
    public function checkSizeOn(int $row, string $text): void
    {
        $size = $this->size;
        if ($size === null || $size === CharacterSize::Normal || $size->appliesOn($row)) {
            return;
        }
        throw new InvalidValueException(
            $size->isTall() && $row > 0
                ? "Text '{$text}' can't be two rows high on row {$row}: the Minitel draws it at normal height there"
                : "Text '{$text}' can't be resized on row {$row}: the Minitel draws it at normal size there",
        );
    }
}
