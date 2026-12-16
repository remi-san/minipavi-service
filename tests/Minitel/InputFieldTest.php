<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InputDisplay::class)]
#[CoversClass(InputField::class)]
final class InputFieldTest extends TestCase
{
    public function testIsValidatedWithEnvoiShowingTheCursorAndDotsByDefault(): void
    {
        $field = new InputField(new Span(new Position(5, 1), 10));

        self::assertSame([1, [FunctionKey::Send], true, '.'], [
            $field->lines,
            $field->validWith,
            $field->display->cursor,
            $field->display->spaceChar,
        ]);
    }

    public function testCanEndOnTheLastRow(): void
    {
        self::assertSame(1, (new InputField(new Span(new Position(24, 1), 10)))->lines);
        self::assertSame(2, (new InputField(new Span(new Position(23, 1), 40), lines: 2))->lines);
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function linesPastTheScreen(): iterable
    {
        yield 'two lines from the last row' => [24, 2, 'Input of 2 lines from row 24 goes past row 24'];
        yield 'three lines from the row before the last' => [23, 3, 'Input of 3 lines from row 23 goes past row 24'];
        yield 'no line' => [5, 0, 'Input of 0 lines from row 5 goes past row 24'];
    }

    #[DataProvider('linesPastTheScreen')]
    public function testCantGoPastTheLastRow(int $row, int $lines, string $error): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($error);

        new InputField(new Span(new Position($row, 1), 40), lines: $lines);
    }

    public function testIsAMessageWithSeveralLines(): void
    {
        self::assertFalse((new InputField(new Span(new Position(5, 1), 10)))->isMessage());
        self::assertTrue((new InputField(new Span(new Position(5, 1), 40), lines: 2))->isMessage());
    }

    /**
     * The keys the gateway sends for a text field (MiniPavi 1.6.1, InputTxt in
     * MiniPavi::receiveFromUser()), and for a message (InputMsg)
     *
     * @return iterable<string, array{int, FunctionKey}>
     */
    public static function validatingKeys(): iterable
    {
        foreach ([FunctionKey::Send, FunctionKey::Refresh, FunctionKey::Guide, FunctionKey::Summary] as $key) {
            yield "{$key->value}, a text field" => [1, $key];
            yield "{$key->value}, a message" => [2, $key];
        }
        yield 'SUITE, a text field' => [1, FunctionKey::Next];
        yield 'RETOUR, a text field' => [1, FunctionKey::Previous];
    }

    #[DataProvider('validatingKeys')]
    public function testIsValidatedWithAKeyTheGatewaySendsForIt(int $lines, FunctionKey $key): void
    {
        self::assertSame(
            [$key],
            (new InputField(new Span(new Position(5, 1), 10), $lines, validWith: [$key]))->validWith,
        );
    }

    /**
     * The keys the gateway never sends while a field is read, as they edit it (Correction,
     * Annulation), or move between the lines of a message (Suite, Retour)
     *
     * @return iterable<string, array{int, FunctionKey, string}>
     */
    public static function editingKeys(): iterable
    {
        $textField = "can't validate a text field: Correction and Annulation edit it";
        $message = "can't validate a message: Suite, Retour, Correction and Annulation move between its lines or edit them";
        yield 'CORRECTION, a text field' => [1, FunctionKey::Correction, "CORRECTION {$textField}"];
        yield 'ANNULATION, a text field' => [1, FunctionKey::Cancel, "ANNULATION {$textField}"];
        yield 'CORRECTION, a message' => [2, FunctionKey::Correction, "CORRECTION {$message}"];
        yield 'ANNULATION, a message' => [2, FunctionKey::Cancel, "ANNULATION {$message}"];
        yield 'SUITE, a message' => [2, FunctionKey::Next, "SUITE {$message}"];
        yield 'RETOUR, a message' => [2, FunctionKey::Previous, "RETOUR {$message}"];
    }

    #[DataProvider('editingKeys')]
    public function testCantBeValidatedWithAKeyTheGatewayNeverSendsForIt(
        int $lines,
        FunctionKey $key,
        string $error,
    ): void {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($error);

        new InputField(new Span(new Position(5, 1), 10), $lines, validWith: [FunctionKey::Send, $key]);
    }

    public function testIsNotMaskedByDefault(): void
    {
        self::assertNull((new InputField(new Span(new Position(5, 1), 10)))->mask);
    }

    public function testATextFieldCanBeMasked(): void
    {
        $mask = new Mask('*');

        self::assertSame($mask, (new InputField(new Span(new Position(5, 1), 10), mask: $mask))->mask);
    }

    public function testAMessageCantBeMasked(): void
    {
        // The gateway shows what is typed in a message (InputMsg) as it is
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A masked input field is one line (lines="1"), not 2');

        new InputField(new Span(new Position(5, 1), 10), lines: 2, mask: new Mask('*'));
    }

    public function testAMaskedFieldIsntPrefilled(): void
    {
        $field = new InputField(new Span(new Position(5, 1), 10), mask: new Mask('*'));

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("A masked field isn't prefilled");

        $field->checkPrefill(InputValues::lines('secret'));
    }

    public function testAMaskedFieldCanBePrefilledWithNothing(): void
    {
        $field = new InputField(new Span(new Position(5, 1), 10), mask: new Mask('*'));

        // The command reading it, as the gateway is sent it
        self::assertSame([], (new InputCommand($field, InputValues::none()))->prefill->texts());
        self::assertSame([''], (new InputCommand($field, InputValues::lines('')))->prefill->texts());
    }

    public function testAFieldThatIsntMaskedCanBePrefilled(): void
    {
        $field = new InputField(new Span(new Position(5, 1), 10), lines: 2);

        self::assertSame(['a', 'b'], (new InputCommand($field, InputValues::lines('a', 'b')))->prefill->texts());
    }

    public function testValuesAreTheLinesSentBack(): void
    {
        $message = new InputField(new Span(new Position(5, 1), 10), lines: 2);

        self::assertSame(['a', ''], $message->valuesOf(['a', ''])->texts());
        self::assertSame(['a'], $message->valuesOf(['a'])->texts());
        self::assertSame([], $message->valuesOf([])->texts());
    }

    public function testValuesAreNoMoreLinesThanTheField(): void
    {
        // What the Minitel can't send, e.g. a request posted directly
        $message = new InputField(new Span(new Position(5, 1), 10), lines: 2);

        self::assertSame(['a', 'b'], $message->valuesOf(['a', 'b', 'c'])->texts());
        self::assertSame(['a'], (new InputField(new Span(new Position(5, 1), 10)))->valuesOf(['a', 'b'])->texts());
    }

    public function testEachLineIsCutToTheLengthOfTheField(): void
    {
        // In characters, as the gateway counts them: é is one, two bytes in UTF-8
        $message = new InputField(new Span(new Position(5, 10), 4), lines: 2);

        self::assertSame(['éabc', 'ab'], $message->valuesOf(['éabcd', 'ab'])->texts());
    }
}
