<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * The G0 characters the Minitel draws otherwise than in ASCII, as the closest character to
 * what MiniPavi's emulator draws (its sprite sheet, font/ef9345-g0.png)
 *
 * @internal
 */
final readonly class G0Characters
{
    // 0x7F, a full block: all six pixels in mosaic too, and how the error character (SUB)
    // is shown (Cell::shownBytes())
    public const FULL_BLOCK = "\x7F";

    // The characters, by their code
    private const CHARACTERS = [
        "\x5E" => '↑',
        "\x60" => '─', // a line across the middle of the cell
        "\x7B" => '▏', // a line down its left edge
        "\x7D" => '▕', // a line down its right edge
        "\x7E" => '▔', // a line across its top
        self::FULL_BLOCK => '█',
    ];

    /**
     * The G0 character as text (UTF-8)
     */
    public static function text(string $byte): string
    {
        return self::CHARACTERS[$byte] ?? $byte;
    }
}
