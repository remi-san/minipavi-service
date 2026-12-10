<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * How an input field (InputField) or a form (InputForm) shows where the user types: with the
 * cursor or without, and the character shown in its empty cells. The gateway writes that
 * character to the Minitel as it is (MiniPavi 1.6.1, MiniPavi::addCommandInput*()), so it is
 * a RawCharacter: one printable ASCII character, from space to ~ (a space for blank cells)
 */
final readonly class InputDisplay
{
    // Shown in the empty cells of a field, unless it says otherwise
    public const SPACE_CHAR = '.';

    /**
     * @param bool $cursor whether the cursor shows in the field
     * @param string $spaceChar shown in the empty cells of the field
     *
     * @throws InvalidValueException for a spaceChar that isn't one character from space to ~
     */
    public function __construct(
        public bool $cursor = true,
        public string $spaceChar = self::SPACE_CHAR,
    ) {
        self::checkSpaceChar($spaceChar);
    }

    /**
     * Checks that a character can show in the empty cells of a field
     *
     * @throws InvalidValueException for anything but one character from space to ~
     */
    public static function checkSpaceChar(string $character): void
    {
        RawCharacter::check($character, 'The empty cells of a field show');
    }
}
