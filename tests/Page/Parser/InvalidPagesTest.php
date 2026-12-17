<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Minitel\FormField;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\OncePerPage;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Line;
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
use MiniPaviService\Page\Template\ElementNode;
use MiniPaviService\Page\Template\ForeachLoop;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Invalid pages, refused with their location
 */
#[CoversClass(FormField::class)]
#[CoversClass(AttributeValues::class)]
#[CoversClass(OncePerPage::class)]
#[CoversClass(Placement::class)]
#[CoversClass(Line::class)]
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
#[CoversClass(TemplateContent::class)]
#[CoversClass(ElementNode::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
final class InvalidPagesTest extends TestCase
{
    private ParsedPages $pages;

    protected function setUp(): void
    {
        $this->pages = new ParsedPages();
    }

    /**
     * Invalid pages, each with the error it is refused with (also checked against the XML
     * Schema, PageXsdTest)
     *
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPages(): iterable
    {
        yield from self::pageErrors();
        yield from self::messageErrors();
        yield from self::elementErrors();
        yield from self::templateErrors();
        yield from self::inputErrors();
        yield from self::formErrors();
        yield from self::fileErrors();
        yield from self::placeholderErrors();
        yield from self::textFitErrors();
        yield from self::attributeErrors();
    }

    #[DataProvider('invalidPages')]
    public function testInvalidPageThrowsWithItsLocation(string $xml, string $message): void
    {
        self::assertSame($message, $this->pages->error($xml)->getMessage());
    }

    /**
     * The page itself: its XML, its root, and the attributes of <page>
     *
     * @return iterable<string, array{string, string}>
     */
    private static function pageErrors(): iterable
    {
        yield 'invalid XML' => ['<page type="static"><text>', 'f.xml line 1: Premature end of data in tag text line 1'];
        yield 'other root' => ['<pages/>', 'f.xml: root element must be <page>, not <pages>'];
        // With the line of <page>, as its other attributes
        yield 'no type' => [
            "<!-- a page -->\n<page/>",
            'f.xml line 2: <page>: type is missing (static, template)',
        ];
        yield 'unknown type' => [
            '<page type="dynamic"/>',
            'f.xml line 1: <page>: unknown type "dynamic" (static, template)',
        ];
        yield 'unknown keyboard' => [
            "\n<page type=\"static\" keyboard=\"caps\"/>",
            'f.xml line 2: <page>: unknown keyboard "caps" (uppercase, lowercase)',
        ];
        yield 'unknown echo' => [
            '<page type="static" echo="yes"/>',
            'f.xml line 1: <page>: unknown echo "yes" (on, off)',
        ];
        yield 'unknown scroll' => [
            '<page type="static" scroll=""/>',
            'f.xml line 1: <page>: unknown scroll "" (on, off)',
        ];
    }

    /**
     * Its messages (<message>)
     *
     * @return iterable<string, array{string, string}>
     */
    private static function messageErrors(): iterable
    {
        yield 'message of no service' => [
            "<page type=\"static\">\n<message name=\"welcom\">x</message></page>",
            'f.xml line 2: <message>: name="welcom" is not a message of the service',
        ];
        yield 'message without name' => [
            '<page type="static"><message>x</message></page>',
            'f.xml line 1: <message>: name is missing',
        ];
        yield 'message twice' => [
            '<page type="static"><message name="page.last">x</message><message name="page.last">y</message></page>',
            'f.xml line 1: <message>: name="page.last" is already in the page',
        ];
        yield 'message with a malformed placeholder' => [
            "<page type=\"static\">\n<message name=\"page.last\">Oops {{ not-a-name }}</message></page>",
            'f.xml line 2: <message>: {{ not-a-name }} is not a placeholder',
        ];
        // The first error in the file: the second "page.last", before the unknown message
        yield 'first message error in the file' => [
            "<page type=\"static\">\n<message name=\"page.last\">x</message>\n<message name=\"page.last\">y</message>\n<message name=\"zzz\">z</message></page>",
            'f.xml line 3: <message>: name="page.last" is already in the page',
        ];
        yield 'message in a loop' => [
            '<page type="template"><foreach items="a" as="b"><message name="page.last">x</message></foreach></page>',
            'f.xml line 1: <message>: only at the top level of the page',
        ];
        yield 'message in an if' => [
            '<page type="template"><if test="a"><message name="page.last">x</message></if></page>',
            'f.xml line 1: <message>: only at the top level of the page',
        ];
    }

    /**
     * Its display elements and their attributes
     *
     * @return iterable<string, array{string, string}>
     */
    private static function elementErrors(): iterable
    {
        yield 'unknown element' => [
            "<page type=\"static\">\n\n<bogus/></page>",
            'f.xml line 3: <bogus>: unknown element',
        ];
        yield 'off the screen' => [
            '<page type="static"><text row="25">x</text></page>',
            'f.xml line 1: <text>: Row 25 is off the screen (0 to 24)',
        ];
        yield 'not a number' => [
            '<page type="static"><text row="a">x</text></page>',
            'f.xml line 1: <text>: row="a" is not a number',
        ];
        yield 'negative number' => [
            '<page type="static"><text row="-1">x</text></page>',
            'f.xml line 1: <text>: row="-1" must be a number from 0',
        ];
        yield 'number too large' => [
            '<page type="static"><text row="99999999999999999999">x</text></page>',
            'f.xml line 1: <text>: row="99999999999999999999" is too large a number',
        ];
        yield 'unknown color' => [
            '<page type="static"><text color="pink">x</text></page>',
            'f.xml line 1: <text>: unknown color "pink" (black, red, green, yellow, blue, magenta, cyan, white)',
        ];
        yield 'line too long' => [
            '<page type="static"><line row="1" col="30" length="20"/></page>',
            'f.xml line 1: <line>: Length 20 from column 30 goes past column 40',
        ];
        yield 'key too wide' => [
            '<page type="static"><key row="17" col="34" bg="red">Retour</key></page>',
            "f.xml line 1: <key>: Key 'Retour' doesn't fit on its row: from column 34, its label would end in column 41, past column 40",
        ];
        yield 'end key too wide' => [
            '<page type="static"><message name="endkey">Revenir au début du service</message>'
                . '<message name="endkey.shift">Appuyez sur Maj et</message><endkey/></page>',
            "f.xml line 1: <endkey>: End key 'Revenir au début du service' doesn't fit on its row after "
                . "'Appuyez sur Maj et': the two labels are 38 characters at most, 45 given",
        ];
        yield 'unknown alignment' => [
            '<page type="static"><text align="middle">x</text></page>',
            'f.xml line 1: <text>: align="middle" must be left or center',
        ];
        yield 'unknown size' => [
            '<page type="static"><text size="huge">x</text></page>',
            'f.xml line 1: <text>: size="huge" must be normal or double-height or double-width or double',
        ];
        yield 'unknown fill' => [
            '<page type="static"><text fill="true">x</text></page>',
            'f.xml line 1: <text>: fill="true" must be yes or no',
        ];
        yield 'line of two characters' => [
            '<page type="static"><line char="=-"/></page>',
            "f.xml line 1: <line>: A character repeated is one shown in one cell, got '=-'",
        ];
        yield 'line of no character' => [
            '<page type="static"><line char=""/></page>',
            "f.xml line 1: <line>: A character repeated is one shown in one cell, got ''",
        ];
        // One character, which the Minitel shows as two: REP would repeat the last one only
        yield 'line of a character shown as two' => [
            '<page type="static"><line char="ß"/></page>',
            "f.xml line 1: <line>: A character repeated is one shown in one cell, got 'ß'",
        ];
        yield 'line of a character shown as three' => [
            '<page type="static"><line char="€"/></page>',
            "f.xml line 1: <line>: A character repeated is one shown in one cell, got '€'",
        ];
        yield 'image on line 0' => [
            '<page type="static"><image row="0">images/logo.vdt</image></page>',
            'f.xml line 1: <image>: images/logo.vdt: An image starts at row 1 at least',
        ];
        yield 'image without file' => [
            '<page type="static"><image> </image></page>',
            'f.xml line 1: <image>: the file is missing',
        ];
        yield 'endkey in a loop' => [
            '<page type="template"><foreach items="a" as="b"><endkey/></foreach></page>',
            'f.xml line 1: <endkey>: not inside <foreach>',
        ];
        // Drawn once per page: the second is refused, where it is
        yield 'two endkeys' => [
            "<page type=\"static\">\n<endkey/>\n<endkey/></page>",
            'f.xml line 3: <endkey>: only one <endkey> per page',
        ];
        yield 'endkey after one in an if' => [
            "<page type=\"template\"><if test=\"a\"><endkey/></if>\n<endkey/></page>",
            'f.xml line 2: <endkey>: only one <endkey> per page',
        ];
        yield 'endkey after one among others in an if' => [
            "<page type=\"template\"><if test=\"a\"><text>x</text><endkey/><line/></if>\n<endkey/></page>",
            'f.xml line 2: <endkey>: only one <endkey> per page',
        ];
        yield 'endkey in an if after one' => [
            "<page type=\"template\"><endkey/><if test=\"a\">\n<endkey/></if></page>",
            'f.xml line 2: <endkey>: only one <endkey> per page',
        ];
        // Though only one is drawn: the <endkey> goes outside the <if>
        yield 'endkeys in an if and its opposite' => [
            "<page type=\"template\"><if test=\"a\"><endkey/></if>\n<if test=\"!a\"><endkey/></if></page>",
            'f.xml line 2: <endkey>: only one <endkey> per page',
        ];
    }

    /**
     * Its placeholders, loops and conditions, only in a template
     *
     * @return iterable<string, array{string, string}>
     */
    private static function templateErrors(): iterable
    {
        yield 'placeholder in a static page' => [
            '<page type="static"><text>{{x}}</text></page>',
            'f.xml line 1: <text>: {{placeholders}} only in a page of type="template"',
        ];
        yield 'foreach in a static page' => [
            '<page type="static"><foreach items="a" as="b"/></page>',
            'f.xml line 1: <foreach>: only in a page of type="template"',
        ];
        yield 'foreach as loop' => [
            '<page type="template"><foreach items="a" as="loop"/></page>',
            'f.xml line 1: <foreach>: as="loop" must be a variable name, other than loop',
        ];
        yield 'foreach as starting with a digit' => [
            '<page type="template"><foreach items="a" as="1a"/></page>',
            'f.xml line 1: <foreach>: as="1a" must be a variable name, other than loop',
        ];
        yield 'foreach as with a dash' => [
            '<page type="template"><foreach items="a" as="a-b"/></page>',
            'f.xml line 1: <foreach>: as="a-b" must be a variable name, other than loop',
        ];
        // Found while parsing, with the file and line, not when displayed
        yield 'foreach items as a placeholder' => [
            '<page type="template"><foreach items="{{list}}" as="b"/></page>',
            'f.xml line 1: <foreach>: items="{{list}}" must be a variable',
        ];
        yield 'foreach items of two variables' => [
            '<page type="template"><foreach items="a b" as="c"/></page>',
            'f.xml line 1: <foreach>: items="a b" must be a variable',
        ];
        yield 'if in a static page' => [
            '<page type="static"><if test="x"/></page>',
            'f.xml line 1: <if>: only in a page of type="template"',
        ];
        yield 'if without test' => [
            '<page type="template"><if test="!"/></page>',
            'f.xml line 1: <if>: test is missing',
        ];
        // Found while parsing, with the file and line, not when displayed
        yield 'if test with a space' => [
            '<page type="template"><if test="! x"/></page>',
            'f.xml line 1: <if>: test="! x" must be a variable, or !variable',
        ];
        yield 'if test negated twice' => [
            '<page type="template"><if test="!!x"/></page>',
            'f.xml line 1: <if>: test="!!x" must be a variable, or !variable',
        ];
        yield 'if test of two variables' => [
            '<page type="template"><if test="x y"/></page>',
            'f.xml line 1: <if>: test="x y" must be a variable, or !variable',
        ];
    }

    /**
     * Its input (<input>)
     *
     * @return iterable<string, array{string, string}>
     */
    private static function inputErrors(): iterable
    {
        yield 'two inputs' => [
            '<page type="static"><input/><input/></page>',
            'f.xml line 1: <input>: only one <input> or <form> per page',
        ];
        yield 'input in a loop' => [
            '<page type="template"><foreach items="a" as="b"><input/></foreach></page>',
            'f.xml line 1: <input>: only at the top level of the page',
        ];
        yield 'input in an if' => [
            '<page type="template"><if test="a"><input/></if></page>',
            'f.xml line 1: <input>: only at the top level of the page',
        ];
        yield 'placeholder in an input' => [
            '<page type="template"><input row="{{r}}"/></page>',
            'f.xml line 1: <input>: no {{placeholders}} in <input>',
        ];
        yield 'input past the last row' => [
            '<page type="static"><input row="23" lines="3"/></page>',
            'f.xml line 1: <input>: Input of 3 lines from row 23 goes past row 24',
        ];
        yield 'masked input of several lines' => [
            '<page type="static"><input lines="2" mask="*"/></page>',
            'f.xml line 1: <input>: A masked input field is one line (lines="1"), not 2',
        ];
        yield 'mask of two characters' => [
            '<page type="static"><input lines="1" mask="**"/></page>',
            'f.xml line 1: <input>: mask: A mask is one character from space to ~ (U+0020 to U+007E), not "**"',
        ];
        yield 'empty mask' => [
            '<page type="static"><input lines="1" mask=""/></page>',
            'f.xml line 1: <input>: mask: A mask is one character from space to ~ (U+0020 to U+007E), not ""',
        ];
        yield 'unknown validwith key' => [
            '<page type="static"><input validwith="enter"/></page>',
            'f.xml line 1: <input>: unknown validwith key "enter" '
                . '(sommaire, annulation, retour, repetition, guide, correction, suite, envoi)',
        ];
        yield 'validwith keys separated by a comma' => [
            '<page type="static"><input validwith="envoi,suite"/></page>',
            'f.xml line 1: <input>: unknown validwith key "envoi,suite" '
                . '(sommaire, annulation, retour, repetition, guide, correction, suite, envoi)',
        ];
        yield 'input: a key editing it' => [
            '<page type="static"><input validwith="envoi correction"/></page>',
            "f.xml line 1: <input>: CORRECTION can't validate a text field: Correction and Annulation edit it",
        ];
        yield 'input: a key moving between the lines of a message' => [
            '<page type="static"><input lines="2" validwith="envoi retour"/></page>',
            "f.xml line 1: <input>: RETOUR can't validate a message: Suite, Retour, Correction and Annulation move between its lines or edit them",
        ];
    }

    /**
     * Its form (<form>) and the fields in it
     *
     * @return iterable<string, array{string, string}>
     */
    private static function formErrors(): iterable
    {
        yield 'form and input' => [
            '<page type="static"><input/><form><input name="a"/></form></page>',
            'f.xml line 1: <form>: only one <input> or <form> per page',
        ];
        yield 'two forms' => [
            "<page type=\"static\"><form><input name=\"a\"/></form>\n<form><input name=\"a\"/></form></page>",
            'f.xml line 2: <form>: only one <input> or <form> per page',
        ];
        yield 'form: in a loop' => [
            '<page type="template"><foreach items="a" as="b"><form><input name="a"/></form></foreach></page>',
            'f.xml line 1: <form>: only at the top level of the page',
        ];
        yield 'form: with a placeholder' => [
            '<page type="template"><form validwith="{{keys}}"><input name="a"/></form></page>',
            'f.xml line 1: <form>: no {{placeholders}} in <form>',
        ];
        yield 'form: an unknown key' => [
            '<page type="static"><form validwith="envoi nope"><input name="a"/></form></page>',
            'f.xml line 1: <form>: unknown validwith key "nope" (sommaire, annulation, retour, repetition, guide, correction, suite, envoi)',
        ];
        yield 'form: a key moving between the fields' => [
            '<page type="static"><form validwith="envoi suite"><input name="a"/></form></page>',
            "f.xml line 1: <form>: SUITE can't validate a form: Suite, Retour, Correction and Annulation move between its fields or edit them",
        ];
        yield 'form: no field' => [
            '<page type="static"><form/></page>',
            'f.xml line 1: <form>: A form has 1 to 30 fields, not 0',
        ];
        yield 'form: two fields with the same name' => [
            '<page type="static"><form><input name="a" row="2"/><input name="a" row="3"/></form></page>',
            'f.xml line 1: <form>: Two fields of the form are named "a"',
        ];
        yield 'form: fields sharing a cell' => [
            '<page type="static"><form><input name="a" row="2" length="5"/><input name="b" row="2" col="5"/></form></page>',
            'f.xml line 1: <form>: Fields "a" and "b" overlap',
        ];
        yield 'form: another element in it' => [
            "<page type=\"static\"><form>\n<text>a</text></form></page>",
            'f.xml line 2: <text>: not a field: a <form> has only <input> fields',
        ];
        yield 'form: a field without a name' => [
            "<page type=\"static\"><form>\n<input row=\"2\"/></form></page>",
            'f.xml line 2: <input>: name is missing',
        ];
        yield 'form: a field of several lines' => [
            '<page type="static"><form><input name="a" lines="2"/></form></page>',
            "f.xml line 1: <input>: no lines on a field of a <form>: it is one line, validated with the form's keys",
        ];
        yield 'form: a field with its own keys' => [
            '<page type="static"><form><input name="a" validwith="guide"/></form></page>',
            "f.xml line 1: <input>: no validwith on a field of a <form>: it is one line, validated with the form's keys",
        ];
        yield 'form: a field with a placeholder' => [
            '<page type="template"><form><input name="{{a}}"/></form></page>',
            'f.xml line 1: <input>: no {{placeholders}} in <input>',
        ];
        yield 'form: a field on the status row' => [
            '<page type="static"><form><input name="a" row="0"/></form></page>',
            'f.xml line 1: <input>: Field "a" is on row 0: a form field is on rows 1 to 24',
        ];
        yield 'form: a field past the last column' => [
            '<page type="static"><form><input name="a" col="38" length="4"/></form></page>',
            'f.xml line 1: <input>: Length 4 from column 38 goes past column 40',
        ];
        yield 'form: a mask that is not ASCII' => [
            '<page type="static"><form><input name="a" mask="é"/></form></page>',
            'f.xml line 1: <input>: mask: A mask is one character from space to ~ (U+0020 to U+007E), not "é"',
        ];
    }

    /**
     * An attribute that isn't one of its tag's (a typo, or another tag's): refused, as an
     * unknown element is, naming the attributes the tag takes
     *
     * @return iterable<string, array{string, string}>
     */
    private static function attributeErrors(): iterable
    {
        yield 'page: unknown attribute' => [
            "\n<page type=\"static\" scrol=\"on\"/>",
            'f.xml line 2: <page>: unknown attribute "scrol" (type, keyboard, echo, scroll)',
        ];
        yield 'message: unknown attribute' => [
            '<page type="static"><message name="page.last" lang="fr">x</message></page>',
            'f.xml line 1: <message>: unknown attribute "lang" (name)',
        ];
        yield 'background: unknown attribute' => [
            '<page type="static"><background row="2">images/logo.vdt</background></page>',
            'f.xml line 1: <background>: unknown attribute "row" (none)',
        ];
        yield 'image: unknown attribute' => [
            "<page type=\"static\">\n<image row=\"2\" file=\"x.vdt\">images/logo.vdt</image></page>",
            'f.xml line 2: <image>: unknown attribute "file" (row, col)',
        ];
        yield 'text: unknown attribute' => [
            '<page type="static"><text row="1" col="1" colr="red">HELLO</text></page>',
            'f.xml line 1: <text>: unknown attribute "colr" (row, col, align, color, bg, size, fill)',
        ];
        yield 'line: unknown attribute' => [
            '<page type="static"><line fill="yes"/></page>',
            'f.xml line 1: <line>: unknown attribute "fill" (row, col, length, char, color)',
        ];
        yield 'key: unknown attribute' => [
            '<page type="static"><key size="double">Envoi</key></page>',
            'f.xml line 1: <key>: unknown attribute "size" (row, col, color, bg)',
        ];
        yield 'endkey: unknown attribute' => [
            '<page type="static"><endkey col="2"/></page>',
            'f.xml line 1: <endkey>: unknown attribute "col" (row, color)',
        ];
        yield 'input: unknown attribute' => [
            '<page type="static"><input name="a"/></page>',
            'f.xml line 1: <input>: unknown attribute "name" (row, col, length, lines, validwith, mask)',
        ];
        yield 'form: unknown attribute' => [
            '<page type="static"><form row="2"><input name="a"/></form></page>',
            'f.xml line 1: <form>: unknown attribute "row" (validwith)',
        ];
        yield 'form: a field with an unknown attribute' => [
            '<page type="static"><form><input name="a" lenght="3"/></form></page>',
            'f.xml line 1: <input>: unknown attribute "lenght" (name, row, col, length, mask)',
        ];
        yield 'foreach: unknown attribute' => [
            '<page type="template"><foreach items="a" as="b" steps="2"/></page>',
            'f.xml line 1: <foreach>: unknown attribute "steps" (items, as, row, step)',
        ];
        yield 'if: unknown attribute' => [
            '<page type="template"><if test="a" not="b"/></page>',
            'f.xml line 1: <if>: unknown attribute "not" (test)',
        ];
        // Before the values of the others: the unknown one is the likelier mistake
        yield 'unknown attribute before an invalid value' => [
            '<page type="static"><text row="a" colr="red">x</text></page>',
            'f.xml line 1: <text>: unknown attribute "colr" (row, col, align, color, bg, size, fill)',
        ];
        // In a template, where an element with a placeholder is built when it is displayed
        yield 'unknown attribute of an element with a placeholder' => [
            '<page type="template"><text colr="red">{{a}}</text></page>',
            'f.xml line 1: <text>: unknown attribute "colr" (row, col, align, color, bg, size, fill)',
        ];
        yield 'unknown attribute in a loop' => [
            '<page type="template"><foreach items="a" as="b"><line row="1" lenght="3"/></foreach></page>',
            'f.xml line 1: <line>: unknown attribute "lenght" (row, col, length, char, color)',
        ];
    }

    /**
     * A {{...}} that isn't a placeholder, in any tag's attributes or text: shown as it is
     * otherwise, as messages refuse it
     *
     * @return iterable<string, array{string, string}>
     */
    private static function placeholderErrors(): iterable
    {
        yield 'malformed placeholder in a text, the first one named' => [
            "<page type=\"template\">\n<text row=\"2\">Hi {{user-name}} {{1}}</text></page>",
            'f.xml line 2: <text>: {{user-name}} is not a placeholder',
        ];
        yield 'malformed placeholder in a text of a static page' => [
            "<page type=\"static\">\n<text row=\"2\">Code {{1}}</text></page>",
            'f.xml line 2: <text>: {{1}} is not a placeholder',
        ];
        yield 'malformed placeholder after a valid one' => [
            '<page type="template"><text row="2">{{user}} {{user.}}</text></page>',
            'f.xml line 1: <text>: {{user.}} is not a placeholder',
        ];
        yield 'malformed placeholder in an attribute' => [
            '<page type="template"><text row="2" color="{{ 1color }}">x</text></page>',
            'f.xml line 1: <text>: {{ 1color }} is not a placeholder',
        ];
        yield 'malformed placeholder in an input' => [
            '<page type="static"><input row="{{r-1}}"/></page>',
            'f.xml line 1: <input>: {{r-1}} is not a placeholder',
        ];
        yield 'malformed placeholder in a field of a form' => [
            "<page type=\"static\"><form>\n<input name=\"{{a b}}\"/></form></page>",
            'f.xml line 2: <input>: {{a b}} is not a placeholder',
        ];
        yield 'malformed placeholder in a loop' => [
            "<page type=\"template\"><foreach items=\"games\" as=\"game\">\n<key>{{game-name}}</key></foreach></page>",
            'f.xml line 2: <key>: {{game-name}} is not a placeholder',
        ];
    }

    /**
     * A <text> that doesn't fit its row: wrapping onto the next row, or drawn at normal size
     * on a row where the Minitel discards its size
     *
     * @return iterable<string, array{string, string}>
     */
    private static function textFitErrors(): iterable
    {
        yield 'text past the last column' => [
            "<page type=\"static\">\n<text row=\"2\" col=\"36\">Bonjour</text></page>",
            "f.xml line 2: <text>: Text 'Bonjour' doesn't fit on its row: it would end in column 42, past column 40",
        ];
        yield 'text past the last column of the last row' => [
            '<page type="static"><text row="24">' . str_repeat('x', times: 41) . '</text></page>',
            "f.xml line 1: <text>: Text '"
                . str_repeat('x', times: 41)
                . "' doesn't fit on its row: it would end in column 41, past column 40",
        ];
        yield 'text centered, wider than the row' => [
            '<page type="static"><text row="2" align="center">' . str_repeat('x', times: 45) . '</text></page>',
            "f.xml line 1: <text>: Text '"
                . str_repeat('x', times: 45)
                . "' doesn't fit on its row: it would end in column 45, past column 40",
        ];
        // The space before its background colour in column 1, the text from column 2
        yield 'text with a background, as wide as the row' => [
            '<page type="static"><text row="2" bg="red">' . str_repeat('x', times: 40) . '</text></page>',
            "f.xml line 1: <text>: Text '"
                . str_repeat('x', times: 40)
                . "' doesn't fit on its row: it would end in column 41, past column 40",
        ];
        // No room for the space before it, which starts its background colour: the space in
        // the first column, and the text after it
        yield 'text centered and filled, as wide as the row' => [
            '<page type="static"><text row="2" align="center" size="double-width" bg="blue" fill="yes">'
                . 'ABCDEFGHIJKLMNOPQRST</text></page>',
            "f.xml line 1: <text>: Text 'ABCDEFGHIJKLMNOPQRST' doesn't fit on its row: it would end in column 42, past "
                . 'column 40',
        ];
        yield 'text in double width past the last column' => [
            '<page type="static"><text row="2" col="35" size="double-width">Fins</text></page>',
            "f.xml line 1: <text>: Text 'Fins' doesn't fit on its row: it would end in column 42, past column 40",
        ];
        yield 'text in a template, without placeholders, past the last column' => [
            '<page type="template"><text row="2" col="38">Bonjour</text></page>',
            "f.xml line 1: <text>: Text 'Bonjour' doesn't fit on its row: it would end in column 44, past column 40",
        ];
        yield 'text in double height on row 1' => [
            "<page type=\"static\">\n<text row=\"1\" size=\"double-height\">Titre</text></page>",
            "f.xml line 2: <text>: Text 'Titre' can't be two rows high on row 1: the Minitel draws it at normal height there",
        ];
        yield 'text in double size on row 1' => [
            '<page type="static"><text size="double">Titre</text></page>',
            "f.xml line 1: <text>: Text 'Titre' can't be two rows high on row 1: the Minitel draws it at normal height there",
        ];
        yield 'text in double width on row 0' => [
            '<page type="static"><text row="0" size="double-width">Info</text></page>',
            "f.xml line 1: <text>: Text 'Info' can't be resized on row 0: the Minitel draws it at normal size there",
        ];
    }

    /**
     * Files (<image>, <background>) outside the page's folder, and pictures that can't be moved
     *
     * @return iterable<string, array{string, string}>
     */
    private static function fileErrors(): iterable
    {
        yield 'file outside the folder' => [
            '<page type="static"><image>../secret.vdt</image></page>',
            "f.xml line 1: <image>: ../secret.vdt: only files from the page's folder or its subfolders",
        ];
        yield 'absolute file' => [
            '<page type="static"><background>/etc/passwd</background></page>',
            "f.xml line 1: <background>: /etc/passwd: only files from the page's folder or its subfolders",
        ];
        yield 'file outside the folder with backslashes' => [
            '<page type="static"><image>images\\..\\..\\secret.vdt</image></page>',
            "f.xml line 1: <image>: images\\..\\..\\secret.vdt: only files from the page's folder or its subfolders",
        ];
        yield 'absolute file with a backslash' => [
            '<page type="static"><background>\\secret.vdt</background></page>',
            "f.xml line 1: <background>: \\secret.vdt: only files from the page's folder or its subfolders",
        ];
        yield 'file on a Windows drive' => [
            '<page type="static"><image>C:/secret.vdt</image></page>',
            "f.xml line 1: <image>: C:/secret.vdt: only files from the page's folder or its subfolders",
        ];
        yield 'file on a Windows drive with a backslash' => [
            '<page type="static"><image>c:\\secret.vdt</image></page>',
            "f.xml line 1: <image>: c:\\secret.vdt: only files from the page's folder or its subfolders",
        ];
        yield 'file relative to a Windows drive' => [
            '<page type="static"><image>C:secret.vdt</image></page>',
            "f.xml line 1: <image>: C:secret.vdt: only files from the page's folder or its subfolders",
        ];
        // Bytes from 0x80, which the gateway would send as ?
        yield 'image past 7 bits' => [
            '<page type="static"><image row="2" col="1">images/latin1.vdt</image></page>',
            'f.xml line 1: <image>: images/latin1.vdt: Videotex is sent in 7 bits: 0xC1 at offset 1, which the gateway would send as ?',
        ];
        yield 'background past 7 bits' => [
            "<page type=\"static\">\n<background> images/latin1.vdt </background></page>",
            'f.xml line 2: <background>: images/latin1.vdt: Videotex is sent in 7 bits: 0xC1 at offset 1, which the gateway would send as ?',
        ];
        // Moved to its place, a picture that scrolls would scroll the whole screen
        yield 'image that scrolls' => [
            '<page type="static"><image row="2">images/scrolling.vdt</image></page>',
            "f.xml line 1: <image>: images/scrolling.vdt: Content that scrolls (roll mode) can't be moved: a Minitel scrolls the whole screen",
        ];
    }
}
