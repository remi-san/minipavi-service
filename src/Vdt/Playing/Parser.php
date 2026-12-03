<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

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
final class Parser
{
    /**
     * @return list<Token>
     */
    public function parse(string $vdt): array
    {
        $tokens = [];
        $length = strlen($vdt);
        for ($i = 0; $i < $length; $i += strlen($sequence)) {
            $sequence = self::sequenceAt($vdt, $i);
            $tokens[] = self::token($sequence);
        }
        return $tokens;
    }

    /**
     * The bytes of the token at offset i: a control code and the bytes it takes, or a byte.
     * Cut at the end of the content
     */
    private static function sequenceAt(string $vdt, int $i): string
    {
        return match ($vdt[$i]) {
            Videotex::G2, Videotex::G2_SYN => substr($vdt, $i, self::g2Length($vdt, $i)),
            Videotex::REPEAT, Videotex::SEP, Videotex::SS3 => substr($vdt, $i, length: 2), // one byte follows each
            Videotex::POSITION => substr($vdt, $i, length: 3),
            Videotex::ESC => EscapeSequence::at($vdt, $i),
            default => $vdt[$i],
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
     * Escape sequence (EscapeSequence): an attribute (ESC and its byte), or other bytes sent
     * as they are
     */
    private static function escape(string $sequence): Token
    {
        $attribute = strlen($sequence) === 2 ? AttributeReader::read($sequence[1]) : null;

        return $attribute === null ? new Raw($sequence) : new Attribute($attribute);
    }

    /**
     * Position (US) and the 2 bytes after it. As the Minitel reads them (MiniPavi's emulator,
     * locate()): the row and the column as 0x40 + n, or, when the first is 0, 1 or 2, the row
     * in digits (10 times the first, plus the second), the cursor in column 1. Off the screen,
     * the Player ignores it (Cursor::position())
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
