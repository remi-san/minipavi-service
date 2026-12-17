<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Keyboard;
use MiniPaviService\Minitel\LocalEcho;
use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\PageXmlException;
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
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\PageMessages;
use MiniPaviService\Page\Parser\PageSettings;
use MiniPaviService\Page\Parser\PageType;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Page\Parser\Tag\ElementTagParser;
use MiniPaviService\Page\Parser\Tag\ForeachTagParser;
use MiniPaviService\Page\Parser\Tag\FormTagParser;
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
use MiniPaviService\Page\Template\ForeachLoop;
use MiniPaviService\Page\Template\ForeachNode;
use MiniPaviService\Page\Template\IfNode;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * schema/page.xsd agrees with PageXmlParser: pages the parser reads are valid, pages it
 * refuses are not (but for the rules the schema can't express), and the values listed
 * by the schema are those of the parser.
 */
#[CoversClass(FormField::class)]
#[CoversClass(AttributeValues::class)]
#[CoversClass(Background::class)]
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
#[CoversClass(ForeachLoop::class)]
#[CoversClass(ForeachTagParser::class)]
#[CoversClass(FormTagParser::class)]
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
#[CoversClass(ForeachNode::class)]
#[CoversClass(IfNode::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
final class PageXsdTest extends TestCase
{
    private const SCHEMA = __DIR__ . '/../../../schema/page.xsd';

    // Invalid pages of InvalidPagesTest that XML Schema 1.0 can't tell from valid ones
    // (listed in the comment of page.xsd): only the parser refuses them
    private const PARSER_ONLY = [
        'line too long',
        'key too wide',
        'end key too wide',
        'placeholder in a static page',
        'foreach in a static page',
        'if in a static page',
        'foreach as loop',
        'two inputs',
        'form and input',
        'two forms',
        'form: fields sharing a cell',
        'form: a field with a placeholder',
        'form: a field past the last column',
        'input past the last row',
        'masked input of several lines',
        'input: a key moving between the lines of a message',
        'image on line 0',
        'image that scrolls',
        'image past 7 bits',
        'background past 7 bits',
        'line of a character shown as two',
        'line of a character shown as three',
        'two endkeys',
        'endkey after one in an if',
        'endkey after one among others in an if',
        'endkey in an if after one',
        'endkeys in an if and its opposite',
        'message of no service',
        'message with a malformed placeholder',
        'malformed placeholder in a text, the first one named',
        'malformed placeholder in a text of a static page',
        'malformed placeholder after a valid one',
        'malformed placeholder in a field of a form',
        'malformed placeholder in a loop',
        'text past the last column',
        'text past the last column of the last row',
        'text centered, wider than the row',
        'text with a background, as wide as the row',
        'text centered and filled, as wide as the row',
        'text in double width past the last column',
        'text in a template, without placeholders, past the last column',
        'text in double height on row 1',
        'text in double size on row 1',
        'text in double width on row 0',
    ];

    private const SHOULD_BE_REFUSED = 'the schema should refuse it';

    private const REFUSED_BY_THE_SCHEMA_TOO = 'the schema refuses it: remove it from PARSER_ONLY';

    /**
     * @return iterable<string, array{string}>
     */
    public static function validPages(): iterable
    {
        yield 'empty static page' => ['<page type="static"/>'];
        yield 'every element and attribute' => [<<<'XML'
            <page type="static">
              <!-- a comment -->
              <background>images/logo.vdt</background>
              <image row="2" col="3">images/logo.vdt</image>
              <text row="2" col="1" align="center" color="yellow" bg="blue" size="double-height" fill="yes">Title</text>
              <text size="double-width" fill="no" align="left">x</text>
              <text row="3" size="double">x</text>
              <text size="normal">x</text>
              <line row="5" col="2" length="10" char="top" color="cyan"/>
              <line char="middle"/>
              <line char="bottom"/>
              <line char="*"/>
              <line char="é"/>
              <line char="→"/>
              <key row="24" col="30" color="white" bg="blue">Envoi</key>
              <endkey row="23" color="red"/>
              <input row="20" col="5" length="10" lines="1" validwith="envoi suite retour sommaire repetition guide"/>
            </page>
            XML];
        yield 'template' => [<<<'XML'
            <page type="template">
              <text row="1">{{title}} ({{ games }})</text>
              <if test="subtitle"><text row="2">{{subtitle}}</text><endkey/></if>
              <foreach items="items" as="game" row="3" step="2">
                <text col="3" color="{{game.color}}">{{loop.index}}/{{loop.count}} {{game.name}}</text>
                <image row="{{game.row}}" col="{{game.col}}">{{game.image}}</image>
                <if test="!loop.last"><line row="1" col="3" length="4"/></if>
                <foreach items="game.cells" as="cell" step="1"><text>{{cell}}</text></foreach>
              </foreach>
              <input/>
            </page>
            XML];
        // Spaces collapsed by the schema, trimmed by the parser
        yield 'values with spaces around them' => [<<<'XML'
            <page type="static">
              <text row=" 4 " col=" 3 ">Left</text>
              <image row="9" col="5">
                images/logo.vdt
              </image>
              <input row=" 20 " col=" 5 " length=" 10 " lines=" 1 " validwith="  envoi   suite  "/>
            </page>
            XML];
        yield 'form' => [<<<'XML'
            <page type="static">
              <text row="6">Nom :</text>
              <form validwith="envoi sommaire repetition guide">
                <input name="name" row="6" col="8" length="15"/>
                <input name="city" row="24"/>
                <input name="code"/>
              </form>
            </page>
            XML];
        yield 'masked input' => ['<page type="static"><input lines="1" mask="*"/></page>'];
        yield 'masked by spaces' => ['<page type="static"><input lines="1" mask=" "/></page>'];
        yield 'form with a masked field' => [
            '<page type="static"><form><input name="login"/><input name="password" row="2" mask="~"/></form></page>',
        ];
        yield 'test with spaces around it' => [
            '<page type="template"><if test=" !hidden "><text row="2">x</text></if></page>',
        ];
        yield 'messages' => [
            '<page type="static"><message name="page.last">Fin de l\'article</message><message name="endkey">Fin</message></page>',
        ];
        yield 'Minitel setup' => ['<page type="static" keyboard="lowercase" echo="off" scroll="on"/>'];
        yield 'schema location' => [<<<'XML'
            <page type="static" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                  xsi:noNamespaceSchemaLocation="../../vendor/remi-san/minipavi-service/schema/page.xsd"/>
            XML];
    }

    #[DataProvider('validPages')]
    public function testPageReadByTheParserIsValid(string $xml): void
    {
        (new PageXmlParser((new MessagesXmlParser())->defaults()))->parse($xml, ParsedPages::FOLDER);

        self::assertSame([], self::errors($xml));
    }

    public function testFixturePagesAreValid(): void
    {
        $files = glob(ParsedPages::FOLDER . '/*.xml');
        $files = $files === false ? [] : $files;
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            self::assertSame([], self::errors((string) file_get_contents($file)), $file);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesInThePageFolder(): iterable
    {
        yield 'in a subfolder' => ['images/logo.vdt'];
        yield 'with Windows separators' => ['images\logo.vdt'];
        yield 'one letter' => ['a'];
        yield 'colon after the first letter' => ['ab:c.vdt'];
        yield 'colon in a subfolder' => ['images/C:logo.vdt'];
        yield 'from the current folder' => ['./logo.vdt'];
        yield 'hidden' => ['.logo.vdt'];
        yield 'starting with two dots' => ['..logo.vdt'];
    }

    /**
     * A file the parser takes from the page's folder: the schema takes it too
     */
    #[DataProvider('filesInThePageFolder')]
    public function testFileInThePageFolderIsValid(string $file): void
    {
        self::assertSame('dir/' . $file, (new PageFiles('dir'))->path($file));
        self::assertSame([], self::errors("<page type=\"static\"><image>{$file}</image></page>"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesRefusedBySchema(): iterable
    {
        foreach (InvalidPagesTest::invalidPages() as $name => [$xml]) {
            if ($name === 'invalid XML' || \in_array($name, self::PARSER_ONLY, strict: true)) {
                continue;
            }

            yield $name => [$xml];
        }
        yield 'col 0' => ['<page type="static"><text col="0">x</text></page>'];
        yield 'signed number' => ['<page type="static"><text row="+1">x</text></page>'];
        yield 'endkey in an if in a loop' => [
            '<page type="template"><foreach items="a" as="b"><if test="c"><endkey/></if></foreach></page>',
        ];
        yield 'foreach without items' => ['<page type="template"><foreach as="b"/></page>'];
        yield 'empty validwith' => ['<page type="static"><input validwith=""/></page>'];
        yield 'empty form validwith' => ['<page type="static"><form validwith=""><input name="a"/></form></page>'];
        yield 'a field with a blank name' => ['<page type="static"><form><input name=" "/></form></page>'];
        yield 'form of 31 fields' => [
            '<page type="static"><form>'
                . implode('', array_map(
                    static fn(int $row) => "<input name=\"f{$row}\" row=\"1\"/>",
                    range(start: 1, end: 31),
                ))
                . '</form></page>',
        ];
    }

    #[DataProvider('pagesRefusedBySchema')]
    public function testPageRefusedBySchemaIsInvalid(string $xml): void
    {
        self::assertNotSame([], self::errors($xml), self::SHOULD_BE_REFUSED);
    }

    // One test over the list (not a data provider), so that it still passes once the schema
    // refuses every page and PARSER_ONLY is empty
    public function testPagesOnlyTheParserRefusesAreValid(): void
    {
        $refused = [];
        foreach (InvalidPagesTest::invalidPages() as $name => [$xml]) {
            if (!\in_array($name, self::PARSER_ONLY, strict: true) || self::errors($xml) === []) {
                continue;
            }

            $refused[] = $name;
        }

        self::assertSame([], $refused, self::REFUSED_BY_THE_SCHEMA_TOO);
    }

    public function testParserOnlyPagesAreInvalidPagesOfTheParser(): void
    {
        $names = array_keys(iterator_to_array(InvalidPagesTest::invalidPages()));

        self::assertSame([], array_values(array_diff(self::PARSER_ONLY, $names)));
        // Not well-formed: the schema can't be checked against it
        self::assertNotContains('invalid XML', self::PARSER_ONLY);
    }

    public function testValuesAreThoseOfTheParser(): void
    {
        self::assertSame(array_column(Color::cases(), 'value'), self::enumeration('color'));
        self::assertSame(array_keys(TextBuilder::SIZES), self::enumeration('size'));
        self::assertSame(array_column(Keyboard::cases(), 'value'), self::enumeration('keyboard'));
        self::assertSame(array_column(LocalEcho::cases(), 'value'), self::enumeration('onOff'));
        self::assertSame(array_column(Scroll::cases(), 'value'), self::enumeration('onOff'));
        $keys = array_map(static fn(FunctionKey $key) => $key->xmlName(), FunctionKey::cases());
        sort($keys);
        $schemaKeys = self::enumeration('functionKey');
        sort($schemaKeys);
        self::assertSame($keys, $schemaKeys);
    }

    public function testFormKeysAreThoseTheParserTakes(): void
    {
        $schemaKeys = self::enumeration('formKey');
        sort($schemaKeys);

        self::assertSame(
            self::keysTaken('<page type="static"><form validwith="%s"><input name="a"/></form></page>'),
            $schemaKeys,
        );
    }

    public function testInputKeysAreThoseTheParserTakesForATextField(): void
    {
        $schemaKeys = self::enumeration('inputKey');
        sort($schemaKeys);

        // A message takes fewer (Suite and Retour move between its lines): the parser only
        // checks those
        self::assertSame(self::keysTaken('<page type="static"><input validwith="%s"/></page>'), $schemaKeys);
    }

    public function testElementsAreThoseOfTheParser(): void
    {
        $names = self::schemaValues(
            '//xs:group[@name="displayElement"]//xs:element/@name | //xs:element[@name="page"]//xs:element/@name',
        );
        $expected = [
            ...ElementFactory::of(
                new PageFiles(__DIR__),
                (new MessagesXmlParser())->defaults(),
                new StandardElements(),
            )->tags(),
            'input',
            'form',
            'foreach',
            'if',
            'message',
        ];
        sort($expected);
        $names = array_values(array_unique($names));
        sort($names);
        self::assertSame($expected, $names);
    }

    /**
     * The attributes of each display element, in the schema, are those its builder declares
     * (ElementBuilder::attributes()), in the same order; the parser refuses the others
     */
    public function testAttributesOfTheElementsAreThoseOfTheirBuilders(): void
    {
        $factory = ElementFactory::of(
            new PageFiles(__DIR__),
            (new MessagesXmlParser())->defaults(),
            new StandardElements(),
        );
        $tags = $factory->tags();

        self::assertSame(
            array_combine($tags, array_map(self::schemaAttributes(...), $tags)),
            array_combine($tags, array_map(static fn(string $tag) => $factory->builder($tag)?->attributes(), $tags)),
        );
    }

    /**
     * Names of the attributes the schema gives an element, in order (none for a type without
     * attributes, e.g. a <background>'s file)
     *
     * @return list<string>
     */
    private static function schemaAttributes(string $tag): array
    {
        [$type] = self::schemaValues("//xs:element[@name=\"{$tag}\"]/@type");

        return self::schemaValues("//xs:complexType[@name=\"{$type}\"]//xs:attribute/@name");
    }

    /**
     * Validation errors of a page, none if it is valid
     *
     * @return list<string>
     */
    private static function errors(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $document = new \DOMDocument();
        if ($document->loadXML($xml)) {
            $document->schemaValidate(self::SCHEMA);
        }
        $errors = array_map(static fn(\LibXMLError $error) => trim($error->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $errors;
    }

    /**
     * Values of the nodes of the schema the XPath query finds (xs: its namespace), in order
     *
     * @return list<string>
     */
    private static function schemaValues(string $query): array
    {
        $document = new \DOMDocument();
        self::assertTrue($document->load(self::SCHEMA));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace(prefix: 'xs', namespace: 'http://www.w3.org/2001/XMLSchema');
        $values = [];
        $nodes = $xpath->query($query);
        foreach ($nodes === false ? [] : $nodes as $node) {
            $values[] = (string) $node->nodeValue;
        }

        return $values;
    }

    /**
     * Values of an enumeration of the schema, in order (for a union, those of its
     * enumerated member)
     *
     * @return list<string>
     */
    private static function enumeration(string $type): array
    {
        return self::schemaValues("//xs:simpleType[@name=\"{$type}\"]//xs:enumeration/@value");
    }

    /**
     * The keys the parser takes alone in the validwith of a page, sorted
     *
     * @param string $page the page, %s standing for its validwith
     *
     * @return list<string>
     */
    private static function keysTaken(string $page): array
    {
        $pages = new ParsedPages();
        $taken = [];
        foreach (FunctionKey::cases() as $key) {
            try {
                $pages->parse(\sprintf($page, $key->xmlName()));
            } catch (PageXmlException) {
                continue;
            }
            $taken[] = $key->xmlName();
        }
        sort($taken);

        return $taken;
    }
}
