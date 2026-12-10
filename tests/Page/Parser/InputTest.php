<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Display\Display;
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
use MiniPaviService\Page\Parser\Tag\InputTagParser;
use MiniPaviService\Page\Parser\Tag\NodesParser;
use MiniPaviService\Page\Parser\Tag\ParsedNodes;
use MiniPaviService\Page\Parser\Tag\TagPosition;
use MiniPaviService\Page\Parser\Tag\XmlTag;
use MiniPaviService\Page\Setup;
use MiniPaviService\Page\StaticContent;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\ExhaustedBacktrackLimit;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The input command of a page's <input>
 */
#[CoversClass(AttributeValues::class)]
#[CoversClass(Display::class)]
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
#[CoversClass(InputTagParser::class)]
#[CoversClass(NodesParser::class)]
#[CoversClass(ParsedNodes::class)]
#[CoversClass(TagPosition::class)]
#[CoversClass(XmlTag::class)]
#[CoversClass(Setup::class)]
#[CoversClass(StaticContent::class)]
#[CoversClass(TemplateContent::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
final class InputTest extends TestCase
{
    private ParsedPages $pages;

    protected function setUp(): void
    {
        $this->pages = new ParsedPages();
    }

    public function testInputCommandReadsTheInputField(): void
    {
        $oneLine = $this->pages->parse(
            '<page type="static"><input row="20" col="5" length="10" lines="1" validwith="envoi suite"/></page>',
        );
        $byDefault = $this->pages->parse('<page type="static"><input/></page>');

        self::assertEquals(
            new InputCommand(
                new InputField(new Span(new Position(20, 5), 10), validWith: [FunctionKey::Send, FunctionKey::Next]),
                InputValues::lines('abc'),
            ),
            $oneLine->inputCommand(InputValues::lines('abc')),
        );
        // By default: one line on row 13, the whole width, validated with Envoi, as an
        // InputField's
        self::assertEquals(
            new InputCommand(
                new InputField(new Span(new Position(13, 1), 40), lines: 1, validWith: [FunctionKey::Send]),
            ),
            $byDefault->inputCommand(),
        );
        self::assertNull($this->pages->parse('<page type="static"/>')->inputCommand());
    }

    public function testInputCommandPrefillsTheFieldsLinesInOrder(): void
    {
        $page = $this->pages->parse('<page type="static"><input lines="2"/></page>');

        self::assertEquals(
            new InputCommand(new InputField(new Span(new Position(13, 1), 40), lines: 2), InputValues::lines('a', 'b')),
            $page->inputCommand(InputValues::lines('a', 'b')),
        );
    }

    public function testAMaskedInputFieldIsMaskedByItsCharacter(): void
    {
        // One line by default: a masked one needs no lines="1"
        $masked = $this->pages->parse('<page type="static"><input row="20" mask="*"/></page>');
        $unmasked = $this->pages->parse('<page type="static"><input row="20" lines="1"/></page>');

        self::assertEquals(
            new InputCommand(new InputField(new Span(new Position(20, 1)), mask: new Mask('*'))),
            $masked->inputCommand(),
        );
        self::assertEquals(new InputCommand(new InputField(new Span(new Position(20, 1)))), $unmasked->inputCommand());
    }

    public function testAMaskedInputFieldIsntPrefilled(): void
    {
        $page = $this->pages->parse('<page type="static"><input lines="1" mask="*"/></page>');

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("A masked field isn't prefilled");

        $page->inputCommand(InputValues::lines('secret'));
    }

    public function testInputValuesAreTheLinesTyped(): void
    {
        $values = $this->pages->parse('<page type="static"><input lines="2"/></page>')->inputValues(['a', 'b']);

        self::assertSame(['a', 'b'], $values->texts());
        self::assertFalse($values->has('a'));
    }

    public function testInputValuesAreBoundedByTheField(): void
    {
        // More lines than the field, longer than it: what the Minitel can't send
        $values = $this->pages
            ->parse('<page type="static"><input col="30" lines="2"/></page>')
            ->inputValues(['Bonjour Rémi', 'à bientôt', 'encore']);

        self::assertSame(['Bonjour Rém', 'à bientôt'], $values->texts());
    }

    public function testInputValuesOfAPageWithoutInputAreTheLinesSent(): void
    {
        self::assertSame(['a'], $this->pages->parse('<page type="static"/>')->inputValues(['a'])->texts());
    }

    public function testAFailureToSplitTheValidwithKeysIsAnError(): void
    {
        $limit = ExhaustedBacktrackLimit::exhaust();
        try {
            $error = $this->pages->error('<page type="static"><input validwith="envoi suite"/></page>');
        } finally {
            $limit->restore();
        }

        self::assertSame('f.xml line 1: <input>: validwith: Backtrack limit exhausted', $error->getMessage());
    }
}
