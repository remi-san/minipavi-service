<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\OncePerPage;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Background;
use MiniPaviService\Page\Display\Display;
use MiniPaviService\Page\MinitelPage;
use MiniPaviService\Page\Parser\Element\BackgroundBuilder;
use MiniPaviService\Page\Parser\Element\EndKeyBuilder;
use MiniPaviService\Page\Parser\Element\ImageBuilder;
use MiniPaviService\Page\Parser\Element\KeyBuilder;
use MiniPaviService\Page\Parser\Element\LineBuilder;
use MiniPaviService\Page\Parser\Element\TextBuilder;
use MiniPaviService\Page\Parser\ElementFactory;
use MiniPaviService\Page\Parser\ElementSets;
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\PageMessages;
use MiniPaviService\Page\Parser\PageSettings;
use MiniPaviService\Page\Parser\PageType;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Page\Parser\Tag\ElementTagParser;
use MiniPaviService\Page\Parser\Tag\ForeachTagParser;
use MiniPaviService\Page\Parser\Tag\IfTagParser;
use MiniPaviService\Page\Parser\Tag\IfTest;
use MiniPaviService\Page\Parser\Tag\NodesParser;
use MiniPaviService\Page\Parser\Tag\ParsedNodes;
use MiniPaviService\Page\Parser\Tag\TagPosition;
use MiniPaviService\Page\Parser\Tag\XmlTag;
use MiniPaviService\Page\Setup;
use MiniPaviService\Page\StaticContent;
use MiniPaviService\Page\Template\ElementNode;
use MiniPaviService\Page\Template\ForeachLoop;
use MiniPaviService\Page\Template\ForeachNode;
use MiniPaviService\Page\Template\IfNode;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Tests\Support\Page\StarsElements;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The elements a service adds to the page format, and their errors
 */
#[CoversClass(AttributeValues::class)]
#[CoversClass(OncePerPage::class)]
#[CoversClass(Placement::class)]
#[CoversClass(Background::class)]
#[CoversClass(Display::class)]
#[CoversClass(MinitelPage::class)]
#[CoversClass(ElementFactory::class)]
#[CoversClass(ElementSets::class)]
#[CoversClass(BackgroundBuilder::class)]
#[CoversClass(EndKeyBuilder::class)]
#[CoversClass(ImageBuilder::class)]
#[CoversClass(KeyBuilder::class)]
#[CoversClass(LineBuilder::class)]
#[CoversClass(TextBuilder::class)]
#[CoversClass(PageFiles::class)]
#[CoversClass(PageMessages::class)]
#[CoversClass(PageSettings::class)]
#[CoversClass(PageType::class)]
#[CoversClass(PageXmlParser::class)]
#[CoversClass(StandardElement::class)]
#[CoversClass(StandardElements::class)]
#[CoversClass(ElementTagParser::class)]
#[CoversClass(ForeachLoop::class)]
#[CoversClass(ForeachTagParser::class)]
#[CoversClass(IfTagParser::class)]
#[CoversClass(IfTest::class)]
#[CoversClass(NodesParser::class)]
#[CoversClass(ParsedNodes::class)]
#[CoversClass(TagPosition::class)]
#[CoversClass(XmlTag::class)]
#[CoversClass(Setup::class)]
#[CoversClass(StaticContent::class)]
#[CoversClass(TemplateContent::class)]
#[CoversClass(ElementNode::class)]
#[CoversClass(ForeachNode::class)]
#[CoversClass(IfNode::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
final class ServiceElementsTest extends TestCase
{
    public function testServiceAddsItsElements(): void
    {
        $parser = self::parser();
        $static = $parser->parse(<<<'XML'
            <page type="static">
              <picture>images/logo.vdt</picture>
              <text row="4">Note</text>
              <stars row="5" count="4"/>
            </page>
            XML, ParsedPages::FOLDER);
        $template = $parser->parse(<<<'XML'
            <page type="template">
              <foreach items="notes" as="note" row="5">
                <stars row="0" count="{{note}}"/>
              </foreach>
            </page>
            XML, ParsedPages::FOLDER);

        self::assertSame(
            [
                ' 1|##                                      |',
                ' 2|ok                                      |',
                ' 4|Note                                    |',
                ' 5|****                                    |',
            ],
            ScreenRows::drawn($static->display(new Terminal())),
        );
        self::assertSame(
            [' 5|**                                      |', ' 6|*****                                   |'],
            ScreenRows::drawn($template->display(new Terminal(), ['notes' => [2, 5]])),
        );
    }

    public function testServiceElementDecidesWhereItIsDrawnInAForeach(): void
    {
        $parser = self::parser();
        $page = $parser->parse(<<<'XML'
            <page type="template">
              <foreach items="notes" as="note" row="5">
                <picture>images/logo.vdt</picture>
                <stars row="0" count="{{note}}"/>
              </foreach>
            </page>
            XML, ParsedPages::FOLDER);

        // <stars> at the item's row, <picture> at its own place
        self::assertSame(
            [
                ' 1|##                                      |',
                ' 2|ok                                      |',
                ' 5|***                                     |',
            ],
            ScreenRows::drawn($page->display(new Terminal(), ['notes' => [3]])),
        );
    }

    public function testServiceElementWithoutPlaceholdersInAForeachIsBuiltWhenThePageIsRead(): void
    {
        $parser = self::parser();
        // Built when read, before its items' rows are known: what it places by row can't fail
        $page = $parser->parse(
            '<page type="template"><foreach items="notes" as="note" row="3"><stars row="1" count="2"/></foreach></page>',
            ParsedPages::FOLDER,
        );

        self::assertSame(
            [' 4|**                                      |', ' 5|**                                      |'],
            ScreenRows::drawn($page->display(new Terminal(), ['notes' => [1, 2]])),
        );
    }

    public function testServiceElementCanBeOnThePageOnly(): void
    {
        $parser = self::parser();
        $page = $parser->parse('<page type="template"><if test="signed"><signature/></if></page>', ParsedPages::FOLDER);

        self::assertSame(
            ['24|Signed                                  |'],
            ScreenRows::drawn($page->display(new Terminal(), ['signed' => true])),
        );
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 3: <signature>: not inside <foreach>');

        // Refused when the page is read, even deep in the <foreach>
        $parser->parse(
            "<page type=\"template\">\n<foreach items=\"a\" as=\"b\"><if test=\"b\">\n<signature/></if></foreach></page>",
            ParsedPages::FOLDER,
            name: 'f.xml',
        );
    }

    public function testServiceElementDrawnOncePerPageIsRefusedASecondTime(): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 2: <signature>: only one <signature> per page');

        self::parser()
            ->parse(
                "<page type=\"template\"><if test=\"a\"><signature/></if><stars count=\"1\"/>\n<signature/></page>",
                ParsedPages::FOLDER,
                name: 'f.xml',
            );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function takenTags(): iterable
    {
        yield 'a framework element' => ['text'];
        yield 'an instruction' => ['foreach'];
        yield 'the input' => ['input'];
        yield 'a condition' => ['if'];
        // Also read by the parser for the page's messages
        yield 'a message' => ['message'];
    }

    #[DataProvider('takenTags')]
    public function testServiceElementTakesNoTagOfTheFormat(string $tag): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("<{$tag}>");

        // When the parser is built (at boot), not when a page is first parsed
        new PageXmlParser(
            (new MessagesXmlParser())->defaults(),
            new ElementSets(new StandardElements(), new StarsElements($tag)),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bracesSplitAcrossValues(): iterable
    {
        yield 'between an attribute and the text' => ['<stars count="2" note="{{a">}}</stars>'];
        yield 'between two attributes' => ['<stars count="2" note="{{a" end="}}"/>'];
        yield 'with a name split' => ['<stars count="2" note="{{a">b}}</stars>'];
    }

    /**
     * A placeholder is in one value: {{ in a value and }} in another make none
     */
    #[DataProvider('bracesSplitAcrossValues')]
    public function testPlaceholderIsNotSplitAcrossValues(string $stars): void
    {
        $parser = self::parser();

        $page = $parser->parse("<page type=\"static\">{$stars}</page>", ParsedPages::FOLDER);

        self::assertSame(
            [' 1|**                                      |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    public function testInvalidValueOfAServiceElementGivesTheLine(): void
    {
        $parser = self::parser();

        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('stars.xml line 2: <stars>: Row 30 is off the screen (0 to 24)');

        $parser->parse("<page type=\"static\">\n<stars row=\"30\"/></page>", ParsedPages::FOLDER, name: 'stars.xml');
    }

    /**
     * A service's element takes the attributes its builder declares: any other is refused, as
     * one of the framework's elements does
     */
    public function testUnknownAttributeOfAServiceElementGivesTheLine(): void
    {
        $parser = self::parser();

        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('stars.xml line 2: <stars>: unknown attribute "cuont" (count, row, note, end)');

        $parser->parse("<page type=\"static\">\n<stars cuont=\"3\"/></page>", ParsedPages::FOLDER, name: 'stars.xml');
    }

    public function testServiceElementWithoutAttributesRefusesAny(): void
    {
        $parser = self::parser();

        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('stars.xml line 1: <signature>: unknown attribute "row" (none)');

        $parser->parse('<page type="static"><signature row="2"/></page>', ParsedPages::FOLDER, name: 'stars.xml');
    }

    public function testBugOfAServiceElementIsntAnErrorOfThePage(): void
    {
        $parser = self::parser();

        // Not a PageXmlException: nothing to fix in the page
        $this->expectExceptionObject(new \InvalidArgumentException('a bug building <broken>'));

        $parser->parse('<page type="static"><broken/></page>', ParsedPages::FOLDER);
    }

    public function testBugOfAServiceElementIsntAnErrorOfTheTemplate(): void
    {
        $page = self::parser()->parse('<page type="template"><broken row="{{row}}"/></page>', ParsedPages::FOLDER);

        // Not a TemplateException: nothing to fix in the page
        $this->expectExceptionObject(new \InvalidArgumentException('a bug building <broken>'));

        $page->display(new Terminal(), ['row' => 3]);
    }

    /**
     * Parser of the framework's elements and the service's
     */
    private static function parser(): PageXmlParser
    {
        return new PageXmlParser(
            (new MessagesXmlParser())->defaults(),
            new ElementSets(new StandardElements(), new StarsElements()),
        );
    }
}
