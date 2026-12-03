<?php

declare(strict_types=1);

namespace MiniPaviService\Xml;

/**
 * Where something is in an XML file, as error messages give it: "home.xml line 3". The
 * parsers of the XML files (pages, messages) and the nodes of a template build their error
 * messages with it, so that they all give it the same way.
 */
final readonly class XmlLocation implements \Stringable
{
    private function __construct(
        private string $file,
        private int $line,
    ) {}

    /**
     * The location of an element
     *
     * @param string $file name of the file it is in, in error messages
     */
    public static function of(\SimpleXMLElement $element, string $file): self
    {
        return new self($file, dom_import_simplexml($element)->getLineNo());
    }

    /**
     * A line of a file (e.g. that of an error of libxml)
     *
     * @param string $file name of the file, in error messages
     */
    public static function atLine(string $file, int $line): self
    {
        return new self($file, $line);
    }

    /**
     * The message of an error of the element of this tag at this location:
     * "home.xml line 3: <text>: row is missing"
     */
    public function errorMessage(string $tag, string $message): string
    {
        return "{$this}: <{$tag}>: {$message}";
    }

    /**
     * "home.xml line 3"
     */
    public function __toString(): string
    {
        return "{$this->file} line {$this->line}";
    }
}
