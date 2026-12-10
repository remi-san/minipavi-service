<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Display\EndKey;
use MiniPaviService\Page\Display\Key;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EndKey::class)]
#[CoversClass(Key::class)]
final class KeyTest extends TestCase
{
    public function testKeyIsABadgeInReverseVideo(): void
    {
        $screen = Screen::of((new Key('Envoi', new Position(20, 30), Color::Red, bg: null))->toVdt(new Terminal()));

        // An underlined space, then " Envoi " in reverse video, red
        self::assertSame('Envoi', implode('', array_map(
            static fn(int $col) => $screen->cell(20, $col)?->bytes,
            range(32, end: 36),
        )));
        $cell = $screen->cell(row: 20, col: 32);
        if ($cell === null) {
            self::fail('Nothing drawn at row 20, column 32');
        }
        self::assertTrue($cell->attributes->isInverse());
        self::assertSame(Color::Red, $cell->attributes->foreground());
    }

    public function testKeyEndingTheRowWritesNothingOnTheNextOne(): void
    {
        // The label in the last columns: no room for the reverse video space after it, nor
        // for the space ending the badge
        $screen = Screen::of((new Key('Envoi', new Position(20, 34), Color::Green, bg: null))->toVdt(new Terminal()));

        self::assertSame('Envoi', self::cells($screen, row: 20, col: 36, length: 5));
        self::assertNull($screen->cell(row: 21, col: 1));
        self::assertNull($screen->cell(row: 21, col: 2));
    }

    public function testKeyWithRoomForItsReverseVideoSpaceOnlyWritesNothingOnTheNextRow(): void
    {
        $screen = Screen::of((new Key('Envoi', new Position(20, 33), Color::Green, bg: null))->toVdt(new Terminal()));

        $cell = $screen->cell(row: 20, col: 40);
        if ($cell === null) {
            self::fail('Nothing drawn at row 20, column 40');
        }
        self::assertSame(' ', $cell->bytes);
        self::assertTrue($cell->attributes->isInverse());
        self::assertNull($screen->cell(row: 21, col: 1));
    }

    public function testKeyCountsACellPerAccentedCharacter(): void
    {
        // "Validé", 6 characters in columns 34 to 39, leaves room for the space after it
        $screen = Screen::of((new Key('Validé', new Position(20, 32), Color::Green, bg: null))->toVdt(new Terminal()));

        $cell = $screen->cell(row: 20, col: 40);
        if ($cell === null) {
            self::fail('Nothing drawn at row 20, column 40');
        }
        self::assertTrue($cell->attributes->isInverse());
        self::assertNull($screen->cell(row: 21, col: 1));
    }

    public function testKeyWhoseAccentedLabelEndsInTheLastColumnFits(): void
    {
        // "Validé", 6 characters (7 bytes) in columns 35 to 40
        $screen = Screen::of((new Key('Validé', new Position(20, 33), Color::Green, bg: null))->toVdt(new Terminal()));

        self::assertSame('Valid', self::cells($screen, row: 20, col: 35, length: 5));
        self::assertNull($screen->cell(row: 21, col: 1));
    }

    public function testKeyCountsTheCellsTheMinitelShowsItsLabelIn(): void
    {
        // "Suite…" shown as "Suite...", 8 characters in columns 33 to 40: no room after it
        $screen = Screen::of((new Key('Suite…', new Position(20, 31), Color::Green, bg: null))->toVdt(new Terminal()));

        self::assertSame('Suite...', self::cells($screen, row: 20, col: 33, length: 8));
        self::assertNull($screen->cell(row: 21, col: 1));
    }

    public function testKeyWhoseLabelShownGoesPastTheLastColumnIsRefused(): void
    {
        // "Suite…" shown as "Suite...", in columns 34 to 41
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "Key 'Suite…' doesn't fit on its row: from column 32, its label would end in column 41, past column 40",
        );

        new Key('Suite…', new Position(17, 32), Color::Green, bg: null);
    }

    public function testKeyFittingTheRowEndsWithASpaceInItsLastColumn(): void
    {
        $screen = Screen::of((new Key('Envoi', new Position(20, 32), Color::Green, bg: null))->toVdt(new Terminal()));

        $cell = $screen->cell(row: 20, col: 40);
        if ($cell === null) {
            self::fail('Nothing drawn at row 20, column 40');
        }
        self::assertSame(' ', $cell->bytes);
        self::assertFalse($cell->attributes->isInverse());
        self::assertNull($screen->cell(row: 21, col: 1));
    }

    public function testKeyWhoseLabelGoesPastTheLastColumnIsRefused(): void
    {
        // A space in column 34, then " Retour" in columns 35 to 41: its "r" would wrap
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "Key 'Retour' doesn't fit on its row: from column 34, its label would end in column 41, past column 40",
        );

        new Key('Retour', new Position(17, 34), Color::Green, bg: new BackgroundColor(Color::Red));
    }

    public function testKeyInTheLastColumnIsRefusedEvenWithoutALabel(): void
    {
        // The space before the label would wrap
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "Key '' doesn't fit on its row: from column 40, its label would end in column 41, past column 40",
        );

        new Key('', new Position(17, 40), Color::Green, bg: null);
    }

    public function testEndKeyIsAsWideAsTheRowAtMost(): void
    {
        // "Shift" in columns 1 to 5, the badge from column 6, its label ending in column 40
        $label = str_repeat('a', times: 33);
        $screen = Screen::of((new EndKey($label, 'Shift', row: null, color: Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        )));

        self::assertSame($label, self::cells($screen, row: 23, col: 8, length: 33));
        self::assertNull($screen->cell(row: 24, col: 1));
    }

    public function testEndKeyCountsACellPerAccentedCharacterOfTheLabelOfShift(): void
    {
        // "Entrée" in columns 1 to 6, the badge from column 7, its label ending in column 40
        $label = str_repeat('a', times: 32);
        $screen = Screen::of((new EndKey($label, 'Entrée', row: null, color: Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        )));

        self::assertSame($label, self::cells($screen, row: 23, col: 9, length: 32));
    }

    public function testEndKeyCountsTheCellsTheMinitelShowsItsLabelsIn(): void
    {
        // "Maj…" shown as "Maj..." in columns 1 to 6, the badge from column 7, its label,
        // "a…" shown as "a" and 31 dots, in columns 9 to 40
        $label = 'a' . str_repeat('…', times: 10) . '.';
        $screen = Screen::of((new EndKey($label, 'Maj…', row: null, color: Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        )));

        self::assertSame('Maj...', self::cells($screen, row: 23, col: 1, length: 6));
        self::assertSame('a' . str_repeat('.', times: 31), self::cells($screen, row: 23, col: 9, length: 32));
        self::assertNull($screen->cell(row: 24, col: 1));
    }

    public function testEndKeyWhoseLabelsShownGoPastTheLastColumnIsRefused(): void
    {
        // "Maj…" and "a…" shown as 6 and 33 characters: 39, 38 at most
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "End key 'a"
            . str_repeat('…', times: 10)
            . "..' doesn't fit on its row after 'Maj…': the two labels are "
            . '38 characters at most, 39 given',
        );

        new EndKey('a' . str_repeat('…', times: 10) . '..', 'Maj…', row: null, color: Color::Green);
    }

    public function testEndKeyCountsACellPerAccentedCharacterOfItsLabel(): void
    {
        // "Shift" in columns 1 to 5, the badge from column 6, its label ending in column 40
        $label = str_repeat('a', times: 32) . 'é';
        $screen = Screen::of((new EndKey($label, 'Shift', row: null, color: Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        )));

        self::assertSame(str_repeat('a', times: 32), self::cells($screen, row: 23, col: 8, length: 32));
        self::assertNull($screen->cell(row: 24, col: 1));
    }

    public function testEndKeyWhoseLabelGoesPastTheLastColumnForAnAdapterIsRefused(): void
    {
        // 34 characters: 38 cells fit on a Minitel, but not after "[Maj] +" on an adapter,
        // whose terminal is only known when it is displayed
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "End key '"
            . str_repeat('a', times: 34)
            . "' doesn't fit on its row after '[Maj] +': "
            . 'the two labels are 38 characters at most, 41 given',
        );

        new EndKey(str_repeat('a', times: 34), '[Maj] +', row: null, color: Color::Green);
    }

    public function testEndKeyAsWideAsTheRowWritesNothingOnTheNextOne(): void
    {
        // 37 characters, without a label for Shift so that it fits an adapter: the badge,
        // 41 cells, starts in column 1, the label ends in column 39
        $label = str_repeat('a', times: 37);
        $screen = Screen::of((new EndKey($label, '', 22, Color::Green))->toVdt(new Terminal(
            'CALLFROM 0102030405',
            'other',
            '???',
        )));

        self::assertSame($label, self::cells($screen, row: 22, col: 3, length: 37));
        self::assertNull($screen->cell(row: 23, col: 1));
    }

    public function testEndKeyOfAnAdapterAsWideAsTheRowWritesNothingOnTheNextOne(): void
    {
        // "Shift" in columns 1 to 5, the badge from column 6, its label ending in column 39
        $label = str_repeat('a', times: 32);
        $screen = Screen::of((new EndKey($label, 'Shift', row: null, color: Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        )));

        self::assertSame($label, self::cells($screen, row: 23, col: 8, length: 32));
        self::assertNull($screen->cell(row: 24, col: 1));
    }

    public function testEndKeyIsOnTheLastRowForAMinitel(): void
    {
        $vdt = (new EndKey('Connexion/fin', '[Maj] +', row: null, color: Color::Green))->toVdt(new Terminal(
            'CALLFROM 0102030405',
            'other',
            '???',
        ));

        self::assertStringNotContainsString('[Maj] +', $vdt->toString());
        self::assertSame('Connexion/fin', self::text($vdt, row: 24, col: 14, length: 13));
    }

    public function testEndKeyTellsAdaptersToPressShift(): void
    {
        // ESP32 / Minimit adapters: a websocket with a known Minitel
        $vdt = (new EndKey('Connexion/fin', '[Maj] +', row: null, color: Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        ));

        self::assertSame('[Maj] +', self::text($vdt, row: 23, col: 9, length: 7));
        self::assertSame('Connexion/fin', self::text($vdt, row: 23, col: 18, length: 13));
    }

    public function testEndKeyIsCenteredWhateverItsLabels(): void
    {
        $minitel = (new EndKey('Fin', 'Shift', row: null, color: Color::Green))->toVdt(new Terminal(
            'CALLFROM 0102030405',
            'other',
            '???',
        ));
        $adapter = (new EndKey('Fin', 'Shift', row: null, color: Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        ));

        // The badge " Fin " has a cell on each side: 7 cells, from column 17
        self::assertSame('Fin', self::text($minitel, row: 24, col: 19, length: 3));
        // "Shift" and the badge: 12 cells, from column 15
        self::assertSame('Shift', self::text($adapter, row: 23, col: 15, length: 5));
        self::assertSame('Fin', self::text($adapter, row: 23, col: 22, length: 3));
    }

    public function testEndKeyOfAnEmulatorIsOnTheLastRow(): void
    {
        // An emulator is a websocket without a known Minitel
        $vdt = (new EndKey('Connexion/fin', '[Maj] +', 22, Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            '???',
        ));

        self::assertSame('Connexion/fin', self::text($vdt, row: 22, col: 14, length: 13));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function rowsOffTheScreen(): iterable
    {
        yield 'below the last row' => [25];
        yield 'above the status line' => [-1];
    }

    #[DataProvider('rowsOffTheScreen')]
    public function testEndKeyOnARowOffTheScreenIsRefused(int $row): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("Row {$row} is off the screen (0 to 24)");

        new EndKey('Connexion/fin', '[Maj] +', $row, Color::Green);
    }

    /**
     * Shift's label and the badge on the row given, for an adapter too
     */
    public function testEndKeyOfAnAdapterIsOnItsRow(): void
    {
        $vdt = (new EndKey('Connexion/fin', '[Maj] +', 22, Color::Green))->toVdt(new Terminal(
            '192.0.2.1',
            'websocket',
            'Cv5',
        ));

        self::assertSame('[Maj] +', self::text($vdt, row: 22, col: 9, length: 7));
        self::assertSame('Connexion/fin', self::text($vdt, row: 22, col: 18, length: 13));
    }

    private static function text(Vdt $vdt, int $row, int $col, int $length): string
    {
        return self::cells(Screen::of($vdt), $row, $col, $length);
    }

    private static function cells(Screen $screen, int $row, int $col, int $length): string
    {
        return implode('', array_map(
            static fn(int $c) => $screen->cell($row, $c)->bytes ?? ' ',
            range($col, $col + $length - 1),
        ));
    }
}
