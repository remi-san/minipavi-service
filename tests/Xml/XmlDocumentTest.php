<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Xml;

use MiniPaviService\Xml\XmlDocument;
use MiniPaviService\Xml\XmlException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(XmlDocument::class)]
final class XmlDocumentTest extends TestCase
{
    public function testReadsTheRootWithCdataAsText(): void
    {
        $root = XmlDocument::withRoot('<page><text><![CDATA[a < b]]></text></page>', name: 'home.xml', root: 'page');

        $text = $root->children()[0] ?? self::fail('No <text>');
        self::assertSame('a < b', (string) $text);
        // A text node, not a CDATA section, which the page parser wouldn't read as text
        self::assertSame(XML_TEXT_NODE, dom_import_simplexml($text)->firstChild?->nodeType);
    }

    public function testLoadReadsAnyRoot(): void
    {
        $root = XmlDocument::load('<services><service code="A"/></services>', name: 'services.xml');

        self::assertSame('services', $root->getName());
        self::assertSame('A', (string) $root->service['code']);
    }

    public function testMalformedXmlGivesTheFileAndLine(): void
    {
        $this->expectException(XmlException::class);
        // libxml's message, without its line break
        $this->expectExceptionMessageMatches(
            '/^home\.xml line 2: Opening and ending tag mismatch: text line 2 and page\z/',
        );

        XmlDocument::load("<page>\n<text></page>", name: 'home.xml');
    }

    public function testEmptyContentIsAnError(): void
    {
        try {
            XmlDocument::load('', name: 'home.xml');
            self::fail('No XmlException');
        } catch (XmlException $e) {
            // Depending on its version, libxml gives no error for it (2.9.13), or one at line 1
            self::assertContains($e->getMessage(), ['home.xml: invalid XML', 'home.xml line 1: Document is empty']);
        }
    }

    public function testAnotherRootIsAnError(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('home.xml: root element must be <page>, not <messages>');

        XmlDocument::withRoot('<messages/>', name: 'home.xml', root: 'page');
    }

    public function testReportsAnErrorOfItsOwnXmlOnly(): void
    {
        $previous = libxml_use_internal_errors(true);
        try {
            // An error the service's own code left in libxml's buffer, at line 3
            simplexml_load_string("<a>\n\n<b></a>");

            $this->expectException(XmlException::class);
            $this->expectExceptionMessageMatches('/^home\.xml line 1: /');

            XmlDocument::load('<page>', name: 'home.xml');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function testLeavesNoErrorInLibxmlBuffer(): void
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $thrown = false;
            try {
                XmlDocument::load('<page>', name: 'home.xml');
            } catch (XmlException) {
                $thrown = true;
            }

            self::assertTrue($thrown);
            self::assertTrue(libxml_use_internal_errors());
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    public function testLeavesLibxmlAsItWas(): void
    {
        $previous = libxml_use_internal_errors(false);
        try {
            $thrown = false;
            try {
                XmlDocument::load('<page>', name: 'home.xml');
            } catch (XmlException) {
                $thrown = true;
            }

            self::assertTrue($thrown);
            self::assertFalse(libxml_use_internal_errors());
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }
}
