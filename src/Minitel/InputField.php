<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * Field of the Minitel screen where the user types, validated with one of the validWith keys
 * (<input>): a text field on one line, which can be masked, or a message on several, where
 * Suite and Retour move between the lines.
 */
final readonly class InputField implements PageInput
{
    // Lines of a field by default (an <input> without lines too): a text field
    public const DEFAULT_LINES = 1;

    /**
     * @param Span $span first line of the field
     * @param int $lines of the field, from the span's row
     * @param list<FunctionKey> $validWith keys validating the field
     * @param InputDisplay $display the cursor, and what the empty cells show
     * @param ?Mask $mask shown for each character typed, instead of it; null: what is typed
     *
     * @throws InvalidValueException for a field off the screen, or a masked message (the
     *                               gateway shows what is typed in a message as it is)
     */
    public function __construct(
        public Span $span,
        public int $lines = self::DEFAULT_LINES,
        public array $validWith = [FunctionKey::Send],
        public InputDisplay $display = new InputDisplay(),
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
     * What the gateway sent back (one text per line, in order) as its lines: no more than it
     * has, each cut to its length, what the Minitel can send at most
     *
     * @param list<string> $content
     */
    public function valuesOf(array $content): InputValues
    {
        return InputValues::lines(...array_map(
            $this->span->cut(...),
            \array_slice($content, offset: 0, length: $this->lines),
        ));
    }

    /**
     * Whether it is a message, of several lines, rather than a text field
     */
    public function isMessage(): bool
    {
        return $this->lines > 1;
    }
}
