<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Building;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Page\Display\Element;

/**
 * Builds the display element of a tag of the page XML format (documented in the framework's
 * docs/pages.md, and in schema/page.xsd), from its attributes and text, placed where it is
 * (Placement): what ElementFactory has for each tag. A new element is a builder, given by a
 * PageElements, with the PlacementRule of where it may be, if any; it declares its attributes,
 * and the parser refuses the others.
 */
interface ElementBuilder
{
    /**
     * Tag of the element, e.g. text for <text>
     */
    public function tag(): string;

    /**
     * Names of the attributes of the element, those build() reads (e.g. row, col and color):
     * any other is refused when the page is read, giving the file and line, but those in a
     * namespace (e.g. xsi:noNamespaceSchemaLocation)
     *
     * @return list<string>
     */
    public function attributes(): array;

    /**
     * Element for these attributes and text (placeholders replaced in a template), placed
     * where placement says: e.g. by its row attribute (Placement::placeByRow()), relative to
     * the item inside a <foreach>
     *
     * @throws PageXmlException|InvalidValueException for invalid values, without location
     */
    public function build(AttributeValues $attributes, string $text, Placement $placement): Element;
}
