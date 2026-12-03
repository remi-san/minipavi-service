<?php

declare(strict_types=1);

namespace MiniPaviService\Xml;

/**
 * Reads an XML file with SimpleXML, its errors as an XmlException giving the file and line of
 * the first one, rather than PHP warnings. It clears libxml's error buffer.
 */
final readonly class XmlDocument
{
    /**
     * The root element of the XML
     *
     * @param string $name name of the file, in errors
     *
     * @throws XmlException if it isn't well-formed
     */
    public static function load(string $xml, string $name): \SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $root = simplexml_load_string($xml, class_name: null, options: LIBXML_NOCDATA);
            $error = libxml_get_errors()[0] ?? null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($root === false) {
            if ($error === null) {
                throw new XmlException("{$name}: invalid XML");
            }
            $location = XmlLocation::atLine($name, $error->line);

            throw new XmlException("{$location}: " . trim($error->message));
        }

        return $root;
    }

    /**
     * The root element of the XML, which must be <root>
     *
     * @param string $name name of the file, in errors
     *
     * @throws XmlException if it isn't well-formed, or its root is another element
     */
    public static function withRoot(string $xml, string $name, string $root): \SimpleXMLElement
    {
        $element = self::load($xml, $name);
        if ($element->getName() !== $root) {
            throw new XmlException("{$name}: root element must be <{$root}>, not <" . $element->getName() . '>');
        }

        return $element;
    }
}
