<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser\Tag;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Text\Placeholders;
use MiniPaviService\Xml\XmlElements;
use MiniPaviService\Xml\XmlLocation;

/**
 * An element of a page XML file, as a TagParser reads it: its tag, attributes and text, and
 * where it is in the file, for error messages
 */
final readonly class XmlTag
{
    /** @var array<string, string> */
    public array $attributes;

    public string $text;

    /** where it is in the file, e.g. "home.xml line 3" */
    public XmlLocation $location;

    /**
     * @param string $file name of the page file it is in, in error messages
     *
     * @throws PageXmlException with its location, for a {{...}} that isn't a placeholder in
     *                          one of its attributes or its text (Placeholders::check()),
     *                          which would be shown as it is
     */
    public function __construct(
        public string $name,
        public \SimpleXMLElement $element,
        private string $file,
    ) {
        $this->attributes = XmlElements::attributes($element);
        $this->text = (string) $element;
        $this->location = XmlLocation::of($element, $file);
        $this->check(function (): void {
            foreach ([...$this->attributes, $this->text] as $value) {
                Placeholders::check($value);
            }
        });
    }

    /**
     * The elements in this one, in their order
     *
     * @return list<self>
     */
    public function children(): array
    {
        $children = [];
        foreach (XmlElements::children($this->element) as $name => $element) {
            $children[] = new self($name, $element, $this->file);
        }

        return $children;
    }

    /**
     * Its attributes, to read typed, refusing any but those named: its tag's. An attribute in
     * a namespace (e.g. xsi:noNamespaceSchemaLocation) isn't one of them, and isn't refused.
     *
     * @param string ...$names the attributes its tag takes
     *
     * @throws PageXmlException for another attribute, naming those its tag takes, without
     *                          location
     */
    public function values(string ...$names): AttributeValues
    {
        foreach (array_keys($this->attributes) as $name) {
            if (!\in_array($name, $names, strict: true)) {
                throw new PageXmlException(
                    "unknown attribute \"{$name}\" (" . ($names === [] ? 'none' : implode(', ', $names)) . ')',
                );
            }
        }

        return new AttributeValues($this->attributes);
    }

    /**
     * Whether one of its attributes, or its text, has a {{placeholder}} (each is replaced on
     * its own: {{ in one and }} in another make none)
     */
    public function hasPlaceholder(): bool
    {
        foreach ([...$this->attributes, $this->text] as $value) {
            if (preg_match(Placeholders::PLACEHOLDER, $value) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refuses {{placeholders}} in this element (e.g. in an <input>, which is read before any
     * variable is known)
     *
     * @throws PageXmlException if it has one (hasPlaceholder())
     */
    public function refusePlaceholders(): void
    {
        if ($this->hasPlaceholder()) {
            throw new PageXmlException("no {{placeholders}} in <{$this->name}>");
        }
    }

    /**
     * Error of this element, with its location
     */
    public function error(string $message): PageXmlException
    {
        return new PageXmlException($this->location->errorMessage($this->name, $message));
    }

    /**
     * Result of check, the errors it throws (without location) given this element's location
     *
     * @template T
     *
     * @param \Closure(): T $check
     *
     * @return T
     *
     * @throws PageXmlException
     */
    public function check(\Closure $check): mixed
    {
        try {
            return $check();
        } catch (PageXmlException|InvalidValueException $e) {
            throw new PageXmlException($this->location->errorMessage($this->name, $e->getMessage()), previous: $e);
        }
    }
}
