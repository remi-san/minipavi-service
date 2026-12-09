<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\OncePerPage;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Building\PlacementRule;
use MiniPaviService\Page\Display\Background;
use MiniPaviService\Page\Display\Display;
use MiniPaviService\Page\Display\EndKey;
use MiniPaviService\Page\Display\Line;
use MiniPaviService\Page\MinitelPage;
use MiniPaviService\Page\Parser\Element\BackgroundBuilder;
use MiniPaviService\Page\Parser\Element\EndKeyBuilder;
use MiniPaviService\Page\Parser\Element\ImageBuilder;
use MiniPaviService\Page\Parser\Element\KeyBuilder;
use MiniPaviService\Page\Parser\Element\LineBuilder;
use MiniPaviService\Page\Parser\Element\TextBuilder;
use MiniPaviService\Page\Parser\ElementFactory;
use MiniPaviService\Page\Parser\ElementSets;
use MiniPaviService\Page\Parser\PageElements;
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\PageMessages;
use MiniPaviService\Page\Parser\PageSettings;
use MiniPaviService\Page\Parser\PageType;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Page\Parser\Tag\ElementTagParser;
use MiniPaviService\Page\Parser\Tag\NodesParser;
use MiniPaviService\Page\Parser\Tag\ParsedNodes;
use MiniPaviService\Page\Parser\Tag\TagPosition;
use MiniPaviService\Page\Parser\Tag\XmlTag;
use MiniPaviService\Page\Setup;
use MiniPaviService\Page\StaticContent;
use MiniPaviService\Page\Template\ElementNode;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Tests\Support\Page\RulesOnly;
use MiniPaviService\Tests\Support\Page\StarsElements;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The display elements a service composes for its pages: the framework's, its own, or some
 * of each
 */
#[CoversClass(AttributeValues::class)]
#[CoversClass(OncePerPage::class)]
#[CoversClass(Placement::class)]
#[CoversClass(Background::class)]
#[CoversClass(Display::class)]
#[CoversClass(EndKey::class)]
#[CoversClass(Line::class)]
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
#[CoversClass(NodesParser::class)]
#[CoversClass(ParsedNodes::class)]
#[CoversClass(TagPosition::class)]
#[CoversClass(XmlTag::class)]
#[CoversClass(Setup::class)]
#[CoversClass(StaticContent::class)]
#[CoversClass(TemplateContent::class)]
#[CoversClass(ElementNode::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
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

    /** An element of each tag of the framework, drawn without error */
    private const ELEMENTS = [
        'background' => '<background>images/logo.vdt</background>',
        'image' => '<image row="2">images/logo.vdt</image>',
        'text' => '<text row="2">Hello</text>',
        'line' => '<line row="2" length="3"/>',
        'key' => '<key row="2">Envoi</key>',
        'endkey' => '<endkey/>',
    ];

    /**
     * Each framework element, with an element of its tag: a new one fails until it has its own
     *
     * @return iterable<string, array{StandardElement, string}>
     */
    public static function frameworkElements(): iterable
    {
        foreach (StandardElement::cases() as $element) {
            yield $element->value => [$element, self::ELEMENTS[$element->value]];
        }
    }

    /**
     * The other framework elements are kept
     */
    #[DataProvider('frameworkElements')]
    public function testServiceRemovesAFrameworkElement(StandardElement $removed, string $element): void
    {
        $elements = (new StandardElements())->without($removed);
        foreach (self::frameworkElements() as [$kept, $keptElement]) {
            if ($kept === $removed) {
                continue;
            }
            self::parse($elements, "<page type=\"static\">{$keptElement}</page>");
        }

        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage("f.xml line 2: <{$removed->value}>: unknown element");

        self::parse($elements, "<page type=\"static\">\n{$element}</page>");
    }

    public function testServiceRemovesSeveralFrameworkElements(): void
    {
        $elements = (new StandardElements())->without(StandardElement::Background, StandardElement::Image);
        $page = self::parse($elements, '<page type="static"><text row="3">Hello</text></page>');

        self::assertSame(
            [' 3|Hello                                   |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 1: <image>: unknown element');

        self::parse($elements, '<page type="static"><image>images/logo.vdt</image></page>');
    }

    public function testServiceBuildsASetLeavingFrameworkElementsOut(): void
    {
        $elements = new StandardElements(StandardElement::Background, StandardElement::Image);
        $page = self::parse($elements, '<page type="static"><text row="3">Hello</text></page>');

        self::assertSame(
            [' 3|Hello                                   |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 1: <background>: unknown element');

        self::parse($elements, '<page type="static"><background>images/logo.vdt</background></page>');
    }

    /**
     * The elements given by name are left out as those given in order, even when those left out
     * after them are given by the same name
     */
    public function testServiceNamesTheFrameworkElementsItLeavesOut(): void
    {
        $elements = (new StandardElements(removed: StandardElement::Image))->without(removed: StandardElement::Text);
        $page = self::parse($elements, '<page type="static"><line row="3"/></page>');

        self::assertSame(
            [' 3|────────────────────────────────────────|'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 1: <image>: unknown element');

        self::parse($elements, '<page type="static"><image>images/logo.vdt</image></page>');
    }

    public function testElementsAreLeftOutOfANewSet(): void
    {
        $all = new StandardElements();
        $withoutImage = $all->without(StandardElement::Image);
        $withoutBoth = $withoutImage->without(StandardElement::Text);
        $xml = '<page type="static"><image row="2">images/logo.vdt</image><text row="5">Hello</text></page>';

        // Neither the set it is left out of nor the elements left out before change
        self::assertSame(
            [
                ' 2|##                                      |',
                ' 3|ok                                      |',
                ' 5|Hello                                   |',
            ],
            ScreenRows::drawn(self::parse($all, $xml)->display(new Terminal())),
        );
        self::assertSame(
            [' 5|Hello                                   |'],
            ScreenRows::drawn(
                self::parse($withoutImage, '<page type="static"><text row="5">Hello</text></page>')
                    ->display(new Terminal()),
            ),
        );
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 1: <image>: unknown element');

        self::parse($withoutBoth, $xml);
    }

    public function testServiceReplacesAFrameworkElementByRemovingIt(): void
    {
        $page = self::parse(
            new ElementSets((new StandardElements())->without(StandardElement::Image), new StarsElements('image')),
            '<page type="static"><image>images/logo.vdt</image><text row="3">Hello</text></page>',
        );

        // The service's <image>: its tag as a text on row 1
        self::assertSame(
            [' 1|image                                   |', ' 3|Hello                                   |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    public function testServiceElementTakingTheTagOfOneLeftOutMayBeAnywhere(): void
    {
        // <endkey>, once per page, is left out with its rule
        $page = self::parse(
            new ElementSets((new StandardElements())->without(StandardElement::EndKey), new StarsElements('endkey')),
            '<page type="template"><foreach items="items" as="item"><endkey/></foreach></page>',
        );

        self::assertSame(
            [' 1|endkey                                  |'],
            ScreenRows::drawn($page->display(new Terminal(), ['items' => [1]])),
        );
    }

    public function testServiceRuleAppliesToAnotherSetsElement(): void
    {
        $elements = new ElementSets(new StandardElements(), new RulesOnly(new OncePerPage('text')));
        $page = self::parse($elements, '<page type="static"><text row="3">Hello</text></page>');

        self::assertSame(
            [' 3|Hello                                   |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('f.xml line 2: <text>: not inside <foreach>');

        self::parse(
            $elements,
            "<page type=\"template\"><foreach items=\"a\" as=\"b\">\n<text>Hello</text></foreach></page>",
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function placesRefusedByEitherRule(): iterable
    {
        yield 'by the service, on the page' => ['<endkey/>', 'f.xml line 2: <endkey>: nowhere'];
        yield 'by the framework, in a <foreach>' => [
            '<foreach items="a" as="b"><endkey/></foreach>',
            'f.xml line 2: <endkey>: not inside <foreach>',
        ];
    }

    #[DataProvider('placesRefusedByEitherRule')]
    public function testEveryRuleOfAnElementApplies(string $content, string $error): void
    {
        $nowhere = new class implements PlacementRule {
            public function tag(): string
            {
                return 'endkey';
            }

            public function check(Placement $placement): void
            {
                throw new PageXmlException('nowhere');
            }
        };

        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage($error);

        self::parse(
            new ElementSets(new StandardElements(), new RulesOnly($nowhere)),
            "<page type=\"template\">\n{$content}</page>",
        );
    }

    public function testRuleAboutNoElementIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(OncePerPage::class . ' is about <endkey>, which is no element');

        // When the parser is built (at boot), not when a page is first parsed
        new PageXmlParser(
            (new MessagesXmlParser())->defaults(),
            new ElementSets(
                (new StandardElements())->without(StandardElement::EndKey),
                new RulesOnly(new OncePerPage('endkey')),
            ),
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
