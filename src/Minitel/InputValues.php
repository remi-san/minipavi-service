<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * Texts of a page's input, both ways: what the user typed (Page::inputValues()), and what its
 * fields are prefilled with (Page::inputCommand()). An input field's are its lines (lines());
 * a form's are by the name of each field (fields(), read with get()). Either is read as its
 * texts in order (texts()).
 */
final readonly class InputValues
{
    /**
     * @param list<string> $texts in order: the lines of a field, or the fields of a form
     * @param array<string, string> $byName the fields of a form, by name; none for lines
     */
    private function __construct(
        private array $texts,
        private array $byName,
    ) {}

    /**
     * No text: the fields are empty
     */
    public static function none(): self
    {
        return new self([], []);
    }

    /**
     * The lines of an input field, from its first
     */
    public static function lines(string ...$lines): self
    {
        return new self(array_values($lines), []);
    }

    /**
     * The texts of a form's fields, by name; a field left out is empty
     *
     * @param array<string, string> $texts
     */
    public static function fields(array $texts): self
    {
        return new self(array_values($texts), $texts);
    }

    /**
     * The texts in order: the lines of a field, or the fields of a form
     *
     * @return list<string>
     */
    public function texts(): array
    {
        return $this->texts;
    }

    /**
     * Names of the fields with a text, in their order (none for lines)
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn(int|string $name) => (string) $name, array_keys($this->byName));
    }

    /**
     * Whether there is a text for the field named name (never for lines)
     */
    public function has(string $name): bool
    {
        return \array_key_exists($name, $this->byName);
    }

    /**
     * Text of the field named name
     *
     * @throws InvalidValueException for a name without text: not a field of the form, or
     *                               values of lines
     */
    public function get(string $name): string
    {
        return (
            $this->byName[$name] ?? throw new InvalidValueException(\sprintf(
                'No field "%s" in the values (%s)',
                $name,
                $this->byName === [] ? 'none' : implode(', ', array_keys($this->byName)),
            ))
        );
    }
}
