<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * Field of the Minitel screen where the user types, validated with one of the validWith keys
 * (<input> in the page XML format). One line is a text field, where every validWith key
 * validates; several lines are a message, where Suite and Retour move between the lines and
 * the other validWith keys validate. A text field can be masked (a password's): it shows its
 * mask for each character typed.
 */
final readonly class InputField
{
    /**
     * @param Span $span first line of the field
     * @param list<FunctionKey> $validWith keys validating the field
     * @param string $spaceChar shown in the empty cells of the field
     * @param ?Mask $mask shown for each character typed, instead of it; null: what is typed
     *
     * @throws InvalidValueException for a field off the screen, or a masked message (the
     *                               gateway shows what is typed in a message as it is)
     */
    public function __construct(
        public Span $span,
        public int $lines = 1,
        public array $validWith = [FunctionKey::Send],
        public bool $cursor = true,
        public string $spaceChar = '.',
        public ?Mask $mask = null,
    ) {
        $row = $span->start->row;
        if ($lines < 1 || ($row + $lines - 1) > ScreenSize::ROWS) {
            throw new InvalidValueException(
                "Input of {$lines} lines from row {$row} goes past row " . ScreenSize::ROWS,
            );
        }
        if ($mask !== null && $lines > 1) {
            throw new InvalidValueException("A masked input field is one line (lines=\"1\"), not {$lines}");
        }
    }

    /**
     * Checks that a masked field is prefilled with nothing (Mask::checkPrefill())
     *
     * @param InputValues $prefill its lines
     *
     * @throws InvalidValueException for a masked field prefilled with a text
     */
    public function checkPrefill(InputValues $prefill): void
    {
        $this->mask?->checkPrefill(implode('', $prefill->texts()));
    }

    /**
     * Whether it is a message, of several lines, rather than a text field
     */
    public function isMessage(): bool
    {
        return $this->lines > 1;
    }
}
