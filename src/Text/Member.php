<?php

declare(strict_types=1);

namespace MiniPaviService\Text;

use MiniPaviService\InvalidValueException;

/**
 * What a dot of a placeholder's path reads in a value (Placeholders::value()): an element of
 * an array (or ArrayAccess), or a public property of an object
 *
 * @internal
 */
final readonly class Member
{
    private function __construct() {}

    /**
     * The member of value named name
     *
     * @param string $path the placeholder's whole path, for the error
     *
     * @throws InvalidValueException if it hasn't any of that name
     */
    public static function of(mixed $value, string $name, string $path): mixed
    {
        if (is_array($value) && array_key_exists($name, $value)) {
            return $value[$name];
        }
        if ($value instanceof \ArrayAccess && $value->offsetExists($name)) {
            return $value[$name];
        }
        // Its public property (get_object_vars() called from outside sees only those, unlike
        // property_exists()), or one it gives through __isset() and __get()
        if (
            is_object($value)
            && (
                array_key_exists($name, get_object_vars($value))
                || method_exists($value, '__isset') && $value->__isset($name)
            )
        ) {
            return $value->$name;
        }
        throw new InvalidValueException("unknown variable {{{$path}}}: no \"{$name}\" in " . get_debug_type($value));
    }
}
