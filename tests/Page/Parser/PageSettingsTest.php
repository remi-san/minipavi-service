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
            Keyboard::Uppercase->sequence() . LocalEcho::On->sequence() . Scroll::On->sequence()
                . Vdt::clearScreen()->toString(),
            $template->display(new Terminal(), ['x' => 'y'])->toString(),
        );
    }

    public function testWithoutSetupTheMinitelIsLeftAsItIs(): void
    {
        $clear = Vdt::clearScreen()->toString();
        self::assertSame($clear, substr(
            $this->pages->parse('<page type="static"/>')->display(new Terminal())->toString(),
            offset: 0,
            length: \strlen($clear),
        ));
        // Only what is given
        self::assertStringStartsWith(
            Scroll::Off->sequence() . Vdt::clearScreen()->toString(),
            $this->pages->parse('<page type="static" scroll="off"/>')->display(new Terminal())->toString(),
        );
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
