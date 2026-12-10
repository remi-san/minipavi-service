<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen\Attribute;

use MiniPaviService\Minitel\Color;

/**
 * The byte after ESC setting a colour (TextColor, BackgroundColor): the first of its range
 * (0x40 for the text, 0x50 for the background) + the colour's index (Color::index()), written
 * by of() and read back by colorOf()
 *
 * @internal
 */
final readonly class ColorByte
{
    private function __construct() {}

    /**
     * The byte setting color in the range starting at first
     */
    public static function of(int $first, Color $color): string
    {
        return \chr($first + $color->index());
    }

    /**
     * The colour byte sets in the range starting at first (the one of() writes as it), or
     * null if it sets none
     */
    public static function colorOf(int $first, string $byte): ?Color
    {
        foreach (Color::cases() as $color) {
            if (self::of($first, $color) === $byte) {
                return $color;
            }
        }

        return null;
    }
}
