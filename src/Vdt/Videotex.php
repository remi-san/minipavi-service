<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\Vdt\Screen\Attribute\Charset;

/**
 * Videotex codes, by name: control codes and sequences, most of them MiniPaviCli's VDT_*
 * constants (CodesTest checks them). position() and repeat() write the sequences POSITION and
 * REPEAT start. An attribute (a colour, a size, inversion...) is written by its class, in
 * Screen\Attribute (Vdt::attributes(), or its code())
 */
final readonly class Videotex
{
    // Cursor moves: BS, HT, LF, VT and CR
    public const CURSOR_LEFT = "\x08";
    public const CURSOR_RIGHT = "\x09";
    public const CURSOR_DOWN = "\x0A";
    public const CURSOR_UP = "\x0B";
    public const CARRIAGE_RETURN = "\x0D";
    // FF: clears the screen (but row 0), and brings the cursor home
    public const CLEAR_SCREEN = "\x0C";
    // RS: brings the cursor home, row 1, column 1, with the default attributes
    public const HOME = "\x1E";
    // US: positions the cursor, followed by its row and column (0x40 + n each)
    public const POSITION = "\x1F";
    // REP: repeats the last character, followed by the count (0x40 + n)
    public const REPEAT = "\x12";
    // Most repetitions one REP gives: its count, 0x40 + n, stays a 7-bit byte (0x7F)
    public const MAX_REPEAT = 0x3F;
    // SI and SO: the text (G0) and mosaic (G1) character sets (Screen\Attribute\Charset)
    public const TEXT_SET = Charset::Text->value;
    public const MOSAIC_SET = Charset::Mosaic->value;
    // ESC: starts an attribute (ESC <byte>) or a protocol sequence
    public const ESC = "\x1B";
    // SS2: starts a G2 character (e.g. £, or an accent and its letter)
    public const G2 = "\x19";
    // SYN: starts a G2 character too, as SS2 does (MiniPavi's emulator); never written
    public const G2_SYN = "\x16";
    // SUB: shown as an error character
    public const SUB = "\x1A";
    // SEP and SS3: each followed by one byte
    public const SEP = "\x13";
    public const SS3 = "\x1D";
    // CAN: clears the row from the cursor to its end, with the current background color
    public const CLEAR_LINE = "\x18";
    // CON and COF: the cursor shown, or hidden
    public const CURSOR_ON = "\x11";
    public const CURSOR_OFF = "\x14";
    // Back to the standard character sets G0 and G1, after redefined characters (DRCS)
    public const RESET_CHARSETS = "\x1B\x28\x40\x1B\x29\x63";

    /**
     * ESC and the byte after it: the code of an attribute (Screen\Attribute\Attribute::code())
     */
    public static function escape(string $byte): string
    {
        return self::ESC . $byte;
    }

    /**
     * Positions the cursor at row, col: POSITION, then the row and the column, 0x40 + n each
     */
    public static function position(int $row, int $col): string
    {
        return self::POSITION . \chr(0x40 + $row) . \chr(0x40 + $col);
    }

    /**
     * Repeats the last character printed count more times: REPEAT, then the count, 0x40 + n,
     * MAX_REPEAT at most for it to stay a 7-bit byte; beyond, more REPs follow, as the MiniPavi
     * emulator's own encoder writes them. Nothing when there is nothing more to repeat.
     *
     * @param non-negative-int $count
     */
    public static function repeat(int $count): string
    {
        $bytes = '';
        for ($more = $count; $more > 0; $more -= self::MAX_REPEAT) {
            $bytes .= self::REPEAT . \chr(0x40 + min($more, self::MAX_REPEAT));
        }

        return $bytes;
    }
}
