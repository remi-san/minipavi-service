<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Xml;

use MiniPaviService\Xml\XmlDocument;
use MiniPaviService\Xml\XmlLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(XmlLocation::class)]
final class XmlLocationTest extends TestCase
{
    public function testGivesTheFileAndLineOfAnElement(): void
    {
        $root = XmlDocument::load("<page>\n\n  <text/>\n</page>", 'home.xml');
        $text = $root->children()[0] ?? self::fail('No <text>');

        self::assertSame('home.xml line 3', (string) XmlLocation::of($text, 'home.xml'));
        self::assertSame('home.xml line 1', (string) XmlLocation::of($root, 'home.xml'));
    }

    public function testGivesALineOfAFile(): void
    {
        self::assertSame('messages.xml line 7', (string) XmlLocation::atLine('messages.xml', 7));
    }

    public function testErrorMessageGivesTheLocationAndTag(): void
    {
        self::assertSame('home.xml line 3: <text>: row is missing', XmlLocation::atLine('home.xml', 3)->errorMessage(
            'text',
            'row is missing',
        ));
    }
}
