<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * Field of a form (InputForm): a line of the screen where the user types, read by its name
 * (InputValues::get()); <input name> in a <form> of the page XML format
 */
final readonly class FormField
{
    /**
     * @param string $name what its text is read and prefilled by
     * @param Span $span cells where the user types, on a row of the page (not the status row)
     *
     * @throws InvalidValueException for a field without a name, or on the status row
     */
    public function __construct(
        public string $name,
        public Span $span,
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
