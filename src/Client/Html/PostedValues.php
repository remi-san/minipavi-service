<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

/**
 * Values the browser posted back with HtmlForm's page, by name: its form's, or those of the
 * input's JSON in it (HtmlInputJson). What the browser posts may be anything, so they are
 * read typed: a value missing, or of another type, gives nothing. Immutable.
 *
 * @internal
 */
final readonly class PostedValues
{
    /**
     * @param array<mixed> $values
     */
    private function __construct(
        private array $values,
    ) {}

    /**
     * The values of an array (a parsed form, a JSON object); none for anything else
     */
    public static function of(mixed $values): self
    {
        return new self(\is_array($values) ? $values : []);
    }

    /**
     * A value that is text; '' otherwise
     */
    public function text(string $name): string
    {
        $value = $this->values[$name] ?? null;

        return \is_string($value) ? $value : '';
    }

    /**
     * A value that is an int; null otherwise
     */
    public function int(string $name): ?int
    {
        $value = $this->values[$name] ?? null;

        return \is_int($value) ? $value : null;
    }

    /**
     * Whether a value is true: anything else isn't
     */
    public function isTrue(string $name): bool
    {
        return ($this->values[$name] ?? false) === true;
    }

    /**
     * The items of a value that is an array, each as text ('' for one that isn't); none for
     * another value
     *
     * @return list<string>
     */
    public function texts(string $name): array
    {
        return array_map(static fn(mixed $item) => \is_string($item) ? $item : '', $this->items($name));
    }

    /**
     * The items of a value that is an array, each read as values (of()); none for another
     * value
     *
     * @return list<self>
     */
    public function objects(string $name): array
    {
        return array_map(self::of(...), $this->items($name));
    }

    /**
     * @return list<mixed>
     */
    private function items(string $name): array
    {
        $value = $this->values[$name] ?? null;

        return \is_array($value) ? array_values($value) : [];
    }
}
