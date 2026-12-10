<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\InvalidValueException;

/**
 * The bound values posted back by the browser are read within (HtmlForm::read()): what it
 * posts may be anything, and PostedValues reads it typed, whatever its size; this refuses a
 * value over maxBytes, before it is used. Immutable.
 *
 * @internal
 */
final readonly class PostedBound
{
    /**
     * @param int $maxBytes the most bytes of each value read
     */
    public function __construct(
        private int $maxBytes,
    ) {}

    /**
     * A value that is text (PostedValues::text())
     *
     * @throws InvalidValueException if it is over maxBytes
     */
    public function text(PostedValues $values, string $name): string
    {
        $text = $values->text($name);
        self::check($name, $text, $this->maxBytes);

        return $text;
    }

    /**
     * A value that is base64, decoded; '' if it isn't base64. Not decoded if it is longer
     * than the base64 of maxBytes
     *
     * @throws InvalidValueException if it, or its base64, is over maxBytes
     */
    public function base64(PostedValues $values, string $name): string
    {
        // 4 characters for each 3 bytes, the last ones padded
        $encoded = $values->text($name);
        self::check($name, $encoded, 4 * intdiv(num1: $this->maxBytes + 2, num2: 3));
        $decoded = (string) base64_decode($encoded, strict: true);
        self::check($name, $decoded, $this->maxBytes);

        return $decoded;
    }

    /**
     * The items of a value that is an array, each as text (PostedValues::texts()): maxCount
     * at most, all together over maxBytes at most
     *
     * @return list<string>
     *
     * @throws InvalidValueException if there are more, or they are over maxBytes
     */
    public function texts(PostedValues $values, string $name, int $maxCount): array
    {
        $texts = $values->texts($name);
        $count = \count($texts);
        if ($count > $maxCount) {
            throw new InvalidValueException("Posted {$count} values of {$name}, over {$maxCount}");
        }
        self::check($name, implode('', $texts), $this->maxBytes);

        return $texts;
    }

    /**
     * @throws InvalidValueException if value is over maxBytes
     */
    private static function check(string $name, string $value, int $maxBytes): void
    {
        $bytes = \strlen($value);
        if ($bytes > $maxBytes) {
            throw new InvalidValueException("Posted {$name} over {$maxBytes} bytes: {$bytes}");
        }
    }
}
