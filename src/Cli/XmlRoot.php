<?php

declare(strict_types=1);

namespace MiniPaviService\Cli;

/**
 * The root element of an XML file, which tells pages (<page>) from the other XML files (e.g.
 * messages.xml) for LintCommand
 *
 * @internal
 */
final readonly class XmlRoot
{
    private function __construct() {}

    /**
     * Whether the root element of the content is <page>; content that can't be read, or isn't
     * valid XML, is taken as a page, so that the parser gives its error
     */
    public static function isPage(?string $content): bool
    {
        // Read up to the root element only: the parser reads the whole content next
        $previous = libxml_use_internal_errors(true);
        try {
            $reader = new \XMLReader();
            // Empty content can't be read, as XMLReader::XML() refuses it
            if ($content === null || $content === '' || !$reader->XML($content)) {
                return true;
            }
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::ELEMENT) {
                    return $reader->name === 'page';
                }
            }

            return true;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
