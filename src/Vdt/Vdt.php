<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;

/**
 * Videotex content: what is sent to the Minitel, carried as this value until the gateway
 * turns it into bytes (toString()). Its named constructors encode as MiniPaviCli's helpers do;
 * new Vdt() takes raw Videotex, 7-bit bytes only. What it shows is Screen::of()'s.
 */
final readonly class Vdt
{
    /**
     * @param string $bytes Videotex, as sent; '' for nothing
     *
     * @throws InvalidValueException for a byte from 0x80, which the gateway's client
     *     (MiniPaviCli::send(), turning what it sends into 7 bits) would send as ?
     */
    public function __construct(
        private string $bytes = '',
    ) {
        $byte = [];
        if (preg_match('/[\x80-\xFF]/', $bytes, $byte, PREG_OFFSET_CAPTURE) === 1) {
            throw new InvalidValueException(\sprintf(
                'Videotex is sent in 7 bits: 0x%02X at offset %d, which the gateway would send as ?',
                \ord($byte[0][0]),
                $byte[0][1],
            ));
        }
    }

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
     * Sets attributes, in this order: ESC and the byte of each (Attribute::code()). A colour
     * is one too: new TextColor($color), or new BackgroundColor($color), which applies from
     * the next delimiter
     */
    public static function attributes(Attribute ...$attributes): self
    {
        return new self(implode('', array_map(static fn(Attribute $attribute) => $attribute->code(), $attributes)));
    }

    /**
     * Sets an optional attribute (e.g. a text's size or background colour) as attributes()
     * does: nothing for none
     */
    public static function attributeIfAny(?Attribute $attribute): self
    {
        return $attribute === null ? new self() : self::attributes($attribute);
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
            . Blinking::Fixed->code()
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
     * A character, count times in all, as REP sends it: the character, then the REPs of how
     * many more times (Videotex::repeat()), none for a single character. The character is raw
     * Videotex, as new Vdt() takes it: repeatedText() repeats a character of text
     *
     * @throws InvalidValueException for a count below 1, or a byte from 0x80
     */
    public static function repeat(string $char, int $count): self
    {
        if ($count < 1) {
            throw new InvalidValueException("A character is repeated once at least, got {$count}");
        }

        return new self($char . Videotex::repeat($count - 1));
    }

    /**
     * A character of text, encoded as text() does, count times in all, as repeat() sends it:
     * the Minitel repeats the character it showed, one of G2 too (é is SS2, its accent and e,
     * then REP). It must be shown in one cell: REP would repeat only the last of several (ß is
     * shown as ss)
     *
     * @throws InvalidValueException for text not shown in one cell, or a count below 1
     */
    public static function repeatedText(string $character, int $count): self
    {
        if (self::textLength($character) !== 1) {
            throw new InvalidValueException("A character repeated is one shown in one cell, got '{$character}'");
        }

        return self::repeat(self::text($character)->bytes, $count);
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
