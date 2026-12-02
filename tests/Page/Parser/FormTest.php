<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\ParsedPages;
use PHPUnit\Framework\TestCase;

/**
 * The form command of a page's <form>, and what it reads
 */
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

    public function testInputValuesAreByName(): void
    {
        $values = $this->pages->parse(self::PAGE)->inputValues(['Rémi', 'Paris']);

        self::assertSame('Rémi', $values->get('name'));
        self::assertSame('Paris', $values->get('city'));
    }
}
