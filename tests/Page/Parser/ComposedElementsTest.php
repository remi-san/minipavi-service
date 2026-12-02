<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Parser\ElementSets;
use MiniPaviService\Page\Parser\PageElements;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Tests\Support\ParsedPages;
use MiniPaviService\Tests\Support\ScreenRows;
use MiniPaviService\Tests\Support\StarsElements;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The display elements a service composes for its pages: the framework's, its own, or some
 * of each
 */
final class ComposedElementsTest extends TestCase
{
    public function testParserHasTheFrameworkElementsByDefault(): void
    {
        $page = (new PageXmlParser((new MessagesXmlParser())->defaults()))->parse(
            '<page type="static"><text row="3">Hello</text></page>',
            ParsedPages::FOLDER,
        );

        self::assertSame(
            [' 3|Hello                                   |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    public function testElementSetsAddTheElementsOfEachSet(): void
    {
        $page = self::parse(
            new ElementSets(new StandardElements(), new StarsElements()),
            '<page type="static"><text row="3">Hello</text><stars row="4" count="2"/></page>',
        );

        self::assertSame(
            [' 3|Hello                                   |', ' 4|**                                      |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    /**
     * @return iterable<string, array{PageElements}>
     */
    public static function setsWithoutTheFrameworkElements(): iterable
    {
        yield 'the service elements alone' => [new StarsElements()];
        yield 'no elements' => [new ElementSets()];
    }

    /**
     * The elements given are all those of the pages: the framework's aren't added to them
     */
    #[DataProvider('setsWithoutTheFrameworkElements')]
    public function testParserHasOnlyTheElementsItIsGiven(PageElements $elements): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 2: <text>: unknown element');

        self::parse($elements, "<page type=\"static\">\n<text>Hello</text></page>");
    }

    public function testElementSetsRefuseTwoElementsOfATag(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Two elements <image>: MiniPaviService\Page\Parser\Element\ImageBuilder and ');

        // When the parser is built (at boot), not when a page is first parsed
        new PageXmlParser(
            (new MessagesXmlParser())->defaults(),
            new ElementSets(new StandardElements(), new StarsElements('image')),
        );
    }

    private static function parse(PageElements $elements, string $xml): Page
    {
        return (new PageXmlParser((new MessagesXmlParser())->defaults(), $elements))->parse(
            $xml,
            ParsedPages::FOLDER,
            name: 'f.xml',
        );
    }
}
