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
use MiniPaviService\Tests\Support\ExhaustedBacktrackLimit;
use MiniPaviService\Tests\Support\ParsedPages;
use PHPUnit\Framework\TestCase;

/**
 * The input command of a page's <input>
 */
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
        $twoLines = $this->pages->parse('<page type="static"><input/></page>');

        self::assertEquals(
            new InputCommand(
                new InputField(new Span(new Position(20, 5), 10), validWith: [FunctionKey::Send, FunctionKey::Next]),
                InputValues::lines('abc'),
            ),
            $oneLine->inputCommand(InputValues::lines('abc')),
        );
        // By default: two lines from row 13, the whole width, validated with Envoi
        self::assertEquals(
            new InputCommand(
                new InputField(new Span(new Position(13, 1), 40), lines: 2, validWith: [FunctionKey::Send]),
            ),
            $twoLines->inputCommand(),
        );
        self::assertNull($this->pages->parse('<page type="static"/>')->inputCommand());
    }

    public function testInputCommandPrefillsTheFieldsLinesInOrder(): void
    {
        $page = $this->pages->parse('<page type="static"><input/></page>');

        self::assertEquals(
            new InputCommand(new InputField(new Span(new Position(13, 1), 40), lines: 2), InputValues::lines('a', 'b')),
            $page->inputCommand(InputValues::lines('a', 'b')),
        );
    }

    public function testAMaskedInputFieldIsMaskedByItsCharacter(): void
    {
        $masked = $this->pages->parse('<page type="static"><input row="20" lines="1" mask="*"/></page>');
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
        $values = $this->pages->parse('<page type="static"><input/></page>')->inputValues(['a', 'b']);

        self::assertSame(['a', 'b'], $values->texts());
        self::assertFalse($values->has('a'));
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
