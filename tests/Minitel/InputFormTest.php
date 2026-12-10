<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormField::class)]
#[CoversClass(InputDisplay::class)]
#[CoversClass(InputForm::class)]
final class InputFormTest extends TestCase
{
    public function testSommaireAlwaysValidatesAForm(): void
    {
        $form = self::form(['name', 'city']);

        // As the gateway does, whatever the form's keys
        self::assertSame([FunctionKey::Send, FunctionKey::Summary], $form->validWith);
    }

    public function testIsValidatedWithEnvoiShowingTheCursorAndDotsByDefault(): void
    {
        $form = new InputForm([new FormField('name', new Span(new Position(5, 10), 10))]);

        self::assertSame([FunctionKey::Send, FunctionKey::Summary], $form->validWith);
        self::assertTrue($form->display->cursor);
        self::assertSame('.', $form->display->spaceChar);
    }

    public function testSommaireGivenIsntAddedAgain(): void
    {
        $form = self::form(['name'], [FunctionKey::Summary, FunctionKey::Guide]);

        self::assertSame([FunctionKey::Summary, FunctionKey::Guide], $form->validWith);
    }

    public function testRepetitionAndGuideCanValidateAForm(): void
    {
        self::assertSame(
            [FunctionKey::Refresh, FunctionKey::Guide, FunctionKey::Summary],
            self::form(['name'], [FunctionKey::Refresh, FunctionKey::Guide])->validWith,
        );
    }

    /**
     * @return iterable<string, array{FunctionKey}>
     */
    public static function keysOfTheFields(): iterable
    {
        yield 'Suite' => [FunctionKey::Next];
        yield 'Retour' => [FunctionKey::Previous];
        yield 'Correction' => [FunctionKey::Correction];
        yield 'Annulation' => [FunctionKey::Cancel];
    }

    #[DataProvider('keysOfTheFields')]
    public function testKeysMovingBetweenOrEditingTheFieldsCantValidateAForm(FunctionKey $key): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "{$key->value} can't validate a form: Suite, Retour, Correction and Annulation move between its fields or edit them",
        );

        self::form(['name'], [FunctionKey::Send, $key]);
    }

    public function testAFormHasAField(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A form has 1 to 30 fields, not 0');

        new InputForm([]);
    }

    public function testAFormHas30FieldsAtMost(): void
    {
        $names = array_map(static fn(int $row) => "f{$row}", range(start: 1, end: 24));
        $fields = array_map(
            static fn(int $row) => new FormField("f{$row}", new Span(new Position($row), 10)),
            range(start: 1, end: 24),
        );
        foreach (range(start: 1, end: 6) as $row) {
            $fields[] = new FormField("g{$row}", new Span(new Position($row, 20), 10));
        }

        self::assertCount(30, (new InputForm($fields))->fields);
        self::assertCount(24, self::form($names)->fields);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A form has 1 to 30 fields, not 31');

        new InputForm([...$fields, new FormField('h', new Span(new Position(7, 20), 10))]);
    }

    public function testTwoFieldsCantHaveTheSameName(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Two fields of the form are named "name"');

        self::form(['name', 'city', 'name']);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function overlapping(): iterable
    {
        // The first field: row 5, columns 10 to 19
        yield 'ending on its first column' => [5, 6];
        yield 'starting on its last column' => [19, 5];
        yield 'inside it' => [12, 2];
        yield 'over it' => [9, 12];
    }

    #[DataProvider('overlapping')]
    public function testFieldsCantShareACell(int $col, int $length): void
    {
        $first = new FormField('first', new Span(new Position(5, 10), 10));
        $second = new FormField('second', new Span(new Position(5, $col), $length));

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Fields "first" and "second" overlap');

        new InputForm([$first, $second]);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function besides(): iterable
    {
        // The first field: row 5, columns 10 to 19
        yield 'just before it' => [5, 5];
        yield 'just after it' => [20, 5];
    }

    #[DataProvider('besides')]
    public function testFieldsCanBeSideBySide(int $col, int $length): void
    {
        $first = new FormField('first', new Span(new Position(5, 10), 10));
        $second = new FormField('second', new Span(new Position(5, $col), $length));

        self::assertCount(2, (new InputForm([$first, $second]))->fields);
    }

    public function testFieldsOnOtherRowsCanBeInTheSameColumns(): void
    {
        $form = new InputForm([
            new FormField('a', new Span(new Position(5, 10), 10)),
            new FormField('b', new Span(new Position(6, 10), 10)),
        ]);

        self::assertCount(2, $form->fields);
    }

    public function testAFieldHasAName(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A form field has a name');

        new FormField('', new Span(new Position(5)));
    }

    public function testAFieldIsntOnTheStatusRow(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Field "name" is on row 0: a form field is on rows 1 to 24');

        new FormField('name', new Span(new Position(0)));
    }

    public function testReadsWhatWasSentBackByTheNameOfEachField(): void
    {
        $values = self::form(['name', 'city', 'code'])->valuesOf(['Rémi', 'Paris']);

        self::assertSame('Rémi', $values->get('name'));
        self::assertSame('Paris', $values->get('city'));
        // Nothing sent for it: empty
        self::assertSame('', $values->get('code'));
        self::assertSame(['Rémi', 'Paris', ''], $values->texts());
    }

    public function testCutsEachValueToTheLengthOfItsField(): void
    {
        // What the Minitel can't send, e.g. a request posted directly; in characters, as the
        // gateway counts them: é is one, two bytes in UTF-8
        $form = new InputForm([
            new FormField('name', new Span(new Position(1, 10), 4)),
            new FormField('city', new Span(new Position(2, 10), 6)),
        ]);

        self::assertSame(['éabc', 'Paris'], $form->valuesOf(['éabcd', 'Paris'])->texts());
    }

    public function testDropsTheValuesPastItsLastField(): void
    {
        $values = self::form(['name'])->valuesOf(['Rémi', 'Paris']);

        self::assertSame(['name'], $values->names());
        self::assertSame(['Rémi'], $values->texts());
    }

    public function testGivesTheTextOfEachFieldInTheirOrder(): void
    {
        $form = self::form(['name', 'city', 'code']);

        self::assertSame(['Rémi', '', '75'], $form->textsOf(InputValues::fields(['code' => '75', 'name' => 'Rémi'])));
        self::assertSame(['', '', ''], $form->textsOf(InputValues::none()));
    }

    public function testAPrefillNamingAFieldTheFormDoesntHaveIsAnError(): void
    {
        $form = self::form(['name', 'city']);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('No field "nmae" in the form to prefill (name, city)');

        $form->checkPrefill(InputValues::fields(['city' => 'Paris', 'nmae' => 'Rémi']));
    }

    public function testAPrefillByLineIsAnError(): void
    {
        $form = self::form(['name']);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A form is prefilled by field name (InputValues::fields()), not by line');

        $form->checkPrefill(InputValues::lines('Rémi'));
    }

    public function testAMaskedFieldIsntPrefilled(): void
    {
        $form = new InputForm([
            new FormField('login', new Span(new Position(5, 10), 10)),
            new FormField('pin', new Span(new Position(6, 10), 10), new Mask('*')),
        ]);

        // The gateway draws a form's prefill as it is, masking it once the cursor reaches it
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "Field \"pin\": a masked field isn't prefilled: the gateway would show its prefill as it is, not masked",
        );

        $form->checkPrefill(InputValues::fields(['login' => 'remi', 'pin' => '1234']));
    }

    public function testAMaskedFieldCanBePrefilledWithNothing(): void
    {
        $form = new InputForm([
            new FormField('login', new Span(new Position(5, 10), 10)),
            new FormField('pin', new Span(new Position(6, 10), 10), new Mask('*')),
        ]);

        // The command reading the form, as the gateway is sent it
        $withoutPin = new FormCommand($form, InputValues::fields(['login' => 'remi']));
        self::assertSame(['remi', ''], $form->textsOf($withoutPin->prefill));
        $withEmptyPin = new FormCommand($form, InputValues::fields(['login' => 'remi', 'pin' => '']));
        self::assertSame(['remi', ''], $form->textsOf($withEmptyPin->prefill));
    }

    /**
     * A form of a field per name, a row each from row 1
     *
     * @param list<string> $names
     * @param list<FunctionKey> $validWith
     */
    private static function form(array $names, array $validWith = [FunctionKey::Send]): InputForm
    {
        $fields = [];
        foreach ($names as $index => $name) {
            $fields[] = new FormField($name, new Span(new Position($index + 1, 10), 10));
        }

        return new InputForm($fields, $validWith);
    }
}
