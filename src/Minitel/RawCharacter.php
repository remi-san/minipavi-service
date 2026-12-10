<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * A character the gateway writes to the Minitel as it is, not encoded as text is (G2): one
 * printable ASCII character, from space to ~ (a Mask's, that of an InputDisplay's empty cells)
 */
final readonly class RawCharacter
{
    private function __construct() {}

    /**
     * Checks that the character is one the gateway can write as it is
     *
     * @param string $what what it is, starting the message of the exception ("A mask is")
     *
     * @throws InvalidValueException for anything but one character from space to ~
     */
    public static function check(string $character, string $what): void
    {
        if (preg_match('/\A[\x20-\x7E]\z/', $character) !== 1) {
            throw new InvalidValueException(
                "{$what} one character from space to ~ (U+0020 to U+007E), not \"{$character}\"",
            );
        }
    }
}
