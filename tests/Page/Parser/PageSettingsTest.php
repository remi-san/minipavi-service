<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Keyboard;
use MiniPaviService\Minitel\LocalEcho;
use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Display\Display;
use MiniPaviService\Page\Display\EndKey;
use MiniPaviService\Page\MinitelPage;
use MiniPaviService\Page\Parser\Element\BackgroundBuilder;
use MiniPaviService\Page\Parser\Element\EndKeyBuilder;
use MiniPaviService\Page\Parser\Element\ImageBuilder;
use MiniPaviService\Page\Parser\Element\KeyBuilder;
use MiniPaviService\Page\Parser\Element\LineBuilder;
use MiniPaviService\Page\Parser\Element\TextBuilder;
use MiniPaviService\Page\Parser\ElementFactory;
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\PageMessages;
use MiniPaviService\Page\Parser\PageSettings;
use MiniPaviService\Page\Parser\PageType;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Page\Parser\Tag\ElementTagParser;
use MiniPaviService\Page\Parser\Tag\MessageTagParser;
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
use MiniPaviService\Tests\Support\Page\TestMessage;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The settings of a page: what its display sets up first, and its messages
 */
#[CoversClass(Keyboard::class)]
#[CoversClass(LocalEcho::class)]
#[CoversClass(Scroll::class)]
#[CoversClass(AttributeValues::class)]
#[CoversClass(Display::class)]
#[CoversClass(EndKey::class)]
#[CoversClass(MinitelPage::class)]
#[CoversClass(ElementFactory::class)]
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
#[CoversClass(MessageTagParser::class)]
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
final class PageSettingsTest extends TestCase
{
    private ParsedPages $pages;

    protected function setUp(): void
    {
        $this->pages = new ParsedPages();
    }

    public function testDisplayClearsTheScreenFirst(): void
    {
        $before = "\x1F\x45\x41previous screen";
        $vdt = $this->pages->parse('<page type="static"><text row="1">x</text></page>')->display(new Terminal());

        self::assertSame(
            [' 1|x' . str_repeat(' ', times: 39) . '|'],
            ScreenRows::drawn((new Vdt($before))->append($vdt)),
        );
    }

    /**
     * The settings given, then page mode (Scroll::Off), before the clear screen: the page is
     * drawn in page mode, whatever its scroll
     */
    public function testDisplaySetsUpTheMinitelFirst(): void
    {
        $page = $this->pages->parse(
            '<page type="static" keyboard="lowercase" echo="off" scroll="off"><text row="1">x</text></page>',
        );

        self::assertStringStartsWith(
            Keyboard::Lowercase->sequence() . LocalEcho::Off->sequence() . Scroll::Off->sequence()
                . Vdt::clearScreen()->toString(),
            $page->display(new Terminal())->toString(),
        );
        $template = $this->pages->parse(
            '<page type="template" keyboard="uppercase" echo="on" scroll="on"><text row="1">{{x}}</text></page>',
        );
        self::assertStringStartsWith(
            Keyboard::Uppercase->sequence() . LocalEcho::On->sequence() . Scroll::Off->sequence()
                . Vdt::clearScreen()->toString(),
            $template->display(new Terminal(), ['x' => 'y'])->toString(),
        );
    }

    /**
     * In roll mode, writing the last cell of the last row scrolls the whole screen up one row
     * (MiniPavi's emulator, decoder.js, moveCursor()): a page with scroll="on" is drawn in
     * page mode, as the screen is modelled, and switches roll mode on once drawn, last
     */
    public function testAScrollingPageIsDrawnInPageModeThenScrolls(): void
    {
        $static = $this->pages->parse('<page type="static" scroll="on"><line row="24"/></page>');
        $template = $this->pages->parse(
            '<page type="template" scroll="on"><text row="24" col="37">{{x}}</text></page>',
        );

        foreach ([
            $static->display(new Terminal())->toString(),
            $template->display(new Terminal(), ['x' => 'ABCD'])->toString(),
        ] as $display) {
            self::assertStringStartsWith(Scroll::Off->sequence() . Vdt::clearScreen()->toString(), $display);
            self::assertStringEndsWith(Scroll::On->sequence(), $display);
            self::assertSame(1, substr_count($display, Scroll::On->sequence()));
        }
    }

    /**
     * Keyboard and echo are left as they are when not given; the scroll is page mode, in
     * which the page is drawn, even after a page that turned roll mode on
     */
    public function testWithoutSetupAPageIsDrawnAndLeftInPageMode(): void
    {
        $display = $this->pages->parse('<page type="static"><line row="24"/></page>')->display(new Terminal());

        self::assertStringStartsWith(Scroll::Off->sequence() . Vdt::clearScreen()->toString(), $display->toString());
        self::assertStringNotContainsString(Scroll::On->sequence(), $display->toString());
    }

    /**
     * An attribute in a namespace (e.g. the page's schema, xsi:noNamespaceSchemaLocation) isn't
     * one of the format's: neither refused, as an unknown one is, nor read
     */
    public function testAttributesInANamespaceAreLeftAlone(): void
    {
        $with = $this->pages->parse(<<<'XML'
            <page type="template" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                  xmlns:my="urn:my-editor" xsi:noNamespaceSchemaLocation="page.xsd" my:type="static">
              <text row="2" my:color="red">{{x}}</text>
              <foreach items="items" as="item" row="4" my:step="2"><line my:char="top"/></foreach>
              <input my:row="1"/>
            </page>
            XML);
        $without = $this->pages->parse(<<<'XML'
            <page type="template">
              <text row="2">{{x}}</text>
              <foreach items="items" as="item" row="4"><line/></foreach>
              <input/>
            </page>
            XML);
        $data = ['x' => 'y', 'items' => [1, 2]];

        self::assertSame(
            $without->display(new Terminal(), $data)->toString(),
            $with->display(new Terminal(), $data)->toString(),
        );
        self::assertEquals($without->inputCommand(), $with->inputCommand());
    }

    /**
     * The clear screen turns the cursor off: a page sends CURSOR_OFF once, not again after it
     */
    public function testDisplayTurnsTheCursorOffOnce(): void
    {
        $static = $this->pages->parse('<page type="static"><text row="1">x</text><key row="3">Envoi</key></page>');
        $template = $this->pages->parse('<page type="template"><text row="1">{{x}}</text></page>');

        self::assertSame(1, substr_count($static->display(new Terminal())->toString(), Videotex::CURSOR_OFF));
        self::assertSame(1, substr_count($template->display(new Terminal(), [
            'x' => 'y',
        ])->toString(), Videotex::CURSOR_OFF));
    }

    public function testPageRedefinesMessagesOfTheService(): void
    {
        $service = (new MessagesXmlParser())
            ->defaults()
            ->with(['welcome' => 'Bonjour {{name}}']);
        $page = (new PageXmlParser($service))->parse(<<<'XML'
            <page type="static">
              <message name="welcome">Salut {{name}}</message>
              <message name="endkey">Fin</message>
              <endkey/>
            </page>
            XML, ParsedPages::FOLDER);

        self::assertSame('Salut Léa', $page->message(TestMessage::Welcome, ['name' => 'Léa']));
        self::assertSame('Dernière page', $page->message(FrameworkMessage::LastPage));
        // Its elements too
        self::assertStringContainsString(' Fin ', $page->display(new Terminal())->toString());
        self::assertStringNotContainsString('Connexion/fin', $page->display(new Terminal())->toString());
    }

    public function testMessagesAfterTheElementsAreRedefinedToo(): void
    {
        $page = (new PageXmlParser((new MessagesXmlParser())
            ->defaults()
            ->with(['welcome' => 'Bonjour'])))->parse(<<<'XML'
            <page type="static">
              <text row="1">x</text>
              <message name="welcome">Salut</message>
            </page>
            XML, ParsedPages::FOLDER);

        self::assertSame('Salut', $page->message(TestMessage::Welcome));
    }

    public function testPageWithoutMessagesHasTheServices(): void
    {
        $page = (new PageXmlParser((new MessagesXmlParser())
            ->defaults()
            ->with(['welcome' => 'Bonjour'])))->parse('<page type="template"/>', ParsedPages::FOLDER);

        self::assertSame('Bonjour', $page->message(TestMessage::Welcome));
    }
}
