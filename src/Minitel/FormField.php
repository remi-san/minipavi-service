<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * Field of a form (InputForm): a line of the screen where the user types, read by its name
 * (InputValues::get()); <input name> in a <form> of the page XML format. It can be masked (a
 * password's): it shows its mask for each character typed.
 */
final readonly class FormField
{
    /**
     * @param string $name what its text is read and prefilled by
     * @param Span $span cells where the user types, on a row of the page (not the status row)
     * @param ?Mask $mask shown for each character typed, instead of it; null: what is typed
     *
     * @throws InvalidValueException for a field without a name, or on the status row
     */
    public function __construct(
        public string $name,
        public Span $span,
        public ?Mask $mask = null,
    ) {
        if ($name === '') {
            throw new InvalidValueException('A form field has a name');
        }
        if ($span->start->row < 1) {
            throw new InvalidValueException(
                "Field \"{$name}\" is on row 0: a form field is on rows 1 to " . ScreenSize::ROWS,
            );
        }
    }

    /**
     * Checks that a masked field is prefilled with nothing (Mask::checkPrefill())
     *
     * @throws InvalidValueException for a masked field prefilled with a text, naming it
     */
    public function checkPrefill(string $text): void
    {
        try {
            $this->mask?->checkPrefill($text);
        } catch (InvalidValueException $e) {
            throw new InvalidValueException("Field \"{$this->name}\": " . lcfirst($e->getMessage()), previous: $e);
        }
    }

    /**
     * Checks it can come after before in a form: they have different names, and share no cell
     *
     * @throws InvalidValueException for two fields of the same name, or sharing a cell
     */
    public function checkAfter(self $before): void
    {
        if ($before->name === $this->name) {
            throw new InvalidValueException("Two fields of the form are named \"{$this->name}\"");
        }
        if ($before->overlaps($this)) {
            throw new InvalidValueException("Fields \"{$before->name}\" and \"{$this->name}\" overlap");
        }
    }

    /**
     * Whether it shares a cell with another field
     */
    public function overlaps(self $other): bool
    {
        return (
            $this->span->start->row === $other->span->start->row
            && $this->span->start->col < ($other->span->start->col + $other->span->length)
            && $other->span->start->col < ($this->span->start->col + $this->span->length)
        );
    }
}
