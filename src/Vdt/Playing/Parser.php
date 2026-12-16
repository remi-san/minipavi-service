<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\Playing\Token\Attribute;
use MiniPaviService\Vdt\Playing\Token\CarriageReturn;
use MiniPaviService\Vdt\Playing\Token\Charset;
use MiniPaviService\Vdt\Playing\Token\ClearLine;
use MiniPaviService\Vdt\Playing\Token\ClearScreen;
use MiniPaviService\Vdt\Playing\Token\CursorDown;
use MiniPaviService\Vdt\Playing\Token\CursorLeft;
use MiniPaviService\Vdt\Playing\Token\CursorRight;
use MiniPaviService\Vdt\Playing\Token\CursorUp;
use MiniPaviService\Vdt\Playing\Token\Glyph;
use MiniPaviService\Vdt\Playing\Token\Home;
use MiniPaviService\Vdt\Playing\Token\Position;
use MiniPaviService\Vdt\Playing\Token\Raw;
use MiniPaviService\Vdt\Playing\Token\Repeat;
use MiniPaviService\Vdt\Playing\Token\ScrollSetting;
use MiniPaviService\Vdt\Playing\Token\Token;
use MiniPaviService\Vdt\Screen\Attribute\AttributeReader;
use MiniPaviService\Vdt\Screen\Attribute\Charset as ScreenCharset;
use MiniPaviService\Vdt\Screen\G2Characters;
use MiniPaviService\Vdt\Videotex;

/**
 * Cuts Videotex content into Tokens: how Vdt reads it, tested through what it draws
 *
 * @internal
 */
final readonly class Parser
{
    /**
     * The tokens of the content, in its order
     *
     * @return array<int, Token> by the offset in the content of the byte each starts at
     */
    public function parse(string $vdt): array
    {
        $tokens = [];
        $length = strlen($vdt);
        for ($i = 0; $i < $length; $i += strlen($sequence)) {
            $sequence = self::sequenceAt($vdt, $i);
            $tokens[$i] = self::token($sequence);
        }
        return $tokens;
    }

    /**
     * Whether the token at offset is cut by the end of the content: the Minitel would read the
     * rest of it from what it is sent next
     */
    public function isCutAt(string $vdt, int $offset): bool
    {
        return self::lengthAt($vdt, $offset) > (strlen($vdt) - $offset);
    }

    /**
     * The bytes of the token at offset i (lengthAt()), cut at the end of the content
     */
    private static function sequenceAt(string $vdt, int $i): string
    {
        return substr($vdt, $i, self::lengthAt($vdt, $i));
    }

    /**
     * Length of the token at offset i: a control code and the bytes it takes, or a byte. Past
     * the end of the content when it is cut by it
     */
    private static function lengthAt(string $vdt, int $i): int
    {
        return match ($vdt[$i]) {
            Videotex::G2, Videotex::G2_SYN => self::g2Length($vdt, $i),
            Videotex::REPEAT, Videotex::SEP, Videotex::SS3 => 2, // one byte follows each
            Videotex::POSITION => 3,
            Videotex::ESC => EscapeSequence::lengthAt($vdt, $i),
            default => 1,
        };
    }

    /**
     * The token read from a sequence (sequenceAt())
     */
    private static function token(string $sequence): Token
    {
        if (ord($sequence[0]) >= 0x20) {
            return new Glyph($sequence);
        }
        return match ($sequence[0]) {
            Videotex::G2, Videotex::G2_SYN => self::g2($sequence),
            Videotex::SUB => new Glyph($sequence), // shown as an error character
            Videotex::REPEAT => new Repeat($sequence, count: ord($sequence[1] ?? "\x40") - 0x40),
            Videotex::MOSAIC_SET => new Charset(ScreenCharset::Mosaic),
            Videotex::TEXT_SET => new Charset(ScreenCharset::Text),
            Videotex::POSITION => self::position($sequence),
            Videotex::CURSOR_LEFT => new CursorLeft(),
            Videotex::CURSOR_RIGHT => new CursorRight(),
            Videotex::CURSOR_DOWN => new CursorDown(),
            Videotex::CURSOR_UP => new CursorUp(),
            Videotex::CARRIAGE_RETURN => new CarriageReturn(),
            Videotex::HOME => new Home(),
            Videotex::CLEAR_SCREEN => new ClearScreen(),
            Videotex::CLEAR_LINE => new ClearLine(),
            Videotex::ESC => self::escape($sequence),
            default => new Raw($sequence),
        };
    }

    /**
     * Length of a G2 character (SS2 or SYN) at offset i: its code, and after an accent the
     * byte after it
     */
    private static function g2Length(string $bytes, int $i): int
    {
        return G2Characters::isAccent($bytes[$i + 1] ?? '') ? 3 : 2;
    }

    /**
     * G2 character: cut at the end of the content, it draws nothing: the Minitel waits for the
     * rest, which it would take from what it is sent next
     */
    private static function g2(string $sequence): Token
    {
        return strlen($sequence) === self::g2Length($sequence, 0) ? new Glyph($sequence) : new Raw($sequence);
    }

    /**
     * Escape sequence (EscapeSequence): an attribute (ESC and its byte), scrolling set
     * (Minitel\Scroll), or other bytes sent as they are
     */
    private static function escape(string $sequence): Token
    {
        foreach (Scroll::cases() as $scroll) {
            if ($sequence === $scroll->sequence()) {
                return new ScrollSetting($scroll);
            }
        }
        $attribute = strlen($sequence) === 2 ? AttributeReader::read($sequence[1]) : null;

        return $attribute === null ? new Raw($sequence) : new Attribute($attribute);
    }

    /**
     * Position (US) and the 2 bytes after it, as the Minitel reads them (MiniPavi's emulator,
     * locate()): row and column as 0x40 + n, or a row in two digits and column 1
     */
    private static function position(string $sequence): Position
    {
        $first = ord($sequence[1] ?? "\x41");
        $second = ord($sequence[2] ?? "\x41");
        [$row, $col] =
            $first >= 0x30 && $first <= 0x32
                ? [(10 * ($first - 0x30)) + ($second - 0x30), 1]
                : [$first - 0x40, $second - 0x40];

        return new Position($sequence, row: $row, col: $col);
    }
}
