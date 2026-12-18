<?php

declare(strict_types=1);

namespace MiniPaviService\Xml;

use MiniPaviService\InvalidValueException;

/**
 * Elements of SimpleXML, typed: the child elements of an element, and its attributes, by
 * name, refusing those its tag doesn't take. Used by the parsers of the XML files (pages,
 * messages).
 *
 * @internal
 */
final readonly class XmlElements
{
    /**
     * Child elements, by tag (a tag may come more than once)
     *
     * @return \Generator<string, \SimpleXMLElement>
     */
    public static function children(\SimpleXMLElement $parent): \Generator
    {
        foreach ($parent->children() ?? [] as $tag => $child) {
            yield $tag => $child;
        }
    }

    /**
     * Attributes, by name
     *
     * @return array<string, string>
     */
    public static function attributes(\SimpleXMLElement $element): array
    {
        $attributes = [];
        foreach ($element->attributes() ?? [] as $name => $value) {
            $attributes[$name] = (string) $value;
        }

        return $attributes;
    }

    /**
     * Refuses any attribute but those named: those its tag takes. An attribute in a namespace
     * (e.g. xsi:noNamespaceSchemaLocation) isn't among attributes(), and isn't refused.
     *
     * @param array<string, string> $attributes an element's, as attributes() gives them
     * @param string ...$names the attributes its tag takes
     *
     * @throws InvalidValueException for another attribute, naming those its tag takes, without
     *                               location (callers add it)
     */
    public static function refuseOtherAttributes(array $attributes, string ...$names): void
    {
        foreach (array_keys($attributes) as $name) {
            if (!\in_array($name, $names, strict: true)) {
                throw new InvalidValueException(
                    "unknown attribute \"{$name}\" (" . ($names === [] ? 'none' : implode(', ', $names)) . ')',
                );
            }
        }
    }
}
