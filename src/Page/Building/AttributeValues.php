<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Building;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;

/**
 * Attributes of an element of the page XML format, read typed: a value missing gets its
 * default, an invalid one throws a PageXmlException naming the attribute, without location
 * (callers add it)
 */
final readonly class AttributeValues
{
    /**
     * @param array<string, string> $values name => value, as in the XML file (placeholders
     *                                     replaced in a template)
     */
    public function __construct(
        private array $values,
    ) {}

    /**
     * Whether the attribute is given (even empty)
     */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }

    /**
     * The value as it is (not trimmed), or default if absent
     */
    public function string(string $name, string $default = ''): string
    {
        return $this->values[$name] ?? $default;
    }

    /**
     * A value that must be given, trimmed
     *
     * @throws PageXmlException if it is absent or blank
     */
    public function required(string $name): string
    {
        $value = trim($this->string($name));
        if ($value === '') {
            throw new PageXmlException("{$name} is missing");
        }

        return $value;
    }

    /**
     * A number from 0 (digits only), or default if absent
     *
     * @throws PageXmlException if it isn't a number, is negative, or is past PHP_INT_MAX
     */
    public function int(string $name, int $default): int
    {
        return $this->optionalInt($name) ?? $default;
    }

    /**
     * A number from 0 (digits only), or null if absent
     *
     * @throws PageXmlException if it isn't a number, is negative, or is past PHP_INT_MAX
     */
    public function optionalInt(string $name): ?int
    {
        if (!$this->has($name)) {
            return null;
        }
        $value = trim($this->values[$name]);
        if (preg_match('/^-\d+\z/', $value) === 1) {
            throw new PageXmlException("{$name}=\"{$value}\" must be a number from 0");
        }
        if (preg_match('/^\d+\z/', $value) !== 1) {
            throw new PageXmlException("{$name}=\"{$value}\" is not a number");
        }
        $number = (int) $value;
        // Past PHP_INT_MAX, the cast gives PHP_INT_MAX, which isn't the number written
        if ((string) $number !== self::withoutLeadingZeros($value)) {
            throw new PageXmlException("{$name}=\"{$value}\" is too large a number");
        }

        return $number;
    }

    /**
     * The cell of the row and col attributes: row defaultRow and column 1 when they are absent
     *
     * @throws PageXmlException if one isn't a number
     * @throws InvalidValueException for a cell off the screen
     */
    public function position(int $defaultRow = 1): Position
    {
        return new Position($this->int('row', $defaultRow), $this->int('col', default: 1));
    }

    /**
     * Function keys named in the attribute, separated by spaces (FunctionKey::xmlName(): envoi,
     * suite...), or in default if absent
     *
     * @return list<FunctionKey>
     *
     * @throws PageXmlException for an unknown key, or if the names can't be split
     */
    public function functionKeys(string $name, string $default): array
    {
        $names = preg_split('/\s+/', trim($this->string($name, $default)));
        if ($names === false) {
            throw new PageXmlException("{$name}: " . preg_last_error_msg());
        }
        $keys = [];
        foreach ($names as $keyName) {
            $keys[] = FunctionKey::fromXmlName($keyName) ?? throw new PageXmlException(
                "unknown {$name} key \"{$keyName}\" ("
                . implode(', ', array_map(static fn(FunctionKey $key) => $key->xmlName(), FunctionKey::cases()))
                . ')',
            );
        }

        return $keys;
    }

    /**
     * The mask of a field, as it is (not trimmed: it may be a space), or null if absent
     *
     * @throws PageXmlException for anything but one character from space to ~
     */
    public function mask(string $name): ?Mask
    {
        if (!$this->has($name)) {
            return null;
        }
        try {
            return new Mask($this->string($name));
        } catch (InvalidValueException $e) {
            throw new PageXmlException("{$name}: " . $e->getMessage(), previous: $e);
        }
    }

    /**
     * What one of the values gives, or default if absent
     *
     * @template T
     *
     * @param array<string, T> $values value of the attribute => result
     * @param T $default
     *
     * @return T
     *
     * @throws PageXmlException for another value
     */
    public function choice(string $name, array $values, mixed $default): mixed
    {
        if (!$this->has($name)) {
            return $default;
        }
        $value = $this->values[$name];
        if (!array_key_exists($value, $values)) {
            throw new PageXmlException("{$name}=\"{$value}\" must be " . implode(' or ', array_keys($values)));
        }

        return $values[$value];
    }

    /**
     * The one of these cases whose value is the attribute's, or null if absent, e.g.
     * enum('color', ...Color::cases()). At least one case: the attribute's value can't be
     * among none.
     *
     * @template T of \BackedEnum
     *
     * @param T $case
     * @param T ...$cases
     *
     * @return ?T
     *
     * @throws PageXmlException for another value, naming the cases' values
     */
    public function enum(string $name, \BackedEnum $case, \BackedEnum ...$cases): ?\BackedEnum
    {
        if (!$this->has($name)) {
            return null;
        }
        $value = $this->values[$name];
        $cases = [$case, ...$cases];
        foreach ($cases as $candidate) {
            if ((string) $candidate->value === $value) {
                return $candidate;
            }
        }

        throw new PageXmlException("unknown {$name} \"{$value}\" (" . self::values($cases) . ')');
    }

    /**
     * The one of these cases whose value is the attribute's, which must be given (e.g. the
     * type of a <page>), as enum() reads it
     *
     * @template T of \BackedEnum
     *
     * @param T $case
     * @param T ...$cases
     *
     * @return T
     *
     * @throws PageXmlException if it is absent, or for another value, naming the cases' values
     */
    public function requiredEnum(string $name, \BackedEnum $case, \BackedEnum ...$cases): \BackedEnum
    {
        return (
            $this->enum($name, $case, ...$cases) ?? throw new PageXmlException(
                "{$name} is missing (" . self::values([$case, ...$cases]) . ')',
            )
        );
    }

    /**
     * The colour named by the attribute (Color's values: red, blue...), or default if absent:
     * white, the foreground of the screen, unless another is given (e.g. green for a key)
     *
     * @throws PageXmlException for another value, naming the colours
     */
    public function color(string $name, Color $default = Color::White): Color
    {
        return $this->optionalColor($name) ?? $default;
    }

    /**
     * The colour named by the attribute (Color's values: red, blue...), or null if absent (e.g.
     * no background)
     *
     * @throws PageXmlException for another value, naming the colours
     */
    public function optionalColor(string $name): ?Color
    {
        return $this->enum($name, ...Color::cases());
    }

    /**
     * The background colour named by the attribute (as optionalColor()), or null if absent
     *
     * @throws PageXmlException for another value, naming the colours
     */
    public function optionalBackground(string $name): ?BackgroundColor
    {
        $color = $this->optionalColor($name);

        return $color === null ? null : new BackgroundColor($color);
    }

    /**
     * These attributes, with name set to value
     */
    public function with(string $name, string $value): self
    {
        return new self([$name => $value] + $this->values);
    }

    /**
     * Digits without their leading zeros, as a number is written: 0 for zeros only
     */
    private static function withoutLeadingZeros(string $digits): string
    {
        $significant = ltrim($digits, characters: '0');

        return $significant === '' ? '0' : $significant;
    }

    /**
     * The values of these cases, for an error: a, b, c
     *
     * @param list<\BackedEnum> $cases
     */
    private static function values(array $cases): string
    {
        return implode(', ', array_map(static fn(\BackedEnum $case) => $case->value, $cases));
    }
}
