<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * What a masked field (a password's) shows for each character typed, instead of it (mask in
 * the page XML format); the gateway sends back what was typed. It is written to the Minitel
 * as it is, so it is one printable ASCII character, from space to ~.
 */
final readonly class Mask
{
    /**
     * @throws InvalidValueException for anything but one character from space to ~
     */
    public function __construct(
        public string $character,
    ) {
        if (preg_match('/\A[\x20-\x7E]\z/', $character) !== 1) {
            throw new InvalidValueException(
                "A mask is one character from space to ~ (U+0020 to U+007E), not \"{$character}\"",
            );
        }
    }

    /**
     * What the Minitel shows of a text typed in the field: the mask's character for each of
     * its characters
     */
    public function shown(string $typed): string
    {
        return str_repeat($this->character, mb_strlen($typed));
    }

    /**
     * Checks that a masked field is prefilled with nothing: the gateway would show its
     * prefill as it is (for good in an input field, until the cursor reaches it in a form)
     *
     * @throws InvalidValueException for a text
     */
    public function checkPrefill(string $text): void
    {
        if ($text !== '') {
            throw new InvalidValueException(
                "A masked field isn't prefilled: the gateway would show its prefill as it is, not masked",
            );
        }
    }
}
