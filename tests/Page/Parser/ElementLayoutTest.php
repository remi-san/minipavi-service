<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Building\AttributeValues;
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
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\PageMessages;
use MiniPaviService\Page\Parser\PageSettings;
use MiniPaviService\Page\Parser\PageType;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Page\Parser\Tag\ElementTagParser;
use MiniPaviService\Page\Parser\Tag\IfTagParser;
use MiniPaviService\Page\Parser\Tag\IfTest;
use MiniPaviService\Page\Parser\Tag\InputTagParser;
use MiniPaviService\Page\Parser\Tag\MessageTagParser;
use MiniPaviService\Page\Parser\Tag\NodesParser;
use MiniPaviService\Page\Parser\Tag\ParsedNodes;
use MiniPaviService\Page\Parser\Tag\TagPosition;
use MiniPaviService\Page\Parser\Tag\XmlTag;
use MiniPaviService\Page\Setup;
use MiniPaviService\Page\StaticContent;
use MiniPaviService\Page\Template\ElementNode;
use MiniPaviService\Page\Template\IfNode;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where and how a page draws its elements: their position, colour, alignment, and the keys
 */
#[CoversClass(AttributeValues::class)]
#[CoversClass(Display::class)]
#[CoversClass(EndKey::class)]
#[CoversClass(Line::class)]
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
#[CoversClass(IfTagParser::class)]
#[CoversClass(IfTest::class)]
#[CoversClass(InputTagParser::class)]
#[CoversClass(MessageTagParser::class)]
#[CoversClass(NodesParser::class)]
#[CoversClass(ParsedNodes::class)]
#[CoversClass(TagPosition::class)]
#[CoversClass(XmlTag::class)]
#[CoversClass(Setup::class)]
#[CoversClass(StaticContent::class)]
#[CoversClass(TemplateContent::class)]
#[CoversClass(ElementNode::class)]
#[CoversClass(IfNode::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
final class ElementLayoutTest extends TestCase
{
    private ParsedPages $pages;

    protected function setUp(): void
    {
        $this->pages = new ParsedPages();
    }

    public function testStaticPageDrawsItsElements(): void
    {
        $page = $this->pages->parse(<<<'XML'
            <page type="static">
              <text row="2" align="center" size="double-width">Hello</text>
              <text row="4" col="3" color="red">Left</text>
              <line row="5" col="3" length="6" char="bottom"/>
              <key row="7" col="10">Envoi</key>
              <image row="9" col="5">images/logo.vdt</image>
            </page>
            XML);

        self::assertSame(
            [
                ' 2|               HHeelllloo               |',
                ' 4|  Left                                  |',
                ' 5|  ▔▔▔▔▔▔                                |',
                ' 7|           Envoi                        |',
                ' 9|    ##                                  |',
                '10|    ok                                  |',
            ],
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    /**
     * @return iterable<string, array{string, bool, bool}> the size, then whether its
     *                                                       characters are wide, and tall
     */
    public static function sizes(): iterable
    {
        yield 'normal' => ['normal', false, false];
        yield 'double height' => ['double-height', false, true];
        yield 'double width' => ['double-width', true, false];
        yield 'double size' => ['double', true, true];
    }

    #[DataProvider('sizes')]
    public function testTextIsDrawnInItsSize(string $size, bool $wide, bool $tall): void
    {
        $page = $this->pages->parse("<page type=\"static\"><text row=\"5\" size=\"{$size}\">A</text></page>");

        $cell = Screen::of($page->display(new Terminal()))->cell(5, 1) ?? self::fail('Nothing in row 5, column 1');

        self::assertSame('A', $cell->text());
        self::assertSame($wide, $cell->attributes->isDoubleWidth());
        self::assertSame($tall, $cell->attributes->isDoubleHeight());
    }

    public function testValuesMayHaveSpacesAroundThem(): void
    {
        // As the schema reads them (it collapses the spaces of numbers, files, tests and keys)
        $page = $this->pages->parse(<<<'XML'
            <page type="static">
              <text row=" 4 " col=" 3 ">Left</text>
              <image row="9" col="5">
                images/logo.vdt
              </image>
              <input row=" 20 " col=" 5 " length=" 10 " lines=" 1 " validwith="  envoi   suite  "/>
            </page>
            XML);
        $template = $this->pages->parse(<<<'XML'
            <page type="template">
              <if test=" shown "><text row="1">shown</text></if>
              <if test=" !hidden "><text row="2">not hidden</text></if>
            </page>
            XML);

        self::assertSame(
            [
                ' 4|  Left                                  |',
                ' 9|    ##                                  |',
                '10|    ok                                  |',
            ],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        self::assertEquals(
            new InputCommand(
                new InputField(new Span(new Position(20, 5), 10), validWith: [FunctionKey::Send, FunctionKey::Next]),
            ),
            $page->inputCommand(),
        );
        self::assertSame(
            [' 1|shown                                   |', ' 2|not hidden                              |'],
            ScreenRows::drawn($template->display(new Terminal(), ['shown' => true, 'hidden' => false])),
        );
    }

    public function testCenteredTextOfEvenWidthHasOneMoreColumnOnTheRight(): void
    {
        // 4 columns: 18 on the left, 18 on the right
        $page = $this->pages->parse('<page type="static"><text row="1" align="center">Jeux</text></page>');

        self::assertSame(
            [' 1|' . str_repeat(' ', times: 18) . 'Jeux' . str_repeat(' ', times: 18) . '|'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    public function testEndKeyDependsOnTheTerminal(): void
    {
        $page = $this->pages->parse('<page type="static"><endkey/></page>');

        self::assertSame(
            ['24|             Connexion/fin              |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );

        // ESP32 / Minimit adapters: a websocket with a known Minitel, "[Maj] +" on row 23
        $adapter = new Terminal('192.0.2.1', 'websocket', 'Cv5');
        self::assertSame(['23|        [Maj] +  Connexion/fin          |'], ScreenRows::drawn($page->display($adapter)));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function elementsWithoutPosition(): iterable
    {
        yield 'text' => ['<text>Top</text>', [' 1|Top' . str_repeat(' ', times: 37) . '|']];
        yield 'line' => ['<line length="3"/>', [' 1|───' . str_repeat(' ', times: 37) . '|']];
        // An underlined space, " Envoi " in reverse video, and a space
        yield 'key' => ['<key>Envoi</key>', [' 1|  Envoi' . str_repeat(' ', times: 33) . '|']];
        yield 'image' => [
            '<image>images/logo.vdt</image>',
            [' 1|##' . str_repeat(' ', times: 38) . '|', ' 2|ok' . str_repeat(' ', times: 38) . '|'],
        ];
    }

    /**
     * @param list<string> $rows
     */
    #[DataProvider('elementsWithoutPosition')]
    public function testElementWithoutRowOrColStartsAtTheTopLeft(string $element, array $rows): void
    {
        $page = $this->pages->parse("<page type=\"static\">{$element}</page>");

        self::assertSame($rows, ScreenRows::drawn($page->display(new Terminal())));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function lineCharacters(): iterable
    {
        yield 'in ASCII' => ['*', '*', '***'];
        yield 'accented, in G2' => ['é', "\x19\x42\x65", 'ééé'];
        yield 'in G2' => ['£', "\x19\x23", '£££'];
        yield 'an arrow, in G2' => ['→', "\x19\x2E", '→→→'];
        // Shown as the closest ASCII, as in a <text>
        yield 'not on the Minitel' => ['ü', 'u', 'uuu'];
        yield 'unknown' => ['中', '?', '???'];
    }

    /**
     * A character, encoded as any text, then REP for the other two: the Minitel repeats the
     * character it showed, a G2 one too (MiniPavi's emulator, decoder.js: the G2 sequence
     * prints one character, which REP prints again)
     */
    #[DataProvider('lineCharacters')]
    public function testALineIsMadeOfAnyCharacterShownInOneCell(string $char, string $code, string $line): void
    {
        $page = $this->pages->parse("<page type=\"static\"><line row=\"2\" length=\"3\" char=\"{$char}\"/></page>");
        $vdt = $page->display(new Terminal());

        self::assertStringContainsString($code . "\x12\x42", $vdt->toString());
        self::assertSame([' 2|' . $line . str_repeat(' ', times: 37) . '|'], ScreenRows::drawn($vdt));
    }

    public function testElementsWithoutColorHaveTheirOwn(): void
    {
        $page = $this->pages->parse(<<<'XML'
            <page type="static">
              <text row="1">Text</text>
              <line row="2" length="3"/>
              <key row="3">Envoi</key>
              <endkey/>
            </page>
            XML);
        $screen = Screen::of($page->display(new Terminal()));

        self::assertSame(Color::White, self::cell($screen, row: 1, col: 1)->attributes->foreground());
        self::assertSame(Color::White, self::cell($screen, row: 2, col: 1)->attributes->foreground());
        self::assertSame(Color::Green, self::cell($screen, row: 3, col: 3)->attributes->foreground());
        self::assertSame(Color::Green, self::cell($screen, row: 24, col: 16)->attributes->foreground());
    }

    public function testElementsAreInTheColorGiven(): void
    {
        $page = $this->pages->parse(<<<'XML'
            <page type="static">
              <text row="1" color="red">Text</text>
              <line row="2" length="3" color="red"/>
              <key row="3" color="red">Envoi</key>
              <endkey color="red"/>
            </page>
            XML);
        $screen = Screen::of($page->display(new Terminal()));

        self::assertSame(Color::Red, self::cell($screen, row: 1, col: 1)->attributes->foreground());
        self::assertSame(Color::Red, self::cell($screen, row: 2, col: 1)->attributes->foreground());
        self::assertSame(Color::Red, self::cell($screen, row: 3, col: 3)->attributes->foreground());
        self::assertSame(Color::Red, self::cell($screen, row: 24, col: 16)->attributes->foreground());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function leftAlignedTexts(): iterable
    {
        yield 'by default' => [''];
        yield 'align="left"' => ['align="left"'];
        yield 'fill="no"' => ['fill="no"'];
    }

    #[DataProvider('leftAlignedTexts')]
    public function testTextIsAtItsColumnAndDoesntFillTheRow(string $attributes): void
    {
        $page = $this->pages->parse(
            "<page type=\"static\"><text row=\"2\" col=\"5\" bg=\"blue\" {$attributes}>ab</text></page>",
        );
        $screen = Screen::of($page->display(new Terminal()));

        self::assertSame(
            [' 2|    ab' . str_repeat(' ', times: 34) . '|'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        self::assertNull($screen->cell(row: 2, col: 40));
    }

    public function testFilledTextPaintsTheRestOfTheRow(): void
    {
        $page = $this->pages->parse('<page type="static"><text row="2" col="5" bg="blue" fill="yes">ab</text></page>');
        $screen = Screen::of($page->display(new Terminal()));

        self::assertSame(
            [' 2|    ab' . str_repeat(' ', times: 34) . '|'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        // From the space before it, which starts its background colour
        self::assertSame(Color::Blue, self::cell($screen, row: 2, col: 4)->attributes->background());
        self::assertSame(Color::Blue, self::cell($screen, row: 2, col: 5)->attributes->background());
        self::assertSame(Color::Blue, self::cell($screen, row: 2, col: 40)->attributes->background());
        self::assertNull($screen->cell(row: 2, col: 3));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function centeredTexts(): iterable
    {
        // A column per character, not per byte: 3 columns, 18 on the left, 19 on the right
        yield 'accented' => [
            '<text row="1" align="center">Été</text>',
            ' 1|' . str_repeat(' ', times: 18) . 'Été' . str_repeat(' ', times: 19) . '|',
        ];
        // Two columns per character: 8 columns, 16 on each side
        yield 'double width' => [
            '<text row="1" align="center" size="double-width">Jeux</text>',
            ' 1|' . str_repeat(' ', times: 16) . 'JJeeuuxx' . str_repeat(' ', times: 16) . '|',
        ];
        yield 'as wide as the screen' => [
            '<text row="1" align="center" size="double-width">ABCDEFGHIJKLMNOPQRST</text>',
            ' 1|AABBCCDDEEFFGGHHIIJJKKLLMMNNOOPPQQRRSSTT|',
        ];
        // From the first column, the rest going on the next row
        yield 'wider than the screen' => [
            '<text row="1" align="center" size="double-width">ABCDEFGHIJKLMNOPQRSTUV</text>',
            ' 1|AABBCCDDEEFFGGHHIIJJKKLLMMNNOOPPQQRRSSTT|',
        ];
        // The spaces before it paint the row from its first column
        yield 'filled' => [
            '<text row="1" align="center" bg="blue" fill="yes">Jeux</text>',
            ' 1|' . str_repeat(' ', times: 18) . 'Jeux' . str_repeat(' ', times: 18) . '|',
        ];
        // No room for a space before it: the space, which starts its background colour, is
        // in the first column, and the text after it, the rest going on the next row
        yield 'filled, as wide as the screen' => [
            '<text row="1" align="center" size="double-width" bg="blue" fill="yes">ABCDEFGHIJKLMNOPQRST</text>',
            ' 1|  AABBCCDDEEFFGGHHIIJJKKLLMMNNOOPPQQRRSS|',
        ];
        yield 'filled, wider than the screen' => [
            '<text row="1" align="center" size="double-width" bg="blue" fill="yes">ABCDEFGHIJKLMNOPQRSTUV</text>',
            ' 1|  AABBCCDDEEFFGGHHIIJJKKLLMMNNOOPPQQRRSS|',
        ];
        yield 'filled, double width' => [
            '<text row="1" align="center" size="double-width" bg="blue" fill="yes">Jeux</text>',
            ' 1|' . str_repeat(' ', times: 16) . 'JJeeuuxx' . str_repeat(' ', times: 16) . '|',
        ];
    }

    #[DataProvider('centeredTexts')]
    public function testCenteredTextHasAsManyColumnsOnEachSide(string $text, string $row): void
    {
        $page = $this->pages->parse("<page type=\"static\">{$text}</page>");

        self::assertSame($row, ScreenRows::drawn($page->display(new Terminal()))[0]);
    }

    public function testFilledCenteredTextPaintsTheWholeRow(): void
    {
        $page = $this->pages->parse(
            '<page type="static"><text row="1" align="center" bg="blue" fill="yes">Jeux</text></page>',
        );
        $screen = Screen::of($page->display(new Terminal()));

        self::assertSame(Color::Blue, self::cell($screen, row: 1, col: 1)->attributes->background());
        self::assertSame(Color::Blue, self::cell($screen, row: 1, col: 40)->attributes->background());
    }

    public function testEndKeyIsCenteredByCharacters(): void
    {
        $page = $this->pages->parse(<<<'XML'
            <page type="static">
              <message name="endkey">Élève</message>
              <message name="endkey.shift">[Maj] é</message>
              <endkey/>
            </page>
            XML);

        // The badge " Élève " and a cell on each side: 9 columns, from column 16
        self::assertSame(
            ['24|' . str_repeat(' ', times: 17) . 'Élève' . str_repeat(' ', times: 18) . '|'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        // "[Maj] é" before it: 16 columns, from column 13
        self::assertSame(
            ['23|' . str_repeat(' ', times: 12) . '[Maj] é  Élève' . str_repeat(' ', times: 14) . '|'],
            ScreenRows::drawn($page->display(new Terminal('192.0.2.1', 'websocket', 'Cv5'))),
        );
    }

    public function testEndKeyIsOnTheRowGiven(): void
    {
        $page = $this->pages->parse('<page type="static"><endkey row="20"/></page>');

        self::assertSame(
            ['20|             Connexion/fin              |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        self::assertSame(
            ['20|        [Maj] +  Connexion/fin          |'],
            ScreenRows::drawn($page->display(new Terminal('192.0.2.1', 'websocket', 'Cv5'))),
        );
    }

    public function testKeyEndsItsReverseVideoAndUnderline(): void
    {
        $screen = Screen::of(
            $this->pages->parse('<page type="static"><key row="1">A</key></page>')->display(new Terminal()),
        );

        // " A " in reverse video, underlined, then a space in neither
        self::assertTrue(self::cell($screen, row: 1, col: 4)->attributes->isInverse());
        self::assertTrue(self::cell($screen, row: 1, col: 4)->attributes->isUnderlined());
        self::assertFalse(self::cell($screen, row: 1, col: 5)->attributes->isInverse());
        self::assertFalse(self::cell($screen, row: 1, col: 5)->attributes->isUnderlined());
    }

    private static function cell(Screen $screen, int $row, int $col): Cell
    {
        return $screen->cell($row, $col) ?? self::fail("Nothing drawn at row {$row}, column {$col}");
    }
}
