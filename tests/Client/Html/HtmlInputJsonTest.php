<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlInput;
use MiniPaviService\Client\Html\HtmlInputJson;
use MiniPaviService\Client\Html\PostedValues;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlInputJson::class)]
#[CoversClass(PostedValues::class)]
final class HtmlInputJsonTest extends TestCase
{
    public function testReadsBackTheInputItWrote(): void
    {
        $json = new HtmlInputJson();
        $input = new HtmlInput([
            new HtmlField(new Span(new Position(20, col: 5), length: 10), 'first'),
            new HtmlField(new Span(new Position(22, col: 1), length: 3)),
            new HtmlField(new Span(new Position(23, col: 1), length: 3), mask: new Mask('*'), spaceChar: ' '),
        ], [FunctionKey::Send, FunctionKey::Next]);

        self::assertEquals($input, $json->decode($json->encode($input)));
    }

    public function testWritesTextThatIsntUtf8(): void
    {
        $json = new HtmlInputJson();
        $input = new HtmlInput([new HtmlField(new Span(new Position(2), length: 5), "caf\xE9")], [FunctionKey::Send]);

        $decoded = $json->decode($json->encode($input));

        // Not lost: what can't be UTF-8 is replaced
        self::assertNotNull($decoded);
        self::assertSame("caf\u{FFFD}", $decoded->fields[0]->text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'nothing' => [''];
        yield 'not JSON' => ['{row'];
        yield 'not an object' => ['"input"'];
        yield 'no field' => ['{"fields": [], "validWith": ["ENVOI"]}'];
        yield 'fields not a list' => ['{"fields": "a", "validWith": ["ENVOI"]}'];
        yield 'a field not an object' => ['{"fields": [1]}'];
        yield 'a length missing' => ['{"fields": [{"row": 1, "col": 1}]}'];
        yield 'a row not a number' => ['{"fields": [{"row": "1", "col": 1, "length": 1}]}'];
        yield 'a column not a number' => ['{"fields": [{"row": 1, "col": "1", "length": 1}]}'];
        yield 'a length not a number' => ['{"fields": [{"row": 1, "col": 1, "length": "1"}]}'];
        // Refused by Span and Position
        yield 'below the last row' => ['{"fields": [{"row": 30, "col": 1, "length": 1}]}'];
        yield 'column 0' => ['{"fields": [{"row": 2, "col": 0, "length": 1}]}'];
        yield 'a length past the last column' => ['{"fields": [{"row": 2, "col": 38, "length": 4}]}'];
        yield 'one field of two unreadable' => [
            '{"fields": [{"row": 2, "col": 1, "length": 4}, {"row": 2, "col": 41, "length": 1}]}',
        ];
    }

    #[DataProvider('unreadable')]
    public function testWhatItCantReadIsNoInput(string $json): void
    {
        self::assertNull((new HtmlInputJson())->decode($json));
    }

    public function testWithoutAKnownKeyTheInputIsValidatedWithSend(): void
    {
        // Rather than no key at all, which would disable every key of the page
        $input = (new HtmlInputJson())->decode(
            '{"fields": [{"row": 2, "col": 3, "length": 4}], "validWith": ["NOPE"]}',
        );

        self::assertEquals(
            new HtmlInput([new HtmlField(new Span(new Position(2, col: 3), length: 4))], [FunctionKey::Send]),
            $input,
        );
    }

    public function testIgnoresUnknownKeysAndTextsThatArentText(): void
    {
        $input = (new HtmlInputJson())->decode(
            '{"fields": [{"row": 2, "col": 3, "length": 4, "text": 1}], "validWith": ["BOGUS", "ENVOI", 3, "SUITE"]}',
        );

        self::assertNotNull($input);
        self::assertSame([FunctionKey::Send, FunctionKey::Next], $input->validWith);
        self::assertSame('', $input->fields[0]->text);
    }

    public function testAFieldIsMaskedByTheCharacterItGives(): void
    {
        $input = (new HtmlInputJson())->decode(
            '{"fields": [{"row": 2, "col": 1, "length": 4, "mask": "*"}, {"row": 3, "col": 1, "length": 4}, '
            . '{"row": 4, "col": 1, "length": 4, "mask": ""}, {"row": 5, "col": 1, "length": 4, "mask": true}, '
            . '{"row": 6, "col": 1, "length": 4, "mask": " "}]}',
        );

        self::assertNotNull($input);
        self::assertEquals(
            [new Mask('*'), null, null, null, new Mask(' ')],
            array_map(static fn(HtmlField $field) => $field->mask, $input->fields),
        );
    }

    public function testAMaskThatIsntOneIsNoInput(): void
    {
        // Refused by Mask: one character from space to ~
        self::assertNull((new HtmlInputJson())->decode(
            '{"fields": [{"row": 2, "col": 1, "length": 4, "mask": "**"}]}',
        ));
    }

    public function testACharacterOfEmptyCellsThatIsntOneIsNoInput(): void
    {
        // Refused by HtmlField: one character from space to ~, written as it is
        self::assertNull((new HtmlInputJson())->decode(
            '{"fields": [{"row": 2, "col": 1, "length": 4, "spaceChar": "\\u001b"}]}',
        ));
    }

    public function testAFieldWithoutTheCharacterOfItsEmptyCellsHasTheDefaultOne(): void
    {
        $input = (new HtmlInputJson())->decode(
            '{"fields": [{"row": 2, "col": 1, "length": 4, "spaceChar": "-"}, {"row": 3, "col": 1, "length": 4}, '
            . '{"row": 4, "col": 1, "length": 4, "spaceChar": 1}, {"row": 5, "col": 1, "length": 4, "spaceChar": ""}]}',
        );

        self::assertNotNull($input);
        self::assertSame(
            ['-', InputDisplay::SPACE_CHAR, InputDisplay::SPACE_CHAR, InputDisplay::SPACE_CHAR],
            array_map(static fn(HtmlField $field) => $field->spaceChar, $input->fields),
        );
    }
}
