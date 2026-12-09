<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

/**
 * How an input field (InputField) or a form (InputForm) shows where the user types: with the
 * cursor or without, and the character shown in its empty cells
 */
final readonly class InputDisplay
{
    // Shown in the empty cells of a field, unless it says otherwise
    public const SPACE_CHAR = '.';

    /**
     * @param bool $cursor whether the cursor shows in the field
     * @param string $spaceChar shown in the empty cells of the field
     */
    public function __construct(
        public bool $cursor = true,
        public string $spaceChar = self::SPACE_CHAR,
    ) {}
}
