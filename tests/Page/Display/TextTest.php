<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Display\Text;
use MiniPaviService\Page\Display\TextStyle;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A text with a background colour, as a Minitel shows it: after a delimiter (a space), and
 * ended by a space on black so that the colour doesn't run over the row (MiniPavi's emulator:
 * each case checked on its screen)
 */
#[CoversClass(Text::class)]
#[CoversClass(TextStyle::class)]
final class TextTest extends TestCase
{
    private const ROW = 10;

    /**
     * @return iterable<string, array{Text, string, string}> the text, then row 10 as shown
     *                                                       (rtrim()), and the background
     *                                                       of each cell from column 1: R
     *                                                       red, . black, ' ' empty
     */
    public static function texts(): iterable
    {
        yield 'filled, at column 10' => [
            self::text('Rouge pas', col: 10, fill: true),
            '         Rouge pas',
            '        ' . str_repeat('R', times: 32),
        ];
        // The space before the text in column 1, the text from column 2
        yield 'filled, at column 1' => [
            self::text('Rouge pas', col: 1, fill: true),
            ' Rouge pas',
            str_repeat('R', times: 40),
        ];
        yield 'at column 10' => [
            self::text('Sans fill', col: 10),
            '         Sans fill',
            '        RRRRRRRRRR.',
        ];
        yield 'at column 1' => [self::text('Sans', col: 1), ' Sans', 'RRRRR.'];
        // Centered from column 15, 11 columns wide, the space before it in column 14
        yield 'centered' => [
            self::text('Centre sans', centered: true),
            str_repeat(' ', times: 14) . 'Centre sans',
            str_repeat(' ', times: 13) . 'RRRRRRRRRRRR.',
        ];
        yield 'centered, filled' => [
            self::text('Centre fill', centered: true, fill: true),
            str_repeat(' ', times: 14) . 'Centre fill',
            str_repeat('R', times: 40),
        ];
        // Ending in the last column, it has no space after it
        yield 'up to the last column' => [
            self::text('Fin40', col: 36),
            str_repeat(' ', times: 35) . 'Fin40',
            str_repeat(' ', times: 34) . 'RRRRRR',
        ];
        // A column per character, not per byte: the space after it in the last column
        yield 'accented, up to the column before the last' => [
            self::text('Été', col: 37),
            str_repeat(' ', times: 36) . 'Été',
            str_repeat(' ', times: 35) . 'RRRR.',
        ];
        // Filled, the last column painted too
        yield 'filled, up to the column before the last' => [
            self::text('Fin', col: 37, fill: true),
            str_repeat(' ', times: 36) . 'Fin',
            str_repeat(' ', times: 35) . 'RRRRR',
        ];
        // A double-width space in columns 8 and 9, and one after the text
        yield 'double width' => [
            self::text('Sans', col: 10, size: CharacterSize::DoubleWidth),
            '         SSaannss',
            '       RRRRRRRRRR..',
        ];
        yield 'double width, filled' => [
            self::text('Rouge', col: 10, size: CharacterSize::DoubleWidth, fill: true),
            '         RRoouuggee',
            '       ' . str_repeat('R', times: 33),
        ];
        // No room for a double-width space before the text: it moves to column 3
        yield 'double width, at column 2' => [
            self::text('Sans', col: 2, size: CharacterSize::DoubleWidth),
            '  SSaannss',
            'RRRRRRRRRR..',
        ];
        yield 'double height' => [
            self::text('Sans', col: 10, size: CharacterSize::DoubleHeight),
            '         Sans',
            '        RRRRR.',
        ];
        yield 'double size' => [
            self::text('Sans', col: 10, size: CharacterSize::Double),
            '         SSaannss',
            '       RRRRRRRRRR..',
        ];
        // Without a background colour, the text is all there is
        yield 'no background' => [
            new Text('Blanc', new Position(self::ROW, 10), false, new TextStyle(Color::White, null, null), false),
            '         Blanc',
            '         .....',
        ];
    }

    /**
     * Centered by its characters, not its bytes, each as wide as its size makes it
     *
     * @return iterable<string, array{Text, string}>
     */
    public static function centeredTexts(): iterable
    {
        // 3 columns: from column 19, 18 columns on its left, 19 on its right
        yield 'accented' => [self::text('Été', centered: true), str_repeat(' ', times: 18) . 'Été'];
        // 8 columns: from column 17
        yield 'double width' => [
            self::text('Sans', centered: true, size: CharacterSize::DoubleWidth),
            str_repeat(' ', times: 16) . 'SSaannss',
        ];
        // 8 columns, as the Minitel shows it: from column 17
        yield 'typographic' => [self::text('… 5€', centered: true), str_repeat(' ', times: 16) . '... 5EUR'];
    }

    #[DataProvider('centeredTexts')]
    public function testCenteredTextIsCenteredByItsColumns(Text $text, string $shown): void
    {
        self::assertSame($shown, rtrim(Screen::of($text->toVdt(new Terminal()))->line(self::ROW)));
    }

    #[DataProvider('texts')]
    public function testTextIsShownOnItsBackground(Text $text, string $shown, string $backgrounds): void
    {
        $screen = Screen::of($text->toVdt(new Terminal()));

        self::assertSame($shown, rtrim($screen->line(self::ROW)));
        self::assertSame($backgrounds, self::backgrounds($screen, self::ROW));
        // The row after it is left as it is
        self::assertSame('', trim($screen->line(self::ROW + 1)));
    }

    /**
     * The space before and after the text are in its size: two columns in double width, on
     * both rows in double height
     *
     * @return iterable<string, array{CharacterSize, int, int}> the size, then the column of the space
     *                                                 before it and of the space after it
     */
    public static function sizes(): iterable
    {
        yield 'double width' => [CharacterSize::DoubleWidth, 8, 18];
        yield 'double height' => [CharacterSize::DoubleHeight, 9, 14];
        yield 'double size' => [CharacterSize::Double, 8, 18];
    }

    #[DataProvider('sizes')]
    public function testSpacesAroundTheTextAreInItsSize(CharacterSize $size, int $before, int $after): void
    {
        $screen = Screen::of(self::text('Sans', col: 10, size: $size)->toVdt(new Terminal()));

        foreach ([$before, $after] as $col) {
            $space = $screen->cell(self::ROW, $col) ?? self::fail("Nothing at column {$col}");
            self::assertSame(' ', $space->bytes);
            self::assertSame($size->isWide(), $space->attributes->isDoubleWidth());
            self::assertSame($size->isTall(), $space->attributes->isDoubleHeight());
        }
    }

    /**
     * Over a row already drawn: the colour stops at the space after the text, or, filled,
     * runs to the end of the row
     *
     * @return iterable<string, array{bool, string, string}>
     */
    public static function rowsDrawnOver(): iterable
    {
        yield 'not filled' => [
            false,
            'XXXXXXXX Sans X',
            '........RRRRR..',
        ];
        yield 'filled' => [
            true,
            'XXXXXXXX Sans  ',
            '........RRRRRRR',
        ];
    }

    #[DataProvider('rowsDrawnOver')]
    public function testColorOfATextDrawnOverARowStaysOnIt(bool $fill, string $shown, string $backgrounds): void
    {
        $screen = Screen::of(Vdt::join(
            Vdt::position(new Position(self::ROW)),
            Vdt::text(str_repeat('X', times: 15)),
            self::text('Sans', col: 10, fill: $fill)->toVdt(new Terminal()),
        ));

        self::assertSame($shown, substr($screen->line(self::ROW), offset: 0, length: 15));
        self::assertSame($backgrounds, substr(self::backgrounds($screen, self::ROW), offset: 0, length: 15));
    }

    /**
     * Ending in the last column, the cursor is on the next row: nothing is written after the
     * text, filled or not, so as not to clear or colour the next row. A text counts the
     * columns the Minitel shows it in: Fin… is shown as Fin..., 6 columns
     *
     * @return iterable<string, array{bool, string, int, string}> filled, then the text, its
     *                                                            column, and its row as shown
     */
    public static function fills(): iterable
    {
        $fin40 = str_repeat(' ', times: 35) . 'Fin40';
        $fin = str_repeat(' ', times: 34) . 'Fin...';
        yield 'not filled' => [false, 'Fin40', 36, $fin40];
        yield 'filled' => [true, 'Fin40', 36, $fin40];
        yield 'not filled, a character shown as several' => [false, 'Fin…', 35, $fin];
        yield 'filled, a character shown as several' => [true, 'Fin…', 35, $fin];
    }

    #[DataProvider('fills')]
    public function testTextUpToTheLastColumnLeavesTheNextRow(bool $fill, string $text, int $col, string $shown): void
    {
        $screen = Screen::of(Vdt::join(
            Vdt::position(new Position(self::ROW + 1)),
            Vdt::text('Next'),
            self::text($text, col: $col, fill: $fill)->toVdt(new Terminal()),
        ));

        self::assertSame($shown, $screen->line(self::ROW));
        self::assertSame('Next', rtrim($screen->line(self::ROW + 1)));
        self::assertSame(Color::Black, $screen->cell(self::ROW + 1, col: 1)?->attributes->background());
    }

    /**
     * @return iterable<string, array{CharacterSize}>
     */
    public static function wideSizes(): iterable
    {
        yield 'double width' => [CharacterSize::DoubleWidth];
        yield 'double size' => [CharacterSize::Double];
    }

    /**
     * Ending in the column before the last, a double-width text has no room for a space of its
     * size after it: nothing is written after it, so that the row stays 40 columns wide
     */
    #[DataProvider('wideSizes')]
    public function testWideTextUpToTheColumnBeforeTheLastHasNothingAfterIt(CharacterSize $size): void
    {
        $screen = Screen::of(self::text('Fin', col: 34, size: $size)->toVdt(new Terminal()));

        self::assertSame(str_repeat(' ', times: 33) . 'FFiinn', rtrim($screen->line(self::ROW)));
        self::assertNull($screen->cell(self::ROW, ScreenSize::COLS));
        $columns = 0;
        for ($col = 1; $col <= ScreenSize::COLS; $col += $width) {
            $width = $screen->cell(self::ROW, $col)?->attributes->width() ?? 1;
            $columns += $width;
        }
        self::assertSame(ScreenSize::COLS, $columns);
    }

    /**
     * Filled, a text of any size paints its row (both rows when tall) to the last column, and
     * leaves the rows after it as they are. A Minitel clears the rest of a row with a space per
     * column in the cursor's size, which, two columns wide, wraps onto the next row (two in
     * double size): the row is cleared at normal width, keeping the height (MiniPavi's
     * emulator)
     *
     * @return iterable<string, array{?CharacterSize, list<int>, string, string}> the size, the rows it
     *                                                                      paints, then each
     *                                                                      one as shown and
     *                                                                      its backgrounds
     */
    public static function filledSizes(): iterable
    {
        // The space before the text in column 9, or in columns 8 and 9 in double width, and
        // nothing left of what the row showed after the text
        $narrow = [
            'XXXXXXXX Rouge' . str_repeat(' ', times: 26),
            str_repeat('.', times: 8) . str_repeat('R', times: 32),
        ];
        $wide = [
            'XXXXXXX  RRoouuggee' . str_repeat(' ', times: 21),
            str_repeat('.', times: 7) . str_repeat('R', times: 33),
        ];
        yield 'normal size' => [null, [self::ROW], ...$narrow];
        yield 'double height' => [CharacterSize::DoubleHeight, [self::ROW - 1, self::ROW], ...$narrow];
        yield 'double width' => [CharacterSize::DoubleWidth, [self::ROW], ...$wide];
        yield 'double size' => [CharacterSize::Double, [self::ROW - 1, self::ROW], ...$wide];
    }

    /**
     * @param list<int> $painted
     */
    #[DataProvider('filledSizes')]
    public function testFilledTextLeavesTheRowsAfterIt(
        ?CharacterSize $size,
        array $painted,
        string $shown,
        string $backgrounds,
    ): void {
        $drawn = new Vdt();
        for ($row = self::ROW - 2; $row <= (self::ROW + 2); $row++) {
            $drawn = Vdt::join($drawn, Vdt::position(new Position($row)), Vdt::text(str_repeat('X', times: 40)));
        }
        $screen = Screen::of(Vdt::join(
            $drawn,
            self::text('Rouge', col: 10, size: $size, fill: true)->toVdt(new Terminal()),
        ));

        foreach ($painted as $row) {
            self::assertSame($shown, $screen->line($row));
            self::assertSame($backgrounds, self::backgrounds($screen, $row));
        }
        foreach ([self::ROW + 1, self::ROW + 2] as $row) {
            self::assertSame(str_repeat('X', times: 40), $screen->line($row));
            self::assertSame(str_repeat('.', times: 40), self::backgrounds($screen, $row));
        }
    }

    /**
     * Texts that would wrap onto the next row: refused
     *
     * @return iterable<string, array{string, int, bool, ?CharacterSize, string}> the text, its
     *     column, centered, its size, then the error
     */
    public static function textsPastTheLastColumn(): iterable
    {
        yield 'one column past the last' => [
            'Fin41',
            37,
            false,
            null,
            "Text 'Fin41' doesn't fit on its row: it would end in column 41, past column 40",
        ];
        yield 'centered, wider than the row' => [
            str_repeat('x', times: 41),
            1,
            true,
            null,
            "Text '"
                . str_repeat('x', times: 41)
                . "' doesn't fit on its row: it would end in column 41, past column 40",
        ];
        yield 'double width, its last character past the last column' => [
            'Fin',
            36,
            false,
            CharacterSize::DoubleWidth,
            "Text 'Fin' doesn't fit on its row: it would end in column 41, past column 40",
        ];
    }

    #[DataProvider('textsPastTheLastColumn')]
    public function testTextPastTheLastColumnIsRefused(
        string $text,
        int $col,
        bool $centered,
        ?CharacterSize $size,
        string $error,
    ): void {
        $this->expectExceptionObject(new InvalidValueException($error));

        new Text($text, new Position(self::ROW, $col), $centered, new TextStyle(Color::White, null, $size), false);
    }

    /**
     * Texts of a size the Minitel discards on their row, drawing them at normal size: refused
     *
     * @return iterable<string, array{int, CharacterSize, string}> the row, the size, then the
     *     error
     */
    public static function sizesDiscardedOnTheirRow(): iterable
    {
        $tall = "Text 'Titre' can't be two rows high on row 1: the Minitel draws it at normal height there";
        $resized = "Text 'Titre' can't be resized on row 0: the Minitel draws it at normal size there";
        yield 'double height on row 1' => [1, CharacterSize::DoubleHeight, $tall];
        yield 'double size on row 1' => [1, CharacterSize::Double, $tall];
        yield 'double height on row 0' => [0, CharacterSize::DoubleHeight, $resized];
        yield 'double width on row 0' => [0, CharacterSize::DoubleWidth, $resized];
    }

    #[DataProvider('sizesDiscardedOnTheirRow')]
    public function testSizeDiscardedOnItsRowIsRefused(int $row, CharacterSize $size, string $error): void
    {
        $this->expectExceptionObject(new InvalidValueException($error));

        new Text('Titre', new Position($row), false, new TextStyle(Color::White, null, $size), false);
    }

    /**
     * Texts drawn as given: the size of each applies on its row, and its last character is
     * in the last column at the latest
     *
     * @return iterable<string, array{int, int, ?CharacterSize, string}> its row and column, its
     *     size, then its row as shown
     */
    public static function textsFitting(): iterable
    {
        yield 'normal size on row 0' => [0, 37, CharacterSize::Normal, str_repeat(' ', times: 36) . 'Fin'];
        yield 'double width on row 1' => [1, 35, CharacterSize::DoubleWidth, str_repeat(' ', times: 34) . 'FFiinn'];
        yield 'double height on row 2' => [2, 38, CharacterSize::DoubleHeight, str_repeat(' ', times: 37) . 'Fin'];
        yield 'double size on row 2' => [2, 35, CharacterSize::Double, str_repeat(' ', times: 34) . 'FFiinn'];
    }

    #[DataProvider('textsFitting')]
    public function testTextFittingItsRowIsDrawnInItsSize(int $row, int $col, ?CharacterSize $size, string $shown): void
    {
        $text = new Text('Fin', new Position($row, $col), false, new TextStyle(Color::White, null, $size), false);

        $screen = Screen::of($text->toVdt(new Terminal()));

        self::assertSame($shown, rtrim($screen->line($row)));
        $cell = $screen->cell($row, $col) ?? self::fail("Nothing at column {$col}");
        self::assertSame($size?->isTall() ?? false, $cell->attributes->isDoubleHeight());
        self::assertSame($size?->isWide() ?? false, $cell->attributes->isDoubleWidth());
    }

    private static function text(
        string $text,
        int $col = 1,
        bool $centered = false,
        ?CharacterSize $size = null,
        bool $fill = false,
    ): Text {
        return new Text(
            $text,
            new Position(self::ROW, $col),
            $centered,
            new TextStyle(Color::White, new BackgroundColor(Color::Red), $size),
            $fill,
        );
    }

    /**
     * The background of each cell of a row, up to its last drawn cell: R red, . black,
     * ' ' empty
     */
    private static function backgrounds(Screen $screen, int $row): string
    {
        $cells = '';
        for ($col = 1; $col <= ScreenSize::COLS; $col++) {
            $cells .= match ($screen->cell($row, $col)?->attributes->background()) {
                null => ' ',
                Color::Red => 'R',
                Color::Black => '.',
                default => '?',
            };
        }

        return rtrim($cells);
    }
}
