<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;

/**
 * Videotex content: what is sent to the Minitel, carried as this value until the gateway
 * turns it into bytes (toString()). Its named constructors encode as MiniPaviCli's helpers do;
 * new Vdt() takes raw Videotex. What it shows is Screen::of()'s.
 */
final readonly class Vdt
{
    /**
     * @param string $bytes Videotex, as sent; '' for nothing
     */
    public function __construct(
        private string $bytes = '',
    ) {}

    /**
     * Text (UTF-8), as the Minitel shows it: its accented and special characters encoded in
     * G2, the others it doesn't have as the closest ASCII (… as ..., € as EUR), or as ?;
     * control characters become spaces
     */
    public static function text(string $text): self
    {
        return new self(G2::encode($text));
    }

    /**
     * Characters text() shows for text, one cell each (two in double width): … is shown as
     * three, as ...
     */
    public static function textLength(string $text): int
    {
        return G2::length($text);
    }

    /**
     * Positions the cursor at a cell (row 0 is the status line)
     */
    public static function position(Position $position): self
    {
        return new self(Videotex::position($position->row, $position->col));
    }

    /**
     * Sets attributes, in this order: ESC and the byte of each (Attribute::code())
     */
    public static function attributes(Attribute ...$attributes): self
    {
        return new self(implode('', array_map(static fn(Attribute $attribute) => $attribute->code(), $attributes)));
    }

    /**
     * Sets the text (foreground) colour
     */
    public static function textColor(Color $color): self
    {
        return self::attributes(new TextColor($color));
    }

    /**
     * Sets the background colour, which applies from the next delimiter; nothing for none
     */
    public static function backgroundColor(?Color $color): self
    {
        return $color === null ? new self() : self::attributes(new BackgroundColor($color));
    }

    /**
     * Clears the row from the cursor to its end (CAN), with the current background colour
     */
    public static function clearLine(): self
    {
        return new self(Videotex::CLEAR_LINE);
    }

    /**
     * Text (encoded as text() does) on row 0, the status line, the rest of the row cleared,
     * then leaves the status line
     */
    public static function line0(string $text): self
    {
        return new self(
            self::position(new Position(row: 0))->bytes
            . G2::encode($text)
            . Videotex::BLINK_OFF
            . Videotex::CLEAR_LINE
            . Videotex::CURSOR_DOWN,
        );
    }

    /**
     * Clears the screen and the status line, and turns the cursor off, at row 1, column 1
     */
    public static function clearScreen(): self
    {
        // Row 0 cleared with spaces, as FF doesn't clear it (a space, then the rest of the row,
        // as MiniPaviCli writes it), then the rest of the screen
        return self::join(
            self::position(new Position(row: 0)),
            new self(' '),
            self::repeat(' ', count: ScreenSize::COLS - 1),
            self::position(new Position(row: 1)),
            new self(Videotex::CLEAR_SCREEN . Videotex::CURSOR_OFF),
        );
    }

    /**
     * A character, count times in all, as REP sends it: the character, then REP and how many
     * more times, 63 at most (0x7F) for its count to stay a 7-bit byte; beyond, more REPs follow,
     * as the MiniPavi emulator's own encoder writes them
     *
     * @throws InvalidValueException for a count below 1
     */
    public static function repeat(string $char, int $count): self
    {
        if ($count < 1) {
            throw new InvalidValueException("A character is repeated once at least, got {$count}");
        }
        $bytes = $char;
        $more = $count - 1;
        while ($more > Videotex::MAX_REPEAT) {
            $bytes .= Videotex::repeat(Videotex::MAX_REPEAT);
            $more -= Videotex::MAX_REPEAT;
        }

        return new self($bytes . Videotex::repeat($more));
    }

    /**
     * Contents one after the other
     */
    public static function join(self ...$parts): self
    {
        return new self(implode('', array_map(static fn(self $part) => $part->bytes, $parts)));
    }

    /**
     * This content, then others
     */
    public function append(self ...$parts): self
    {
        return self::join($this, ...$parts);
    }

    /**
     * Whether it has no byte
     */
    public function isEmpty(): bool
    {
        return $this->bytes === '';
    }

    /**
     * The bytes sent to the Minitel
     */
    public function toString(): string
    {
        return $this->bytes;
    }
}
