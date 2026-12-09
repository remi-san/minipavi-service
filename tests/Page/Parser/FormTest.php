<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputForm;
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
use MiniPaviService\Page\Parser\Tag\FormTagParser;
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
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The form command of a page's <form>, and what it reads
 */
#[CoversClass(FormField::class)]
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
#[CoversClass(FormTagParser::class)]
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
final class FormTest extends TestCase
{
    private const PAGE = <<<'XML'
        <page type="static">
            <text row="6">Nom :</text>
            <form validwith="envoi guide">
                <input name="name" row="6" col="8" length="15"/>
                <input name="city" row="8" col="8"/>
            </form>
        </page>
        XML;

    private ParsedPages $pages;

    protected function setUp(): void
    {
        $this->pages = new ParsedPages();
    }

    public function testInputCommandReadsTheForm(): void
    {
        $form = new InputForm(
            [
                new FormField('name', new Span(new Position(6, 8), 15)),
                // To the end of the row, by default
                new FormField('city', new Span(new Position(8, 8), 33)),
            ],
            validWith: [FunctionKey::Send, FunctionKey::Guide],
        );

        self::assertEquals(new FormCommand($form), $this->pages->parse(self::PAGE)->inputCommand());
        self::assertEquals(
            new FormCommand($form, InputValues::fields(['city' => 'Paris'])),
            $this->pages->parse(self::PAGE)->inputCommand(InputValues::fields(['city' => 'Paris'])),
        );
    }

    public function testFormIsValidatedWithEnvoiByDefault(): void
    {
        $command = $this->pages->parse('<page type="static"><form><input name="a"/></form></page>')->inputCommand();

        self::assertEquals(new FormCommand(new InputForm([new FormField('a', new Span(new Position(1, 1)))], [
            FunctionKey::Send,
        ])), $command);
    }

    public function testAFieldIsMaskedByItsCharacter(): void
    {
        $command = $this->pages
            ->parse('<page type="static"><form><input name="login"/><input name="pin" row="2" mask=" "/></form></page>')
            ->inputCommand();

        self::assertEquals(
            new FormCommand(new InputForm([
                new FormField('login', new Span(new Position(1, 1))),
                new FormField('pin', new Span(new Position(2, 1)), new Mask(' ')),
            ])),
            $command,
        );
    }

    public function testAMaskedFieldIsntPrefilled(): void
    {
        $page = $this->pages->parse(
            '<page type="static"><form><input name="login"/><input name="pin" row="2" mask="*"/></form></page>',
        );

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("Field \"pin\": a masked field isn't prefilled");

        $page->inputCommand(InputValues::fields(['login' => 'remi', 'pin' => '1234']));
    }

    public function testInputValuesAreByName(): void
    {
        $values = $this->pages->parse(self::PAGE)->inputValues(['Rémi', 'Paris']);

        self::assertSame('Rémi', $values->get('name'));
        self::assertSame('Paris', $values->get('city'));
    }

    public function testInputValuesAreBoundedByTheFields(): void
    {
        // Longer than its field, more values than fields: what the Minitel can't send
        $values = $this->pages->parse(self::PAGE)->inputValues(['Jean-François Dupont', 'Paris', 'France']);

        self::assertSame(['name', 'city'], $values->names());
        self::assertSame(['Jean-François D', 'Paris'], $values->texts());
    }

    public function testAPrefillNamingAFieldTheFormDoesntHaveIsAnError(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('No field "nmae" in the form to prefill (name, city)');

        $this->pages->parse(self::PAGE)->inputCommand(InputValues::fields(['nmae' => 'Rémi']));
    }

    public function testWhatWasTypedPrefillsTheFormAgain(): void
    {
        $page = $this->pages->parse(self::PAGE);
        $values = $page->inputValues(['Rémi', 'Paris']);

        self::assertEquals($values, $page->inputCommand($values)?->valuesOf(['Rémi', 'Paris']));
        self::assertSame(['Rémi', 'Paris'], self::prefillOf($page->inputCommand($values)));
    }

    public function testAFieldNamedWithDigitsPrefillsItAgain(): void
    {
        // Its name, a key of a PHP array, is read back as an integer
        $page = $this->pages->parse(
            '<page type="static"><form><input name="1"/><input name="b" row="2"/></form></page>',
        );
        $values = $page->inputValues(['a', 'c']);

        self::assertSame(['1', 'b'], $values->names());
        self::assertSame(['a', 'c'], self::prefillOf($page->inputCommand($values)));
    }

    /**
     * @return list<string>
     */
    private static function prefillOf(mixed $command): array
    {
        self::assertInstanceOf(FormCommand::class, $command);

        return $command->form->textsOf($command->prefill);
    }
}
