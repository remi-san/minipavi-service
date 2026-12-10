<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Building\AttributeValues;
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
use MiniPaviService\Page\Parser\Tag\ForeachTagParser;
use MiniPaviService\Page\Parser\Tag\IfTagParser;
use MiniPaviService\Page\Parser\Tag\IfTest;
use MiniPaviService\Page\Parser\Tag\InputTagParser;
use MiniPaviService\Page\Parser\Tag\NodesParser;
use MiniPaviService\Page\Parser\Tag\ParsedNodes;
use MiniPaviService\Page\Parser\Tag\TagPosition;
use MiniPaviService\Page\Parser\Tag\XmlTag;
use MiniPaviService\Page\Setup;
use MiniPaviService\Page\Template\ElementNode;
use MiniPaviService\Page\Template\ForeachLoop;
use MiniPaviService\Page\Template\ForeachNode;
use MiniPaviService\Page\Template\IfNode;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\Template\TemplateException;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\FailingProperties;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Tests\Support\Page\PrivateProperties;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The errors of a template, found when the page is parsed or displayed, with their line
 */
#[CoversClass(AttributeValues::class)]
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
#[CoversClass(ForeachLoop::class)]
#[CoversClass(ForeachTagParser::class)]
#[CoversClass(IfTagParser::class)]
#[CoversClass(IfTest::class)]
#[CoversClass(InputTagParser::class)]
#[CoversClass(NodesParser::class)]
#[CoversClass(ParsedNodes::class)]
#[CoversClass(TagPosition::class)]
#[CoversClass(XmlTag::class)]
#[CoversClass(Setup::class)]
#[CoversClass(TemplateContent::class)]
#[CoversClass(ElementNode::class)]
#[CoversClass(ForeachNode::class)]
#[CoversClass(IfNode::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
final class TemplateErrorsTest extends TestCase
{
    private ParsedPages $pages;

    protected function setUp(): void
    {
        $this->pages = new ParsedPages();
    }

    public function testTemplateErrorsGiveTheLine(): void
    {
        $page = $this->pages->parse(
            "<page type=\"template\">\n<text row=\"{{row}}\">x</text></page>",
            name: 'list.xml',
        );

        try {
            $page->display(new Terminal(), ['row' => 30]);
        } catch (TemplateException $e) {
            self::assertSame('list.xml line 2: <text>: Row 30 is off the screen (0 to 24)', $e->getMessage());
            // For the log: where the value was refused
            self::assertInstanceOf(InvalidValueException::class, $e->getPrevious());

            return;
        }
        self::fail('A row off the screen was displayed');
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function templateErrorsFoundWhenDisplayed(): iterable
    {
        yield 'a loop on an unknown variable' => [
            '<foreach items="games" as="game" row="1"><text>{{game}}</text></foreach>',
            [],
            'list.xml line 2: <foreach>: unknown variable {{games}}',
        ];
        yield 'a loop on a value that is not a list' => [
            '<foreach items="games" as="game" row="1"><text>{{game}}</text></foreach>',
            ['games' => 'Harbour Pirates'],
            'list.xml line 2: <foreach>: {{games}} is not a list (string)',
        ];
        yield 'a key whose label from the data goes past the last column' => [
            '<key row="17" col="34">{{back}}</key>',
            ['back' => 'Retour'],
            "list.xml line 2: <key>: Key 'Retour' doesn't fit on its row: from column 34, its label would end in column 41, past column 40",
        ];
        yield 'a text whose data takes it past the last column' => [
            '<text row="3" col="30">Joueur {{name}}</text>',
            ['name' => 'Harbour'],
            "list.xml line 2: <text>: Text 'Joueur Harbour' doesn't fit on its row: it would end in column 43, past column 40",
        ];
        // Inside a <foreach>, the row of a text is known only when its item is drawn: read
        // without error, though it has no placeholder
        yield 'a tall text in a loop, its item on row 1' => [
            '<foreach items="games" as="game" row="1"><text row="0" size="double-height">Jeu</text></foreach>',
            ['games' => ['Harbour']],
            "list.xml line 2: <text>: Text 'Jeu' can't be two rows high on row 1: the Minitel draws it at normal height there",
        ];
        yield 'a condition on an unknown variable' => [
            '<if test="!user.name"><text row="1">Anonymous</text></if>',
            ['user' => []],
            'list.xml line 2: <if>: unknown variable {{user.name}}: no "name" in array',
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('templateErrorsFoundWhenDisplayed')]
    public function testTemplateErrorOfAVariableGivesTheLine(string $xml, array $data, string $error): void
    {
        $page = $this->pages->parse("<page type=\"template\">\n{$xml}</page>", name: 'list.xml');

        try {
            $page->display(new Terminal(), $data);
        } catch (TemplateException $e) {
            self::assertSame($error, $e->getMessage());

            return;
        }
        self::fail('The page was displayed');
    }

    public function testPrivatePropertyIsAnUnknownVariableOfTheTemplate(): void
    {
        $page = $this->pages->parse(
            "<page type=\"template\">\n<text row=\"1\">{{user.city}}</text></page>",
            name: 'user.xml',
        );

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessage('user.xml line 2: <text>: unknown variable {{user.city}}: no "city" in '
        . PrivateProperties::class);

        $page->display(new Terminal(), ['user' => new PrivateProperties()]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function templatesReadingAVariable(): iterable
    {
        yield 'a placeholder' => ['<text row="1">{{user.name}}</text>'];
        yield 'a condition' => ['<if test="user.name"><text row="1">x</text></if>'];
        yield 'a loop' => ['<foreach items="user.name" as="n" row="1"><text row="0">x</text></foreach>'];
    }

    #[DataProvider('templatesReadingAVariable')]
    public function testBugOfAVariableIsntAnErrorOfTheTemplate(string $xml): void
    {
        $page = $this->pages->parse("<page type=\"template\">{$xml}</page>");

        // Not a TemplateException: the variable's own code failed
        $this->expectExceptionObject(new \InvalidArgumentException('a bug reading name'));

        $page->display(new Terminal(), ['user' => new FailingProperties()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function templateErrorsFoundWhenParsing(): iterable
    {
        yield 'missing image' => [
            "<page type=\"template\">\n<image>images/missing.vdt</image></page>",
            'f.xml line 2: <image>: Videotex file not found: ' . ParsedPages::FOLDER . '/images/missing.vdt',
        ];
        yield 'missing background, in an <if>' => [
            "<page type=\"template\">\n<if test=\"x\">\n<background>missing.vdt</background></if></page>",
            'f.xml line 3: <background>: Videotex file not found: ' . ParsedPages::FOLDER . '/missing.vdt',
        ];
        yield 'missing image, in a <foreach>' => [
            "<page type=\"template\">\n<foreach items=\"xs\" as=\"x\">\n<image row=\"0\">images/missing.vdt</image></foreach></page>",
            'f.xml line 3: <image>: Videotex file not found: ' . ParsedPages::FOLDER . '/images/missing.vdt',
        ];
        yield 'number with something after it' => [
            '<page type="static"><text row="4a">x</text></page>',
            'f.xml line 1: <text>: row="4a" is not a number',
        ];
        yield 'number with something before it' => [
            '<page type="static"><text col="a4">x</text></page>',
            'f.xml line 1: <text>: col="a4" is not a number',
        ];
        yield 'two numbers' => [
            '<page type="static"><input length="4 5"/></page>',
            'f.xml line 1: <input>: length="4 5" is not a number',
        ];
        yield 'unknown color' => [
            "<page type=\"template\">\n<text color=\"purple\">x</text></page>",
            'f.xml line 2: <text>: unknown color "purple" (black, red, green, yellow, blue, magenta, cyan, white)',
        ];
    }

    /**
     * Elements without placeholders are checked as in a static page
     */
    #[DataProvider('templateErrorsFoundWhenParsing')]
    public function testTemplateElementWithoutPlaceholderIsCheckedWhenParsing(string $xml, string $error): void
    {
        self::assertSame($error, $this->pages->error($xml)->getMessage());
    }
}
