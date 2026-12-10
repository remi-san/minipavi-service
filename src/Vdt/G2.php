<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

/**
 * Text (UTF-8) as Videotex, as the Minitel shows it: the accented and special characters it
 * has in G2 (SS2, then their code), and each other character as the closest ASCII, or as
 * the ? it shows for a character it doesn't have. Every byte sent is a 7-bit one, so that
 * the Minitel shows what Screen shows. This follows MiniPaviCli's toG2(), except where
 * MiniPavi's emulator shows it wrong (CodesTest names each case)
 *
 * @internal
 */
final readonly class G2
{
    // What the Minitel shows for a character it doesn't have
    private const UNKNOWN = '?';

    // The characters the Minitel has, and their G2 code
    private const CHARACTERS = [
        'é' => Videotex::G2 . "\x42\x65",
        'è' => Videotex::G2 . "\x41\x65",
        'à' => Videotex::G2 . "\x41\x61",
        'ç' => Videotex::G2 . "\x4B\x63",
        'ê' => Videotex::G2 . "\x43\x65",
        'É' => Videotex::G2 . "\x42\x45",
        'È' => Videotex::G2 . "\x41\x45",
        'À' => Videotex::G2 . "\x41\x41",
        'Ç' => Videotex::G2 . "\x4B\x43",
        'Ê' => Videotex::G2 . "\x43\x45",
        'œ' => Videotex::G2 . "\x7A",
        'Œ' => Videotex::G2 . "\x6A",
        'û' => Videotex::G2 . "\x43\x75",
        'ù' => Videotex::G2 . "\x41\x75",
        'ô' => Videotex::G2 . "\x43\x6F",
        'ï' => Videotex::G2 . "\x48\x69",
        'î' => Videotex::G2 . "\x43\x69",
        'ë' => Videotex::G2 . "\x48\x65",
        'Ë' => Videotex::G2 . "\x48\x45",
        'â' => Videotex::G2 . "\x43\x61",
        '£' => Videotex::G2 . "\x23",
        '°' => Videotex::G2 . "\x30",
        '±' => Videotex::G2 . "\x31",
        '÷' => Videotex::G2 . "\x38",
        '←' => Videotex::G2 . "\x2C",
        '↑' => Videotex::G2 . "\x2D",
        '→' => Videotex::G2 . "\x2E",
        '↓' => Videotex::G2 . "\x2F",
        '¼' => Videotex::G2 . "\x3C",
        '½' => Videotex::G2 . "\x3D",
        '¾' => Videotex::G2 . "\x3E",
        'Â' => Videotex::G2 . "\x43\x41",
    ];

    // Characters the Minitel doesn't have, and the closest ASCII it is shown as
    private const SUBSTITUTES = [
        'β' => 'b',
        'ß' => 'ss',
        'ü' => 'u',
        'ú' => 'u',
        'ö' => 'o',
        'ó' => 'o',
        'ò' => 'o',
        'í' => 'i',
        'ì' => 'i',
        'ä' => 'a',
        'á' => 'a',
        'Î' => 'I',
        'ō' => 'o',
        '’' => "'",
        "\u{A0}" => ' ',
        // The narrow no-break space: a French thousands separator, and before ; : ! ?
        "\u{202F}" => ' ',
        'ň' => 'n',
        'ć' => 'c',
        'ř' => 'r',
        'ý' => 'y',
        'š' => 's',
        'ą' => 'a',
        'ā' => 'a',
        // The other Latin-1 letters: without their accent
        'Á' => 'A',
        'Ã' => 'A',
        'Ä' => 'A',
        'Å' => 'A',
        'Æ' => 'AE',
        'Ì' => 'I',
        'Í' => 'I',
        'Ï' => 'I',
        'Ð' => 'D',
        'Ñ' => 'N',
        'Ò' => 'O',
        'Ó' => 'O',
        'Ô' => 'O',
        'Õ' => 'O',
        'Ö' => 'O',
        'Ø' => 'O',
        'Ù' => 'U',
        'Ú' => 'U',
        'Û' => 'U',
        'Ü' => 'U',
        'Ý' => 'Y',
        'Þ' => 'TH',
        'ã' => 'a',
        'å' => 'a',
        'æ' => 'ae',
        'ð' => 'd',
        'ñ' => 'n',
        'õ' => 'o',
        'ø' => 'o',
        'þ' => 'th',
        'ÿ' => 'y',
        // Typographic characters
        '«' => '"',
        '»' => '"',
        '“' => '"',
        '”' => '"',
        '„' => '"',
        '‘' => "'",
        '–' => '-',
        '—' => '-',
        '…' => '...',
        '€' => 'EUR',
    ];

    /**
     * The text as Videotex: control characters become spaces, and each character the
     * Minitel has neither in G2 nor as a substitute (SUBSTITUTES) a single ?, as does each
     * byte that isn't UTF-8
     */
    public static function encode(string $text): string
    {
        return strtr(self::shown($text), self::CHARACTERS);
    }

    /**
     * Characters the Minitel shows for the text, each taking a cell (two in double width)
     */
    public static function length(string $text): int
    {
        return mb_strlen(self::shown($text));
    }

    /**
     * The text (UTF-8) as the Minitel shows it: ASCII and the characters it has in G2
     */
    private static function shown(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F]/', replacement: ' ', subject: $text) ?? $text;
        $text = strtr($text, self::SUBSTITUTES);

        // A character (a lead byte, and as many bytes from 0x80 to 0xBF as it takes), or
        // any other byte from 0x80, which isn't UTF-8
        $shown = preg_replace_callback(
            '/[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3}|[\x80-\xFF]/',
            static fn(array $character): string => \array_key_exists($character[0], self::CHARACTERS)
                ? $character[0]
                : self::UNKNOWN,
            $text,
        );

        return $shown ?? $text;
    }
}
